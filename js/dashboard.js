/**
 * Tableau de bord autonome : commandes locales + comptabilité importée.
 * Aucune dépendance jQuery / script.js / CSS externe.
 */
(function () {
    'use strict';

    var state = {
        period: 'tout',
        compta: null,
        commandes: null,
        search: '',
        status: '',
        limit: 30
    };

    function isAdmin() {
        return !!(window.MP_SESSION && window.MP_SESSION.typeUser === 'admin');
    }

    document.addEventListener('DOMContentLoaded', function () {
        var host = document.getElementById('dashboardNew');
        if (!host) {
            return;
        }

        installFallbackStyles();
        installTabFallback();

        var picker = document.getElementById('datePicker');
        if (picker) {
            if (!picker.value) {
                picker.value = new Date().toISOString().slice(0, 10);
            }
            // Si jQuery UI est disponible, il gère déjà ce champ en yyyy-mm-dd.
            // Sinon, on utilise le champ natif HTML5.
            var hasJqueryUi = !!(window.jQuery && window.jQuery.fn && window.jQuery.fn.datepicker);
            if (!hasJqueryUi) {
                picker.type = 'date';
            }
            picker.addEventListener('change', function () {
                if (isAdmin()) load();
            });
        }

        var tabLink = document.getElementById('chiffres-tab');
        if (tabLink) {
            tabLink.addEventListener('click', function () {
                if (isAdmin()) window.setTimeout(load, 0);
            });
        }

        renderShell(host);
        if (isAdmin()) {
            load();
        }
        // Recharge le tableau de bord dès que la session change (connexion / déconnexion).
        window.addEventListener('mp:session', function () {
            if (isAdmin()) {
                load();
            }
        });
    });

    /**
     * Style minimal de secours, installé uniquement si Bootstrap n'est pas disponible.
     */
    function installFallbackStyles() {
        var nav = document.querySelector('.nav-tabs');
        var bootstrapMissing = !nav || getComputedStyle(nav).listStyleType !== 'none';
        if (!bootstrapMissing || document.getElementById('mpFallbackStyle')) {
            return;
        }

        document.body.classList.add('mp-fallback');
        var style = document.createElement('style');
        style.id = 'mpFallbackStyle';
        style.textContent = [
            'body.mp-fallback{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:#1e293b;background:#f1f5f9;margin:0;}',
            'body.mp-fallback header.bg-primary{position:static !important;background:#1d4ed8;padding:14px 16px;margin:0 0 16px;}',
            'body.mp-fallback .container{max-width:1180px;margin:0 auto;padding:0 12px;}',
            'body.mp-fallback .card{background:#fff;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:14px;}',
            'body.mp-fallback .card-header{padding:10px 12px;border-bottom:1px solid #e2e8f0;}',
            'body.mp-fallback .card-body{padding:12px;}',
            'body.mp-fallback .nav-tabs{display:flex;flex-wrap:wrap;list-style:none;gap:4px;margin:0;padding:0;}',
            'body.mp-fallback .nav-link{display:inline-block;padding:8px 13px;border-radius:6px 6px 0 0;background:#f1f5f9;color:#334155;text-decoration:none;cursor:pointer;font-size:13px;}',
            'body.mp-fallback .nav-link.active{background:#2563eb;color:#fff;}',
            'body.mp-fallback .tab-content{background:#fff;border-radius:0 0 8px 8px;}',
            'body.mp-fallback .tab-pane{display:none;padding:14px;}',
            'body.mp-fallback .tab-pane.show.active{display:block;}',
            'body.mp-fallback input,body.mp-fallback select,body.mp-fallback textarea{padding:7px 9px;border:1px solid #cbd5e1;border-radius:5px;font:inherit;background:#fff;}',
            'body.mp-fallback .form-row,body.mp-fallback .row{display:flex;flex-wrap:wrap;gap:8px;}',
            'body.mp-fallback .form-group{margin-bottom:8px;}',
            'body.mp-fallback .btn{display:inline-flex;align-items:center;justify-content:center;gap:4px;padding:7px 12px;border:0;border-radius:5px;cursor:pointer;font-size:13px;text-decoration:none;}',
            'body.mp-fallback .btn-primary{background:#2563eb;color:#fff;}',
            'body.mp-fallback .btn-success{background:#16a34a;color:#fff;}',
            'body.mp-fallback .btn-secondary{background:#64748b;color:#fff;}',
            'body.mp-fallback .btn-danger{background:#dc2626;color:#fff;}',
            'body.mp-fallback .table{width:100%;border-collapse:collapse;margin-top:8px;}',
            'body.mp-fallback .table th,body.mp-fallback .table td{border:1px solid #e2e8f0;padding:6px 8px;text-align:left;font-size:12px;}',
            'body.mp-fallback .table th{background:#f1f5f9;}'
        ].join('\n');
        document.head.appendChild(style);
    }

    /** Bootstrap JS n'est pas chargé : on gère nous-mêmes les onglets. */
    function installTabFallback() {
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.tab) {
            return;
        }
        var links = document.querySelectorAll('#myTab .nav-link[data-toggle="tab"]');
        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                var targetId = (link.getAttribute('href') || '').replace('#', '');
                var target = document.getElementById(targetId);
                if (!target) {
                    return;
                }

                links.forEach(function (other) {
                    var active = other === link;
                    other.classList.toggle('active', active);
                    other.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                document.querySelectorAll('#myTabContent .tab-pane').forEach(function (pane) {
                    var active = pane === target;
                    pane.classList.toggle('active', active);
                    pane.classList.toggle('show', active);
                    pane.style.display = active ? 'block' : 'none';
                });
            });
        });
    }

    function renderShell(host) {
        var periods = [
            ['jour', "Aujourd'hui"],
            ['semaine', 'Semaine'],
            ['mois', 'Mois'],
            ['annee', 'Année'],
            ['tout', 'Tout']
        ];

        var html = '<div class="mp-dash">';
        html += '<div class="mp-dash-header">';
        html += '<div><h4 class="mp-dash-title"><i class="fas fa-chart-line"></i> Tableau de bord</h4>';
        html += '<small>Commandes locales + données comptables importées</small></div>';
        html += '<div class="mp-periods">';
        html += '<button type="button" id="dashRefreshBtn" class="mp-btn-soft" title="Recharger les chiffres">↻ Actualiser</button>';
        periods.forEach(function (item) {
            var active = item[0] === state.period;
            html += '<button type="button" class="dash-period' + (active ? ' is-active' : '') + '" data-period="' + item[0] + '">' + item[1] + '</button>';
        });
        html += '</div></div>';
        html += '<div id="dashContent" class="mp-dash-content">' +
            (isAdmin() ? 'Chargement des chiffres…' : 'Réservé aux administrateurs.') + '</div>';
        html += '</div>';

        host.innerHTML = html;

        var refresh = document.getElementById('dashRefreshBtn');
        if (refresh) {
            refresh.addEventListener('click', load);
        }

        var buttons = host.querySelectorAll('.dash-period');
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                state.period = button.getAttribute('data-period');
                state.limit = 30;
                buttons.forEach(function (other) {
                    other.classList.toggle('is-active', other === button);
                });
                load();
            });
        });
    }

    function load() {
        var content = document.getElementById('dashContent');
        if (!content || !isAdmin()) {
            return;
        }
        var picker = document.getElementById('datePicker');
        var date = normalizeDate(picker && picker.value ? picker.value : new Date().toISOString().slice(0, 10));

        content.textContent = 'Chargement des chiffres…';

        var urls = [
            'compta_dashboard.php?date=' + encodeURIComponent(date) + '&period=' + encodeURIComponent(state.period) + '&limit=' + state.limit,
            'chiffres.php?date=' + encodeURIComponent(date)
        ];

        Promise.all([
            fetchJson(urls[0]),
            fetchJson(urls[1]).catch(function () { return null; })
        ]).then(function (results) {
            if (!results[0] || !results[0].success) {
                content.innerHTML = '<div class="mp-alert">' +
                    escapeHtml(results[0] && results[0].message ? results[0].message : 'Données comptables indisponibles.') + '</div>';
                return;
            }
            state.compta = results[0];
            state.commandes = results[1];
            renderContent();
        }).catch(function (error) {
            content.innerHTML = '<div class="mp-alert">Erreur réseau : ' + escapeHtml(error.message) + '</div>';
        });
    }

    function fetchJson(url) {
        return fetch(url, { credentials: 'same-origin' }).then(function (response) {
            return response.json();
        });
    }

    function renderContent() {
        var content = document.getElementById('dashContent');
        var data = state.compta;
        if (!content || !data) {
            return;
        }

        var kpis = data.kpis || {};
        var previous = data.previous || {};
        var filters = data.filters || {};

        var html = '';
        html += '<p class="mp-help-inline" style="margin-bottom:10px;">Période : <b>' + escapeHtml(filters.label || '') + '</b>' +
            (filters.from ? ' (' + escapeHtml(filters.from) + ' → ' + escapeHtml(filters.to) + ')' : '') + '</p>';

        /* ---------- Comptabilité importée ---------- */
        html += '<h5 class="mp-section-title">Comptabilité importée</h5>';
        html += '<div class="mp-cards">';
        html += card('Ventes (toutes)', fmt(kpis.sales_total), (kpis.sales_count || 0) + ' vente(s) · moyenne ' + fmt(kpis.average_sale), '#2563eb');
        html += card('Ventes payées', fmt(kpis.paid_total), deltaSub(kpis.paid_total, previous.paid_total), '#16a34a');
        html += card('Ventes en attente', fmt(kpis.pending_total), deltaSub(kpis.pending_total, previous.pending_total), '#f59e0b');
        html += card('Sorties de caisse', fmt(kpis.expenses_total), (data.recent_expenses || []).length + ' dernières sorties', '#dc2626');
        html += card('Résultat net', fmt(kpis.net), 'payées − sorties', '#0f172a');
        html += card('Dernier import', kpis.last_import ? escapeHtml(kpis.last_import.file_name || '—') : 'Aucun',
            kpis.last_import ? ((kpis.last_import.inserted_rows || 0) + ' ligne(s) · ' + escapeHtml(kpis.last_import.completed_at || '')) : 'Importez un fichier pour alimenter ces chiffres',
            '#7c3aed');
        html += '</div>';

        /* ---------- Commandes locales ---------- */
        if (state.commandes && state.commandes.success) {
            var cJour = state.commandes.jour || {};
            var cSemaine = state.commandes.semaine || {};
            var cMois = state.commandes.mois || {};
            var cAnnee = state.commandes.annee || {};
            html += '<h5 class="mp-section-title" style="margin-top:18px;">Commandes locales</h5>';
            html += '<div class="mp-cards">';
            html += card('Commandes du jour', String(cJour.totalCommandes || 0), (cJour.qte || 0) + ' kg enregistrés', '#0284c7');
            html += card('Livrées du jour', String(cJour.commandesLivrees || 0), (cJour.qteLivree || 0) + ' kg livrés', '#059669');
            html += card('Gain jour', fmt(cJour.gain || 0), 'généré ' + fmt(cJour.gainTotal || 0), '#0891b2');
            html += card('Gain semaine', fmt(cSemaine.gain || 0), 'généré ' + fmt(cSemaine.gainTotal || 0), '#4f46e5');
            html += card('Gain mois', fmt(cMois.gain || 0), 'généré ' + fmt(cMois.gainTotal || 0), '#7c3aed');
            html += card('Gain année', fmt(cAnnee.gain || 0), 'généré ' + fmt(cAnnee.gainTotal || 0), '#be185d');
            html += '</div>';
        }

        /* ---------- Graphiques ---------- */
        html += '<div class="mp-panels" style="margin-top:18px;">';
        html += '<div class="mp-panel">';
        html += '<h6>Évolution des ventes</h6>';
        html += timelineChart(data.timeline || []);
        html += '</div>';
        html += '<div class="mp-panel">';
        html += '<h6>Ventes par activité</h6>';
        html += barList(data.by_activity || [], '#2563eb');
        html += '<h6 style="margin-top:14px;">Répartition par statut</h6>';
        html += barList(data.by_status || [], '#16a34a');
        html += '</div></div>';

        /* ---------- Top clients ---------- */
        html += '<div class="mp-panels" style="margin-top:14px;">';
        html += '<div class="mp-panel">';
        html += '<h6>Meilleurs clients</h6>';
        html += barList(data.top_clients || [], '#f59e0b');
        html += '</div>';
        html += '<div class="mp-panel">';
        html += '<h6>Dernières sorties de caisse</h6>';
        html += simpleTable(['Date', 'Laverie', 'Catégorie', 'Détail', 'Montant'], (data.recent_expenses || []).map(function (row) {
            return [escapeHtml(row.expense_date), escapeHtml(row.laundry), escapeHtml(row.category), escapeHtml(row.details), fmt(row.amount)];
        }), 'Aucune sortie de caisse sur cette période.');
        html += '</div></div>';

        /* ---------- Détail des ventes ---------- */
        html += '<div class="mp-panel" style="margin-top:14px;">';
        html += '<div class="mp-filters">';
        html += '<h6 style="margin:0;">Détail des ventes importées</h6>';
        html += '<input type="search" id="dashSearch" placeholder="Rechercher (client, référence, détail…)" aria-label="Rechercher une vente">';
        html += '<select id="dashStatusFilter" aria-label="Filtrer par statut">';
        html += '<option value="">Tous les statuts</option>';
        html += '<option value="Payé">Payé</option>';
        html += '<option value="En attente">En attente</option>';
        html += '</select>';
        html += '<button type="button" id="dashExportBtn" class="mp-btn-soft">⬇ Exporter CSV</button>';
        html += '<button type="button" id="dashShowAllBtn" class="mp-btn-soft" style="display:none;">Afficher toutes les ventes</button>';
        html += '<small id="dashSalesCount" class="mp-help"></small>';
        html += '</div>';
        html += '<div id="dashSalesTable"></div>';
        html += '</div>';

        content.innerHTML = html;

        var search = document.getElementById('dashSearch');
        var statusFilter = document.getElementById('dashStatusFilter');
        if (search) {
            search.value = state.search;
            search.addEventListener('input', function () {
                state.search = search.value.toLowerCase();
                renderSalesTable();
            });
        }
        if (statusFilter) {
            statusFilter.value = state.status;
            statusFilter.addEventListener('change', function () {
                state.status = statusFilter.value;
                renderSalesTable();
            });
        }
        var exportButton = document.getElementById('dashExportBtn');
        if (exportButton) {
            exportButton.addEventListener('click', exportSalesCsv);
        }
        var showAll = document.getElementById('dashShowAllBtn');
        if (showAll) {
            showAll.addEventListener('click', function () {
                state.limit = 1000;
                load();
            });
        }
        renderSalesTable();
    }

    function renderSalesTable() {
        var container = document.getElementById('dashSalesTable');
        if (!container || !state.compta) {
            return;
        }
        var rows = (state.compta.recent_sales || []).filter(function (row) {
            var matchesSearch = state.search === '' || [row.source_ref, row.client_name, row.activity, row.details]
                .some(function (value) { return String(value || '').toLowerCase().indexOf(state.search) !== -1; });
            var matchesStatus = state.status === '' || String(row.status || '') === state.status;
            return matchesSearch && matchesStatus;
        });
        state.filteredSales = rows;

        // Colonnes alignées sur le classeur source (feuille « Ventes »).
        container.innerHTML = simpleTable(
            ['Date', 'Activité', 'Client', 'Détail', 'Numéro', 'Montant (FCFA)', 'Statut'],
            rows.map(function (row) {
                var status = String(row.status || '');
                var statusClass = status.toLowerCase().indexOf('pay') !== -1 ? 'is-paid' : 'is-pending';
                return [
                    escapeHtml(row.sale_date),
                    escapeHtml(row.activity || '—'),
                    escapeHtml(row.client_name || '—'),
                    escapeHtml(row.details || '—'),
                    escapeHtml(row.source_ref || '—'),
                    fmt(row.amount),
                    '<span class="mp-status ' + statusClass + '">' + escapeHtml(status || '—') + '</span>'
                ];
            }),
            'Aucune vente importée sur cette période.'
        );

        var count = document.getElementById('dashSalesCount');
        if (count) {
            count.textContent = rows.length + ' vente(s) affichée(s) sur ' + ((state.compta.kpis || {}).sales_count || 0);
        }
        var showAll = document.getElementById('dashShowAllBtn');
        if (showAll) {
            var total = (state.compta.kpis || {}).sales_count || 0;
            showAll.style.display = rows.length < total && state.limit < 1000 ? 'inline-block' : 'none';
        }
    }

    function exportSalesCsv() {
        var rows = state.filteredSales || [];
        var headers = ['Date', 'Activité', 'Client', 'Détail', 'Numéro', 'Montant (FCFA)', 'Statut'];
        var lines = [headers].concat(rows.map(function (row) {
            return [
                row.sale_date || '',
                row.activity || '',
                row.client_name || '',
                row.details || '',
                row.source_ref || '',
                row.amount || 0,
                row.status || ''
            ];
        }));

        var csv = '\ufeff' + lines.map(function (line) {
            return line.map(function (value) {
                return '"' + String(value).replace(/"/g, '""') + '"';
            }).join(';');
        }).join('\r\n');

        var link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        link.download = 'ventes_importees_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);
    }

    /* ------------------------------------------------------------------ */

    function card(label, value, sub, accent) {
        return '<div class="mp-card" style="--mp-accent:' + accent + ';">' +
            '<div class="mp-card-label">' + escapeHtml(label) + '</div>' +
            '<div class="mp-card-value">' + value + '</div>' +
            '<div class="mp-card-sub">' + sub + '</div>' +
            '</div>';
    }

    function fmt(value) {
        var number = Number(value || 0);
        try {
            return new Intl.NumberFormat('fr-FR').format(number) + ' FCFA';
        } catch (e) {
            return number + ' FCFA';
        }
    }

    function deltaSub(current, previous) {
        if (!previous) {
            return 'Aucune période précédente';
        }
        var difference = ((Number(current || 0) - Number(previous)) / Number(previous)) * 100;
        var sign = difference >= 0 ? '+' : '';
        return 'Précédent : ' + fmt(previous) + ' (' + sign + difference.toFixed(1) + ' %)';
    }

    function timelineChart(rows) {
        if (!rows.length) {
            return '<p class="mp-empty">Aucune vente à afficher.</p>';
        }
        var max = Math.max.apply(null, rows.map(function (row) { return Number(row.total) || 0; })) || 1;
        var barWidth = Math.max(9, Math.min(34, Math.floor(700 / rows.length)));
        var width = rows.length * barWidth;
        var height = 180;
        var base = height - 26;
        var available = height - 46;

        var svg = '<div class="mp-chart"><svg viewBox="0 0 ' + width + ' ' + height + '" style="min-width:' + Math.min(width, 700) + 'px;">';
        svg += '<line x1="0" y1="' + base + '" x2="' + width + '" y2="' + base + '" stroke="#cbd5e1"/>';
        rows.forEach(function (row, index) {
            var total = Number(row.total) || 0;
            var paid = Number(row.paid) || 0;
            var heightTotal = Math.round((total / max) * available);
            var heightPaid = total > 0 ? Math.round((paid / total) * heightTotal) : 0;
            var heightPending = heightTotal - heightPaid;
            var x = index * barWidth + 2;

            if (heightPending > 0) {
                svg += '<rect x="' + x + '" y="' + (base - heightTotal) + '" width="' + (barWidth - 4) + '" height="' + heightPending + '" fill="#fbbf24" rx="2"><title>' + escapeHtml(row.date) + ' · attente ' + fmt(total - paid) + '</title></rect>';
            }
            if (heightPaid > 0) {
                svg += '<rect x="' + x + '" y="' + (base - heightPaid) + '" width="' + (barWidth - 4) + '" height="' + heightPaid + '" fill="#22c55e" rx="2"><title>' + escapeHtml(row.date) + ' · payé ' + fmt(paid) + '</title></rect>';
            }
            var showLabel = barWidth >= 22 || index % Math.ceil(rows.length / 12) === 0;
            if (showLabel) {
                svg += '<text x="' + (x + (barWidth - 4) / 2) + '" y="' + (height - 8) + '" font-size="9" fill="#64748b" text-anchor="middle">' + escapeHtml(shortDate(row.date)) + '</text>';
            }
        });
        svg += '</svg></div>';
        svg += '<div class="mp-legend">' +
            '<i style="background:#22c55e;"></i> Payé &nbsp; ' +
            '<i style="background:#fbbf24;"></i> En attente</div>';
        return svg;
    }

    function barList(items, color) {
        if (!items || !items.length) {
            return '<p class="mp-empty">Aucune donnée.</p>';
        }
        var max = Math.max.apply(null, items.map(function (item) { return Number(item.total) || 0; })) || 1;
        var html = '<div class="mp-bars">';
        items.forEach(function (item) {
            var percent = Math.max(2, Math.round(((Number(item.total) || 0) / max) * 100));
            html += '<div>';
            html += '<div class="mp-bar-head">';
            html += '<span>' + escapeHtml(item.label || '—') + '</span><b>' + fmt(item.total) + ' <span class="mp-help-inline">(' + (item.count || 0) + ')</span></b>';
            html += '</div><div class="mp-bar-track">';
            html += '<div class="mp-bar-fill" style="width:' + percent + '%;background:' + color + ';"></div></div></div>';
        });
        html += '</div>';
        return html;
    }

    function simpleTable(headers, rows, emptyMessage) {
        if (!rows || !rows.length) {
            return '<p class="mp-empty">' + escapeHtml(emptyMessage || 'Aucune donnée.') + '</p>';
        }
        var html = '<div class="mp-table-wrap"><table class="mp-table">';
        html += '<thead><tr>';
        headers.forEach(function (header) {
            html += '<th>' + escapeHtml(header) + '</th>';
        });
        html += '</tr></thead><tbody>';
        rows.forEach(function (row) {
            html += '<tr>';
            row.forEach(function (value) {
                html += '<td>' + value + '</td>';
            });
            html += '</tr>';
        });
        html += '</tbody></table></div>';
        return html;
    }

    function shortDate(value) {
        var text = String(value || '');
        return text.length > 10 ? text.slice(5, 10) : text.slice(5);
    }

    /** Accepte yyyy-mm-dd, dd/mm/yyyy et dd-mm-yyyy. */
    function normalizeDate(value) {
        var text = String(value || '').trim();
        var match = text.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (match) {
            return text;
        }
        match = text.match(/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/);
        if (match) {
            return match[3] + '-' + ('0' + match[2]).slice(-2) + '-' + ('0' + match[1]).slice(-2);
        }
        return new Date().toISOString().slice(0, 10);
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
})();
