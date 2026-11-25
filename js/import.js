/**
 * Interface d'import de fichiers (XML, Excel, CSV, PDF, DOCX, JSON, TXT).
 * Fonctionne sans dépendance à script.js (actuellement corrompu dans ce projet).
 */
(function () {
    'use strict';

    var state = { previews: [] };
    var lastFocused = null;

    document.addEventListener('DOMContentLoaded', function () {
        var openButton = document.getElementById('importBtn');
        var overlay = document.getElementById('importOverlay');

        if (!openButton || !overlay) {
            return;
        }

        function closeOverlay() {
            overlay.style.display = 'none';
            if (lastFocused && typeof lastFocused.focus === 'function') {
                lastFocused.focus();
            }
        }

        openButton.addEventListener('click', function () {
            lastFocused = (document.activeElement && document.activeElement !== document.body)
                ? document.activeElement
                : openButton;
            overlay.style.display = 'flex';
            var closeBtn = document.getElementById('importCloseBtn');
            if (closeBtn) {
                closeBtn.focus();
            }
            loadHistory();
        });

        document.getElementById('importCloseBtn').addEventListener('click', closeOverlay);

        overlay.addEventListener('click', function (event) {
            if (event.target === overlay) {
                closeOverlay();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && overlay.style.display === 'flex') {
                closeOverlay();
            }
        });

        document.getElementById('importAnalyzeBtn').addEventListener('click', analyzeFiles);
        document.getElementById('importCommitBtn').addEventListener('click', commitImports);
    });

    function showMessage(text, type) {
        var element = document.getElementById('importMessage');
        if (!element) {
            return;
        }
        element.textContent = text;
        element.style.display = text ? 'block' : 'none';
        element.classList.remove('is-info', 'is-success', 'is-error');
        element.classList.add('is-' + (['info', 'success', 'error'].indexOf(type) !== -1 ? type : 'info'));
    }

    function setBusy(busy) {
        ['importAnalyzeBtn', 'importCommitBtn'].forEach(function (id) {
            var button = document.getElementById(id);
            if (button) {
                button.disabled = busy;
            }
        });
    }

    function analyzeFiles() {
        var input = document.getElementById('importFileInput');
        if (!input.files || input.files.length === 0) {
            showMessage('Veuillez sélectionner au moins un fichier.', 'error');
            return;
        }

        var form = new FormData();
        for (var i = 0; i < input.files.length; i++) {
            form.append('files[]', input.files[i], input.files[i].name);
        }
        form.append('profile', document.getElementById('importProfile').value);
        form.append('action', 'preview');

        showMessage('Analyse des fichiers en cours…', 'info');
        setBusy(true);

        fetch('import.php', { method: 'POST', body: form })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                state.previews = data.previews || [];
                renderPreviews(state.previews);

                var messages = [];
                if (data.message) {
                    messages.push(data.message);
                }
                (data.errors || []).forEach(function (error) { messages.push('Erreur : ' + error); });
                showMessage(messages.join(' '), data.success ? 'success' : 'error');
            })
            .catch(function (error) {
                showMessage('Erreur réseau lors de l’analyse : ' + error.message, 'error');
            })
            .finally(function () {
                setBusy(false);
            });
    }

    function commitImports() {
        if (state.previews.length === 0) {
            showMessage('Analysez d’abord un fichier avant d’enregistrer.', 'error');
            return;
        }

        var tokens = [];
        var tables = [];
        state.previews.forEach(function (preview, index) {
            var checked = document.querySelectorAll('input[name="tables_' + index + '"]:checked');
            if (checked.length === 0) {
                return;
            }
            tokens.push(preview.token);
            checked.forEach(function (checkbox) {
                if (tables.indexOf(checkbox.value) === -1) {
                    tables.push(checkbox.value);
                }
            });
        });

        if (tokens.length === 0) {
            showMessage('Cochez au moins une table à enregistrer.', 'error');
            return;
        }

        var form = new FormData();
        form.append('action', 'commit');
        tokens.forEach(function (token) { form.append('tokens[]', token); });
        tables.forEach(function (table) { form.append('tables[]', table); });

        showMessage('Enregistrement dans la base de données…', 'info');
        setBusy(true);

        fetch('import.php', { method: 'POST', body: form })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                showMessage(data.message || (data.success ? 'Import terminé.' : 'Échec de l’import.'), data.success ? 'success' : 'error');
                if (data.success) {
                    state.previews = [];
                    document.getElementById('importPreview').innerHTML = '';
                    var input = document.getElementById('importFileInput');
                    if (input) {
                        input.value = '';
                    }
                    loadHistory();
                    // Le tableau de bord se recharge avec les nouvelles données importées.
                    window.dispatchEvent(new Event('mp:session'));
                }
            })
            .catch(function (error) {
                showMessage('Erreur réseau lors de l’enregistrement : ' + error.message, 'error');
            })
            .finally(function () {
                setBusy(false);
            });
    }

    function renderPreviews(previews) {
        var container = document.getElementById('importPreview');
        if (!container) {
            return;
        }
        if (previews.length === 0) {
            container.innerHTML = '';
            return;
        }

        var html = '';
        previews.forEach(function (preview, index) {
            html += '<div class="mp-preview-card">';
            html += '<h4>📄 ' + escapeHtml(preview.file_name) + ' <small class="mp-help-inline">(' + escapeHtml(preview.file_type) + ')</small></h4>';

            if (preview.sheet_types && preview.sheet_types.length) {
                html += '<p class="mp-preview-meta">Feuilles détectées : ';
                html += preview.sheet_types.map(function (sheet) {
                    return escapeHtml(sheet.name) + ' → <b>' + escapeHtml(sheet.type) + '</b> (' + sheet.rows + ' lignes)';
                }).join(' ; ');
                html += '</p>';
            }

            var summaryKeys = Object.keys(preview.summary || {});
            if (summaryKeys.length) {
                html += '<div class="mp-summary"><b>Synthèse détectée :</b> ';
                html += summaryKeys.map(function (key) {
                    return escapeHtml(key) + ' = <b>' + escapeHtml(preview.summary[key]) + '</b>';
                }).join(' ; ');
                html += '</div>';
            }

            (preview.warnings || []).forEach(function (warning) {
                html += '<div class="mp-warning">⚠ ' + escapeHtml(warning) + '</div>';
            });

            if (!preview.targets || preview.targets.length === 0) {
                html += '<p class="mp-alert">Aucune donnée exploitable trouvée dans ce fichier.</p>';
            }

            (preview.targets || []).forEach(function (target) {
                html += '<div style="margin-top:10px;">';
                html += '<label style="font-size:13px;font-weight:bold;cursor:pointer;">';
                html += '<input type="checkbox" name="tables_' + index + '" value="' + escapeHtml(target.table) + '" checked> ';
                html += 'Table <code>' + escapeHtml(target.table) + '</code> — ' + target.count + ' ligne(s) à insérer';
                if (target.skipped) {
                    html += ' <span class="mp-help-inline">(' + target.skipped + ' ignorée(s))</span>';
                }
                html += '</label>';
                html += renderRowsTable(target.rows, target.columns);
                html += '</div>';
            });

            html += '</div>';
        });
        container.innerHTML = html;
    }

    function renderRowsTable(rows, columns) {
        if (!rows || rows.length === 0) {
            return '';
        }
        var visibleColumns = (columns || []).filter(function (column) {
            return column !== 'source_fingerprint' && column !== 'uuid' && column !== 'id';
        }).slice(0, 8);
        if (visibleColumns.length === 0) {
            visibleColumns = Object.keys(rows[0]).slice(0, 8);
        }

        var html = '<div class="mp-preview-table-wrap"><table class="mp-table mp-table--compact">';
        html += '<thead><tr>';
        visibleColumns.forEach(function (column) {
            html += '<th>' + escapeHtml(column) + '</th>';
        });
        html += '</tr></thead><tbody>';
        rows.slice(0, 10).forEach(function (row) {
            html += '<tr>';
            visibleColumns.forEach(function (column) {
                var value = row[column] === null || row[column] === undefined ? '' : String(row[column]);
                html += '<td>' + escapeHtml(value) + '</td>';
            });
            html += '</tr>';
        });
        html += '</tbody></table></div>';
        if (rows.length > 10) {
            html += '<p class="mp-help-inline">10 premières lignes affichées sur ' + rows.length + '.</p>';
        }
        return html;
    }

    function loadHistory() {
        fetch('import.php?action=history')
            .then(function (response) { return response.json(); })
            .then(function (data) {
                var container = document.getElementById('importHistory');
                if (!container || !data.success) {
                    return;
                }
                if (!data.history || data.history.length === 0) {
                    container.innerHTML = '<p class="mp-empty">Aucun import enregistré.</p>';
                    return;
                }
                var html = '<div class="mp-table-wrap"><table class="mp-table mp-table--compact">';
                html += '<thead><tr><th>Date</th><th>Fichier</th><th>Type</th><th>Lignes</th><th>Insérées</th><th>Ignorées</th><th>Statut</th></tr></thead><tbody>';
                data.history.forEach(function (row) {
                    html += '<tr>';
                    html += '<td>' + escapeHtml(row.started_at || '') + '</td>';
                    html += '<td>' + escapeHtml(row.file_name || '') + '</td>';
                    html += '<td>' + escapeHtml(row.file_type || '') + '</td>';
                    html += '<td>' + (row.total_rows || 0) + '</td>';
                    html += '<td>' + (row.inserted_rows || 0) + '</td>';
                    html += '<td>' + (row.skipped_rows || 0) + '</td>';
                    html += '<td>' + escapeHtml(row.status || '') + '</td>';
                    html += '</tr>';
                });
                html += '</tbody></table></div>';
                container.innerHTML = html;
            })
            .catch(function () {
                /* L'historique est facultatif : on ignore les erreurs réseau ici. */
            });
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
})();
