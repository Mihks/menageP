/* Administration : sauvegardes SQLite et journal d'audit (accès admin uniquement). */
(function () {
    'use strict';

    var confirmCallback = null;
    var lastAdminKey = '';

    function isAdmin() {
        return !!(window.MP_SESSION && window.MP_SESSION.typeUser === 'admin');
    }

    function esc(value) {
        if (typeof escapeHtml === 'function') {
            return escapeHtml(value);
        }
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function notify(message, color) {
        if (typeof showNotification === 'function') {
            showNotification(message, color);
        } else {
            console.log(message);
        }
    }

    function postJson(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload || {})
        }).then(function (response) {
            return response.json();
        });
    }

    function formatSize(bytes) {
        var size = Number(bytes) || 0;
        if (size < 1024) return size + ' o';
        if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' Ko';
        return (size / 1024 / 1024).toFixed(2) + ' Mo';
    }

    function showConfirm(message, callback) {
        var messageEl = document.getElementById('mpConfirmMessage');
        if (!messageEl) {
            if (window.confirm(message)) callback();
            return;
        }
        messageEl.textContent = message;
        confirmCallback = callback;
        $('#mpConfirmModal').modal('show');
    }

    function init() {
        // Tableau de bord et administration : admin uniquement.
        var dashItem = document.getElementById('mpDashboardTabItem');
        if (dashItem) {
            dashItem.style.display = isAdmin() ? '' : 'none';
        }

        var item = document.getElementById('mpAdminTabItem');
        if (!item) return;

        if (!isAdmin()) {
            item.style.display = 'none';
            return;
        }

        item.style.display = '';
        var key = String(window.MP_SESSION.id || '') + ':' + String(window.MP_SESSION.pseudo || '');
        if (key === lastAdminKey) return;
        lastAdminKey = key;
        mpBackupList();
        mpAuditLoad();
    }

    function auditQuery() {
        var params = new URLSearchParams();
        var action = document.getElementById('mpAuditAction');
        var search = document.getElementById('mpAuditSearch');
        var limit = document.getElementById('mpAuditLimit');
        params.set('action', 'list');
        if (action && action.value) params.set('filter_action', action.value);
        if (search && search.value.trim()) params.set('search', search.value.trim());
        if (limit && limit.value) params.set('limit', limit.value);
        return params.toString();
    }

    window.mpBackupList = function () {
        var container = document.getElementById('mpBackupList');
        if (!container) return;

        fetch('backup.php?action=list')
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.success) {
                    container.textContent = data.message || 'Impossible de charger les sauvegardes.';
                    return;
                }
                var backups = data.backups || [];
                if (backups.length === 0) {
                    container.innerHTML = '<div class="mp-admin-empty">Aucune sauvegarde pour le moment.</div>';
                    return;
                }
                var html = '<div class="table-responsive"><table class="table table-sm table-striped mb-0 mp-admin-table">';
                html += '<thead><tr><th>Date</th><th>Fichier</th><th>Taille</th><th>Actions</th></tr></thead><tbody>';
                backups.forEach(function (backup) {
                    var name = esc(backup.name);
                    html += '<tr>' +
                        '<td>' + esc(backup.created_at) + '</td>' +
                        '<td><code>' + name + '</code></td>' +
                        '<td>' + esc(formatSize(backup.size)) + '</td>' +
                        '<td class="mp-admin-row-actions">' +
                        '<button type="button" class="btn btn-info btn-sm" onclick="mpBackupDownload(\'' + name + '\')"><i class="fas fa-download"></i></button>' +
                        '<button type="button" class="btn btn-warning btn-sm" onclick="mpBackupRestore(\'' + name + '\')"><i class="fas fa-undo"></i></button>' +
                        '<button type="button" class="btn btn-danger btn-sm" onclick="mpBackupDelete(\'' + name + '\')"><i class="fas fa-trash"></i></button>' +
                        '</td></tr>';
                });
                html += '</tbody></table></div>';
                container.innerHTML = html;
            })
            .catch(function (error) {
                container.textContent = 'Erreur lors du chargement des sauvegardes : ' + error;
            });
    };

    window.mpBackupCreate = function () {
        postJson('backup.php', { action: 'create' })
            .then(function (data) {
                notify(data.message || (data.success ? 'Sauvegarde créée.' : 'Échec de la sauvegarde.'), data.success ? 'green' : 'red');
                if (data.success) {
                    mpBackupList();
                    mpAuditLoad();
                }
            })
            .catch(function (error) { notify('Erreur lors de la sauvegarde : ' + error, 'red'); });
    };

    window.mpBackupDownload = function (name) {
        window.location.href = 'backup.php?action=download&name=' + encodeURIComponent(name);
    };

    window.mpBackupDelete = function (name) {
        showConfirm('Supprimer définitivement la sauvegarde « ' + name + ' » ?', function () {
            postJson('backup.php', { action: 'delete', name: name })
                .then(function (data) {
                    notify(data.message || 'Sauvegarde supprimée.', data.success ? 'green' : 'red');
                    mpBackupList();
                    mpAuditLoad();
                })
                .catch(function (error) { notify('Erreur lors de la suppression : ' + error, 'red'); });
        });
    };

    window.mpBackupRestore = function (name) {
        showConfirm('Restaurer la base depuis « ' + name + ' » ? La base actuelle sera remplacée. Une sauvegarde de sécurité sera créée avant la restauration.', function () {
            postJson('backup.php', { action: 'restore', name: name })
                .then(function (data) {
                    notify(data.message || 'Restauration terminée.', data.success ? 'green' : 'red');
                    mpBackupList();
                    mpAuditLoad();
                    if (data.success && typeof loadCommandes === 'function') loadCommandes();
                })
                .catch(function (error) { notify('Erreur lors de la restauration : ' + error, 'red'); });
        });
    };

    window.mpBackupUpload = function (input) {
        var file = input && input.files && input.files[0];
        if (!file) return;
        showConfirm('Restaurer la base depuis le fichier « ' + file.name + ' » ? La base actuelle sera remplacée. Une sauvegarde de sécurité sera créée avant la restauration.', function () {
            var data = new FormData();
            data.append('action', 'restore');
            data.append('backup_file', file);
            fetch('backup.php', { method: 'POST', body: data })
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    notify(result.message || 'Restauration terminée.', result.success ? 'green' : 'red');
                    mpBackupList();
                    mpAuditLoad();
                    if (result.success && typeof loadCommandes === 'function') loadCommandes();
                })
                .catch(function (error) { notify('Erreur lors de la restauration : ' + error, 'red'); })
                .finally(function () { input.value = ''; });
        });
    };

    window.mpAuditLoad = function () {
        var container = document.getElementById('mpAuditList');
        if (!container) return;

        fetch('audit.php?' + auditQuery())
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (!data.success) {
                    container.textContent = data.message || 'Impossible de charger le journal.';
                    return;
                }
                var logs = data.logs || [];
                if (logs.length === 0) {
                    container.innerHTML = '<div class="mp-admin-empty">Aucune action enregistrée.</div>';
                    return;
                }
                var html = '<div class="table-responsive mp-audit-wrap"><table class="table table-sm table-striped mb-0 mp-admin-table">';
                html += '<thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Module</th><th>Référence</th><th>Détails</th></tr></thead><tbody>';
                logs.forEach(function (log) {
                    var details = log.details || '';
                    var shortDetails = details.length > 90 ? details.substring(0, 90) + '…' : details;
                    html += '<tr>' +
                        '<td>' + esc(log.created_at) + '</td>' +
                        '<td>' + esc(log.pseudo) + '</td>' +
                        '<td><span class="mp-badge is-info">' + esc(log.action) + '</span></td>' +
                        '<td>' + esc(log.entity) + '</td>' +
                        '<td><code>' + esc(log.entity_id || '—') + '</code></td>' +
                        '<td title="' + esc(details) + '">' + esc(shortDetails || '—') + '</td>' +
                        '</tr>';
                });
                html += '</tbody></table></div>';
                container.innerHTML = html;
            })
            .catch(function (error) {
                container.textContent = 'Erreur lors du chargement du journal : ' + error;
            });
    };

    window.mpAuditExport = function () {
        window.location.href = 'audit.php?' + auditQuery().replace('action=list', 'action=export');
    };

    document.addEventListener('DOMContentLoaded', function () {
        var ok = document.getElementById('mpConfirmOkBtn');
        if (ok) {
            ok.addEventListener('click', function () {
                var callback = confirmCallback;
                confirmCallback = null;
                $('#mpConfirmModal').modal('hide');
                if (typeof callback === 'function') callback();
            });
        }
        init();
    });

    window.addEventListener('mp:session', init);
}());
