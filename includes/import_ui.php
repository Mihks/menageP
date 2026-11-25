<!-- Fenêtre d'import de fichiers (autonome : ne dépend pas de Bootstrap ni de script.js) -->
<div id="importOverlay" class="mp-overlay" style="display: none;">
    <div class="mp-modal" role="dialog" aria-modal="true" aria-labelledby="importTitle">
        <div class="mp-modal-header">
            <h4 id="importTitle"><i class="fas fa-file-import"></i> Importer des fichiers dans la base de données</h4>
            <button type="button" id="importCloseBtn" class="mp-icon-btn" aria-label="Fermer">&times;</button>
        </div>
        <div class="mp-modal-body">
            <div class="mp-form-row">
                <div class="mp-field">
                    <label for="importFileInput"><strong>Fichiers à analyser</strong></label>
                    <input type="file" id="importFileInput" multiple accept=".xlsx,.xlsm,.csv,.tsv,.xml,.json,.pdf,.docx,.txt">
                    <small>Plusieurs fichiers peuvent être sélectionnés. Taille max : 20 Mo par fichier.</small>
                </div>
                <div class="mp-field">
                    <label for="importProfile"><strong>Type de données</strong></label>
                    <select id="importProfile">
                        <option value="compta" selected>Comptabilité → accounting_sales</option>
                        <option value="auto">Détection automatique</option>
                        <option value="commandes">Commandes</option>
                        <option value="services">Services / tarifs</option>
                    </select>
                    <small>Colonnes conservées : Date, Activité, Client, Détail, Numéro, Montant (FCFA), Statut.</small>
                </div>
                <button type="button" id="importAnalyzeBtn" class="btn btn-primary"><i class="fas fa-search"></i> Analyser</button>
                <button type="button" id="importCommitBtn" class="btn btn-success"><i class="fas fa-database"></i> Enregistrer en base</button>
            </div>

            <div id="importMessage" class="mp-message" style="display: none;"></div>

            <h5 class="mp-section-title">Aperçu des données extraites</h5>
            <div id="importPreview" class="mp-scroll"></div>

            <h5 class="mp-section-title">Historique des imports</h5>
            <div id="importHistory" class="mp-scroll"></div>
        </div>
    </div>
</div>
