<?php
require_once __DIR__ . '/includes/app_session.php';
$mpSessionUser = mp_current_user();

/** Versionne les fichiers locaux pour éviter que PHPDesktop ne serve une ancienne copie en cache. */
function mp_asset(string $path): string
{
    $file = __DIR__ . '/' . $path;
    $version = is_file($file) ? (string)filemtime($file) : '0';
    return $path . '?v=' . $version;
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="<?php echo mp_asset('css/bootstrap.min.css'); ?>" rel="stylesheet">
<!-- DataTables CSS -->
	<link rel="stylesheet" type="text/css" href="<?php echo mp_asset('css/jquery.dataTables.css'); ?>">
    <link rel="stylesheet" href="<?php echo mp_asset('css/hint.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo mp_asset('css/all.css'); ?>">
    <link rel="stylesheet" href="<?php echo mp_asset('css/jquery-ui.css'); ?>">
    <link rel="stylesheet" href="<?php echo mp_asset('css/style.css'); ?>">
    <title>Gestion de pressing</title>
</head>

<body>
    <header class="bg-primary text-white app-header">
        <div class="header-inner">
            <div class="header-brand">
                <span class="header-logo"><img src="images/menageP.jpg" alt="Logo Menage Propre"></span>
                <span class="header-brand-text">
                    <h2 class="app-title">Gestion de pressing <strong>Menage Propre</strong></h2>
                    <span class="app-subtitle"><i class="fas fa-magic"></i> Votre espace de gestion quotidienne</span>
                </span>
            </div>
            <button type="button" id="mpReloadBtn" class="mp-reload-btn" title="Recharger l'application" aria-label="Recharger l'application">
                <i class="fas fa-sync-alt" aria-hidden="true"></i><span class="mp-reload-label">Recharger</span>
            </button>
            <div id="notif" role="alert"></div>
        </div>
    </header>

    <div class="container main-container">
        <div class="card mb-4">
            <div class="card-header">
                <ul class="nav nav-tabs" id="myTab" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" id="commande-tab" data-toggle="tab" href="#commande" role="tab" aria-controls="commande" aria-selected="true"><i class="fas fa-receipt mr-1"></i> Commande</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="service-tab" data-toggle="tab" href="#service" role="tab" aria-controls="service" aria-selected="false"><i class="fas fa-concierge-bell mr-1"></i> Service</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="infosCompte-tab" data-toggle="tab" href="#infosCompte" role="tab" aria-controls="infosCompte" aria-selected="false"><i class="fas fa-user-cog mr-1"></i> Infos utilisateur</a>
                    </li>
                    <li class="nav-item" id="mpDashboardTabItem" style="display: none;">
                        <a class="nav-link" id="chiffres-tab" data-toggle="tab" href="#chiffres" role="tab" aria-controls="chiffres" aria-selected="false"><i class="fas fa-chart-bar mr-1"></i> Tableau de bord</a>
                    </li>
                    <li class="nav-item" id="mpAdminTabItem" style="display: none;">
                        <a class="nav-link" id="mpAdminTab" data-toggle="tab" href="#mpAdmin" role="tab" aria-controls="mpAdmin" aria-selected="false"><i class="fas fa-shield-alt mr-1"></i> Administration</a>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="myTabContent">
                    <!-- Ajouter une commande -->
                    <div class="tab-pane fade show active" id="commande" role="tabpanel" aria-labelledby="commande-tab" aria-label="Veuillez saisir le nom du client">
                    <div class="mp-command-actions">
                        <h6><i class="fas fa-plus-circle"></i> Ajouter une Commande</h6>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="ouvrirScanModal()">
                            <i class="fas fa-camera mr-1"></i> Scanner une photo
                        </button>
                    </div>
                    <form id="formAjout">
                        <div class="form-row">
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Veuillez saisir le nom du client">
                                <input id="nomId" type="text" class="form-control" placeholder="Nom du client">
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Veuillez saisir le numéro téléphone du client">
                                <input id="telId" type="text" class="form-control" placeholder="Téléphone">
                            </div>
                            <div class="form-group col-md-1 hint--top hint--rounded" aria-label="Veuillez saisir la quantité kg ou autre">
                                <input id="quantiteId" type="number" max="100" min="1" class="form-control" placeholder="Qte">
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Veuillez choisir le service voulu par le client">
                                <select class="form-control optionService" id="serviceId">
                                </select>
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Veuillez saisir l'avance (optionnelle)">
                                <input id="avanceId" type="text" class="form-control" placeholder="Avance (optionnelle)">
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Veuillez saisir une remise (optionnelle)">
                                <input id="remiseId" type="text" class="form-control" placeholder="remise (optionnelle)">
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" aria-label="Choisir la date de commande">
                                <input type="text" id="dateCmde" class="form-control">
                            </div>
                            <div class="form-group col-md-2 hint--top hint--rounded" id="divDateLivraison" style="display: none;"  aria-label="choisir la date de livraison">
                                <input type="text" id="dateLivraisonId" class="form-control">
                            </div>
                            <div class="form-group col-md-1 hint--top hint--info hint--rounded" id="divBtnDateLivraison" aria-label="Afficher la date de livraison">
                                <button id="toggleDateLivraison" type="button" class="btn btn-primary btn-block" ><i class="fas fa-eye"></i></button>
                            </div>
                            <div class="form-group col-md-1 hint--top hint--success hint--rounded" aria-label="Valider le formulaire">
                                <button id="myBtn" type="button" class="btn btn-success btn-block" onclick="ajouterCommande()"><i class="fas fa-check-circle"></i></button>
                            </div>
                        </div>
                    </form>
                    </div>
        
                    <!-- Ajouter un service -->
                    <div class="tab-pane fade" id="service" role="tabpanel" aria-labelledby="service-tab">
                            <div class="form-container" id="tabPanelService"></div>
                    </div>
        
                    <!-- Chiffres de ventes -->
                    <div class="tab-pane fade" id="infosCompte" role="tabpanel" aria-labelledby="infosCompte-tab">
                    <div class="card" style="max-width: 100%; margin: 0 auto; border: none; border-radius: 15px; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);">
                    <div class="card-body p-4 mp-account-card" id="compte">
                        <!-- User Information -->
                    </div>
                </div>

                        
                </div>

                <div class="tab-pane fade" id="chiffres" role="tabpanel" aria-labelledby="chiffres-tab">
                        
                        <div class="form-group col-md-2">
                            <label for="datePicker">Sélectionnez une date :</label>
                            <input type="date" id="datePicker" class="form-control" style="padding: 6px; border: 1px solid #cbd5e1; border-radius: 4px;">
                        </div>

                        <!-- Anciens conteneurs conservés pour compatibilité avec script.js -->
                        <div id="chiffresVentes" style="display: none;"></div>
                        <div id="chiffresVentesM" style="display: none;"></div>

                        <!-- Nouveau tableau de bord autonome -->
                        <div id="dashboardNew"></div>
                </div>

                <!-- Administration : sauvegarde et journal d'audit (admin uniquement) -->
                <div class="tab-pane fade" id="mpAdmin" role="tabpanel" aria-labelledby="mpAdminTab">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-database text-primary mr-2"></i> Sauvegarde de la base</h5>
                        </div>
                        <div class="card-body">
                            <p class="mp-admin-help">
                                Créez une copie de la base SQLite ou restaurez une sauvegarde. La restauration remplace
                                la base actuelle ; une copie de sécurité est créée automatiquement avant l’opération.
                            </p>
                            <div class="mp-admin-actions mb-3">
                                <button type="button" class="btn btn-primary" onclick="mpBackupCreate()">
                                    <i class="fas fa-save mr-1"></i> Créer une sauvegarde
                                </button>
                                <label class="btn btn-outline-primary mb-0" for="mpBackupFileInput">
                                    <i class="fas fa-upload mr-1"></i> Restaurer depuis un fichier
                                </label>
                                <input type="file" id="mpBackupFileInput" accept=".sqlite,.sqlite3,.db,.bak" class="d-none" onchange="mpBackupUpload(this)">
                                <button type="button" class="btn btn-outline-secondary" onclick="mpBackupList()">
                                    <i class="fas fa-sync-alt mr-1"></i> Actualiser
                                </button>
                            </div>
                            <div id="mpBackupList" class="mp-admin-list"><small>Chargement des sauvegardes…</small></div>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-history text-primary mr-2"></i> Journal d’audit</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row mp-audit-filters mb-3">
                                <div class="form-group col-md-3 mb-1">
                                    <label class="mp-scan-label" for="mpAuditAction">Action</label>
                                    <select id="mpAuditAction" class="form-control form-control-sm">
                                        <option value="">Toutes</option>
                                        <option value="create">Création</option>
                                        <option value="create_batch">Création groupée</option>
                                        <option value="update">Modification</option>
                                        <option value="status_change">Changement de statut</option>
                                        <option value="delete">Suppression</option>
                                        <option value="login">Connexion</option>
                                        <option value="login_failed">Échec connexion</option>
                                        <option value="logout">Déconnexion</option>
                                        <option value="import_commit">Import</option>
                                        <option value="sync">Synchronisation</option>
                                        <option value="sync_apply">Sync reçue</option>
                                        <option value="backup_create">Sauvegarde créée</option>
                                        <option value="backup_download">Sauvegarde téléchargée</option>
                                        <option value="backup_delete">Sauvegarde supprimée</option>
                                        <option value="backup_prune">Rétention appliquée</option>
                                        <option value="backup_restore">Restauration</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-4 mb-1">
                                    <label class="mp-scan-label" for="mpAuditSearch">Recherche</label>
                                    <input id="mpAuditSearch" type="search" class="form-control form-control-sm" placeholder="Utilisateur, module, référence…">
                                </div>
                                <div class="form-group col-md-2 mb-1">
                                    <label class="mp-scan-label" for="mpAuditLimit">Lignes</label>
                                    <select id="mpAuditLimit" class="form-control form-control-sm">
                                        <option value="50">50</option>
                                        <option value="100" selected>100</option>
                                        <option value="250">250</option>
                                        <option value="500">500</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-3 mb-1 d-flex align-items-end">
                                    <button type="button" class="btn btn-primary btn-sm mr-1" onclick="mpAuditLoad()">
                                        <i class="fas fa-filter mr-1"></i> Filtrer
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="mpAuditExport()">
                                        <i class="fas fa-file-csv mr-1"></i> CSV
                                    </button>
                                </div>
                            </div>
                            <div id="mpAuditList" class="mp-admin-list"><small>Chargement du journal…</small></div>
                        </div>
                    </div>
                </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body mp-sync-cta">
                <span class="mp-cta-icon"><i class="fas fa-sync-alt"></i></span>
                <div class="mp-cta-copy">
                    <h5 class="mb-1"><i class="fas fa-cloud-upload-alt text-primary mr-1"></i> Synchronisation</h5>
                    <small class="mp-help-inline">Publier les dernières données sur le site distant.</small>
                </div>
                <button type="button" id="syncBtn" class="btn btn-primary"><i class="fas fa-sync-alt mr-1"></i> Mettre à jour le site</button>
            </div>
         </div>

        <!-- Import de fichiers (XML, Excel, CSV, PDF, DOCX, JSON, TXT) -->
        <div class="card mb-4">
            <div class="card-body mp-import-cta">
                <span class="mp-cta-icon"><i class="fas fa-file-import"></i></span>
                <div class="mp-cta-copy">
                    <h5 class="mb-1">Import de fichiers</h5>
                    <small class="mp-help-inline">Excel, XML, CSV, PDF, DOCX, JSON, TXT → extraction et enregistrement en base</small>
                </div>
                <button type="button" id="importBtn" class="btn btn-primary"><i class="fas fa-upload"></i> Importer des fichiers</button>
            </div>
        </div>
         
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title">Listes des commandes</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                <table id="commandesTable" class="table table-striped myTab">
                    <thead class="thead-dark">
                        <tr>
                            <th scope="col"><i class="fa fa-hashtag" ></i></th>
                            <th scope="col"><i class="fa fa-user-circle" ></i> Nom</th>
                            <th scope="col"><i class="fa fa-phone" ></i> Tél.</th>
                            <th scope="col"><i class="fa fa-book" ></i> Service</th>
                            <th scope="col"><i class="fa fa-cubes" ></i> Quantité</th>
                            <th scope="col"><i class="fa fa-eur" ></i> Montant</th>
                            <th scope="col"><i class="fa fa-hourglass" ></i> Statut</th>
                            <th scope="col"><i class="fa fa-calendar" ></i> Commande</th>
                            <th scope="col"  style="display:none;"> date de tri</th>
                            <th scope="col"><i class="fa fa-calendar" ></i> Livraison</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="myTbody" style="text-align: center;"></tbody>
                </table>
                </div>
            </div>

        </div>
    </div>

	<footer class="bg-dark text-white mt-5 p-4 text-center">
		<div class="container">
			<div class="row">
				<div class="col-md-4">
					<h5>À propos de nous</h5>
					<p>Nous sommes une entreprise dédiée à fournir la meilleure gestion des pressing avec des solutions innovantes et faciles à utiliser.</p>
				</div>
				<div class="col-md-4">
					<h5>Contactez-nous</h5>
					<p>Email: contact@exemple.com</p>
					<p>Téléphone: +221 77 764 81 63</p>
				</div>
				<div class="col-md-4">
					<h5>Suivez-nous</h5>
					<a href="#" class="text-white mr-2"><i class="fab fa-facebook-f"></i></a>
					<a href="#" class="text-white mr-2"><i class="fab fa-twitter"></i></a>
					<a href="#" class="text-white"><i class="fab fa-linkedin-in"></i></a>
				</div>
			</div>
		</div>
		<div class="mt-3">
			<p>&copy; 2024 Gestion du pressing. Tous droits réservés.</p>
		</div>
	</footer>
	

    <!-- Modal -->
    <div class="modal fade" id="editModal" tabindex="-1" role="dialog" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">Éditer une commande</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="editNomId">Nom client</label>
                            <input id="editNomId" type="text" class="form-control">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="editTelId">Téléphone</label>
                            <input id="editTelId" type="text" class="form-control">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="editQuantiteId">Quantité</label>
                            <input id="editQuantiteId" type="number" class="form-control">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="editQuantiteId">liste des Services</label>
                            <select id="editServiceId" class="form-control optionService">
                            </select>
                        </div>
                    </div>
                    <input type="hidden" id="editIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" aria-label="Fermer" data-dismiss="modal">
                        <i class="fas fa-times-circle"></i></button>
                    </button>
                    <button type="button" class="btn btn-success hint--success hint--top hint--rounded" aria-label="Enregistrer" data-dismiss="modal" onclick="confirmEdit()">
                        <i class="fas fa-check-circle"></i></button>
                    </button>
                </div>
            </div>
        </div>
    </div>



    <!-- Modal editer user-->
    <div class="modal fade" id="editUserModal" tabindex="-1" role="dialog" aria-labelledby="editUserModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editUserModalLabel">Éditer utilisateur</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="editUserNomId">Pseudo</label>
                            <input id="editUserNomId" type="text" class="form-control">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="editPasswordId">Mot de passe</label>
                            <input id="editPasswordId" type="password" class="form-control" autocomplete="new-password" placeholder="Entre 8 et 72 caractères">
                        </div>
                    </div>
                    <div class="form-group mb-0">
                        <label for="editPasswordConfirmId">Confirmer le mot de passe</label>
                        <input id="editPasswordConfirmId" type="password" class="form-control" autocomplete="new-password" placeholder="Ressaisissez le mot de passe">
                    </div>
                    <input type="hidden" id="editUserIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" aria-label="Fermer" data-dismiss="modal">
                        <i class="fas fa-times-circle"></i></button>
                    </button>
                    <button type="button" class="btn btn-success hint--success hint--top hint--rounded" aria-label="Enregistrer" data-dismiss="modal" onclick="confirmEditUser()">
                        <i class="fas fa-check-circle"></i></button>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal nouvel utilisateur -->
    <div class="modal fade" id="addUserModal" tabindex="-1" role="dialog" aria-labelledby="addUserModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addUserModalLabel">Nouvel utilisateur</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fermer">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="newUserPseudo">Pseudo</label>
                        <input id="newUserPseudo" type="text" class="form-control" autocomplete="username" placeholder="Entre 5 et 25 caractères">
                    </div>
                    <div class="form-group">
                        <label for="newUserPassword">Mot de passe</label>
                        <input id="newUserPassword" type="password" class="form-control" autocomplete="new-password" placeholder="Entre 8 et 72 caractères">
                    </div>
                    <div class="form-group">
                        <label for="newUserPasswordConfirm">Confirmer le mot de passe</label>
                        <input id="newUserPasswordConfirm" type="password" class="form-control" autocomplete="new-password" placeholder="Ressaisissez le mot de passe">
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="newUserType">Type de compte</label>
                            <select id="newUserType" class="form-control">
                                <option value="gerant">Gérant</option>
                                <option value="admin">Administrateur</option>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="newUserTel">Téléphone (facultatif)</label>
                            <input id="newUserTel" type="text" class="form-control" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" aria-label="Fermer" data-dismiss="modal">
                        <i class="fas fa-times-circle"></i>
                    </button>
                    <button type="button" class="btn btn-success hint--success hint--top hint--rounded" aria-label="Créer l'utilisateur" onclick="confirmAddUser()">
                        <i class="fas fa-user-plus"></i> Créer
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal confirmation suppression utilisateur -->
    <div class="modal fade" id="deleteUserModal" tabindex="-1" role="dialog" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteUserModalLabel"><i class="fas fa-trash text-danger mr-2"></i> Confirmer la suppression</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fermer">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p id="deleteUserMessage"></p>
                    <p class="text-danger mb-0"><small>Cette action est définitive.</small></p>
                    <input type="hidden" id="deleteUserId">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Annuler</button>
                    <button type="button" class="btn btn-danger" id="deleteUserConfirmBtn" onclick="confirmerSuppressionUser()">
                        <i class="fas fa-trash"></i> Supprimer définitivement
                    </button>
                </div>
            </div>
        </div>
    </div>



    <!-- Modal editer Service-->
    <div class="modal fade" id="editServiceModal" tabindex="-1" role="dialog" aria-labelledby="editServiceModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editServiceModalLabel">Éditer Service</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="editServiceNomId">Nom du service</label>
                            <input id="editServiceNomId" type="text" class="form-control">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="editServicePrixId">Prix du service</label>
                            <input id="editServicePrixId" type="text" class="form-control">
                        </div>
                    </div>
                    <input type="hidden" id="editServiceIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" aria-label="Fermer" data-dismiss="modal">
                        <i class="fas fa-times-circle"></i></button>
                    </button>
                    <button type="button" class="btn btn-success hint--success hint--top hint--rounded" aria-label="Enregistrer" data-dismiss="modal" onclick="confirmEditService()">
                        <i class="fas fa-check-circle"></i></button>
                    </button>
                </div>
            </div>
        </div>
    </div>



    <!-- Modal de confirmation de suppression -->
    <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Confirmer la suppression</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="alert alert-danger" style="text-align: center;font-weight: bolder;">Êtes-vous sûr de vouloir supprimer cette commande ?</p>
                    <input type="hidden" id="deleteIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" data-dismiss="modal" aria-label="Annuler"> <i class="fas fa-times-circle"></i></button>
                    <button type="button" class="btn btn-danger hint--top hint--error hint--rounded" data-dismiss="modal" aria-label="Effacer définitivement" onclick="confirmDelete()"> <i class="fas fa-trash"></i></button>
                </div>
            </div>
        </div>
    </div>

        <!-- Modal de confirmation de suppression de service-->
        <div class="modal fade" id="deleteServiceModal" tabindex="-1" role="dialog" aria-labelledby="deleteServiceModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteServiceModalLabel">Confirmer la suppression du service</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="alert alert-danger" style="text-align: center;font-weight: bolder;">Êtes-vous sûr de vouloir supprimer ce service ?</p>
                    <input type="hidden" id="deleteServiceIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" data-dismiss="modal" aria-label="Annuler"> <i class="fas fa-times-circle"></i></button>
                    <button type="button" class="btn btn-danger hint--top hint--error hint--rounded" data-dismiss="modal" aria-label="Effacer définitivement" onclick="confirmDeleteService()"> <i class="fas fa-trash"></i></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de confirmation du statut de la commande -->
    <div class="modal fade" id="statutModal" tabindex="-1" role="dialog" aria-labelledby="statutModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="statutModalLabel"><i class="fa fa-hourglass"></i> Statut de commande </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="alert alert-info" style="text-align: center;font-weight: bolder;">Souhaitez-vous changer le statut cette commande ?</p>
                    <div class="form-row">
                        <div class="form-group col-12">
                            <select id="statutId" class="form-control">
                                <option value="En cours">En cours</option>
                                <option value="Terminé">Terminé</option>
                            </select>
                        </div>
                    </div>
                    <input type="hidden" id="statutIndex">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary hint--top hint--rounded" data-dismiss="modal" aria-label="Annuler"> <i class="fas fa-times-circle"></i></button>
                    <button type="button" class="btn btn-success hint--top hint--success hint--rounded" data-dismiss="modal" aria-label="Valider le changement de statut" onclick="confirmStatut()"> <i class="fas fa-check-circle"></i></button>
                </div>
            </div>
        </div>
    </div>

        <!-- Modal de liste des services  -->
        <div class="modal fade" id="serviceMenageModal" tabindex="-1" role="dialog" aria-labelledby="serviceMenageModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="serviceMenageModalLabel"><i class="fa fa-book"></i> Liste des services disponibles</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table id="serviceTable" class="table table-striped myTab">
                                <thead class="thead-dark" >
                                    <tr>
                                        <th scope="col"><i class="fa fa-book"></i> Nom du service</th>
                                        <th scope="col"><i class="fa fa-credit-card"></i> Prix du service</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="TbodyS" id="tbodyService" style="text-align: center;">
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary hint--top hint--rounded" data-dismiss="modal" aria-label="Fermer"> <i class="fas fa-times-circle"></i></button>
                    </div>
                </div>
            </div>
        </div>


        <!-- Modal facture  -->
        <div class="modal fade" id="factureModal" tabindex="-1" role="dialog" aria-labelledby="factureModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="factureModalLabel"><i class="fa fa-book"></i> Facture</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        
                            <div class="row">
                                <div class="col-md-12">
                                    <h2 class="invoice-title text-center">Facture</h2>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <address>
                                        <strong>Nom du client:</strong><br>
                                        <span id="factureNom">John Doe</span><br>
                                        <strong>Matricule:</strong> <span id="factureMatricule"></span><br>
                                        <strong>Numéro du client:</strong> <span id="factureTelephone"></span><br>
                                    </address>
                                </div>
                                <div class="col-md-6 text-right">
                                    <address>
                                        <strong>Service:</strong><br>
                                        <span class="factureService"></span><br>
                                        <strong>Statut:</strong> <span id="factureStatut"></span><br>
                                        <strong>Date Livraison:</strong> <span id="factureDate"></span>
                                    </address>
                                </div>
                            </div>
                        
                            <div class="row">
                                <div class="col-md-12">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>Service</th>
                                                <th>Prix service</th>
                                                <th> Quantité</th>
                                                <th>Réglement</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td class="factureService"></td>
                                                <td><span id="facturePrixService"></span> FCFA (Unitaire)</td>
                                                <td><span id="factureQuantite"></span></td>
                                                <td> Avance : <b><span id="facturePrixAvance"></span> FCFA</b>
                                                | Reste à payer : <b><span id="facturePrixReste" style="font-weigth:bolder"></span> FCFA</b></td>
                                            </tr>
                                            
                                            <tr>
                                                <td colspan="3" class="text-right total-row">Total:</td>
                                                <td class="total-row alert alert-secondary">
                                                <span id="facturePrix"></span> FCFA
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="3" class="text-right total-row">Remise:</td>
                                                <td class="total-row alert alert-danger">
                                                -<span id="factureRemise"></span> FCFA
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="3" class="text-right total-row">Montant à régler :</td>
                                                <td class="total-row alert alert-success">
                                                <span id="factureRegle"></span> FCFA
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        
                            <div class="row">
                                <div class="col-md-12 text-center">
                                    <p class="lead">Merci de votre confiance!</p>
                                </div>
                            </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary hint--top hint--rounded" data-dismiss="modal" aria-label="Fermer"> <i class="fas fa-times-circle"></i></button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Module scan OCR : photo ou webcam, liste éditable, validation groupée -->
        <div class="modal fade mp-scan-modal" id="scanModal" tabindex="-1" role="dialog" aria-labelledby="scanModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="scanModalLabel"><i class="fas fa-camera-retro mr-2"></i> Scanner une liste de commandes</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Fermer"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p class="mp-scan-intro mb-3">
                            <i class="fas fa-info-circle mr-1"></i> La lecture se fait sur votre ordinateur : nom, téléphone et quantité sont extraits de la photo.
                            Vérifiez chaque ligne, complétez les autres champs, puis validez la liste.
                        </p>

                        <div class="form-row mp-scan-toolbar">
                            <div class="form-group col-md-2">
                                <label class="mp-scan-label" for="scanDateCmde">Date commande</label>
                                <input type="date" id="scanDateCmde" class="form-control form-control-sm">
                            </div>
                            <div class="form-group col-md-2">
                                <label class="mp-scan-label" for="scanDateLivraison">Livraison</label>
                                <input type="date" id="scanDateLivraison" class="form-control form-control-sm">
                            </div>
                            <div class="form-group col-md-2">
                                <label class="mp-scan-label" for="scanService">Service</label>
                                <select id="scanService" class="form-control form-control-sm"></select>
                            </div>
                            <div class="form-group col-md-1">
                                <label class="mp-scan-label" for="scanAvance">Avance</label>
                                <input type="number" min="0" step="any" id="scanAvance" class="form-control form-control-sm" value="0">
                            </div>
                            <div class="form-group col-md-1">
                                <label class="mp-scan-label" for="scanRemise">Remise</label>
                                <input type="number" min="0" step="any" id="scanRemise" class="form-control form-control-sm" value="0">
                            </div>
                            <div class="form-group col-md-1">
                                <label class="mp-scan-label" for="scanEtat">Statut</label>
                                <select id="scanEtat" class="form-control form-control-sm">
                                    <option value="En cours" selected>En cours</option>
                                    <option value="Terminé">Terminé</option>
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                <label class="mp-scan-label">&nbsp;</label>
                                <button type="button" class="btn btn-secondary btn-sm btn-block" onclick="mpAppliquerAToutes()">
                                    <i class="fas fa-angle-double-right mr-1"></i> Appliquer
                                </button>
                            </div>
                            <div class="form-group col-md-1">
                                <label class="mp-scan-label">&nbsp;</label>
                                <button type="button" class="btn btn-outline-primary btn-sm btn-block" onclick="mpScanAjouterLigne()" title="Ajouter une ligne">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mp-scan-capture">
                            <div class="mp-scan-actions">
                                <label class="btn btn-primary btn-sm mb-0" id="mpScanFileBtn" for="scanFileInput">
                                    <i class="fas fa-image mr-1"></i> Choisir une photo
                                </label>
                                <input type="file" id="scanFileInput" accept="image/*" class="d-none">
                                <button type="button" id="mpScanCamBtn" class="btn btn-info btn-sm" onclick="mpScanDemarrerWebcam()">
                                    <i class="fas fa-video mr-1"></i> Utiliser la webcam
                                </button>
                                <button type="button" id="mpScanCaptureBtn" class="btn btn-success btn-sm" style="display: none;" onclick="mpScanCapturerWebcam()">
                                    <i class="fas fa-camera mr-1"></i> Prendre la photo
                                </button>
                                <button type="button" id="mpScanStopBtn" class="btn btn-outline-secondary btn-sm" style="display: none;" onclick="mpScanArreterWebcam()">
                                    <i class="fas fa-stop mr-1"></i> Arrêter
                                </button>
                            </div>
                            <div class="mp-scan-media">
                                <img id="mpScanPreview" alt="Aperçu de la photo scannée" style="display: none;">
                                <video id="mpScanVideo" autoplay playsinline style="display: none;"></video>
                                <canvas id="mpScanCanvas" class="d-none"></canvas>
                            </div>
                            <div class="mp-scan-status-wrap">
                                <div id="mpScanStatus" class="mp-scan-status">Choisissez une photo ou utilisez la webcam.</div>
                                <div class="progress mp-scan-progress">
                                    <div id="mpScanProgress" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                            <h6 class="mb-0"><i class="fas fa-list mr-1"></i> Commandes détectées <span id="mpScanCount" class="badge badge-primary ml-1">0 ligne</span></h6>
                            <label class="mb-0 mp-scan-label"><input type="checkbox" id="mpScanSelectAll" onchange="mpScanSelectAll(this.checked)"> Tout cocher</label>
                        </div>
                        <div class="table-responsive mp-scan-table-wrap">
                            <table class="table table-sm table-bordered mp-scan-table">
                                <thead class="thead-light">
                                    <tr>
                                        <th></th>
                                        <th>Matricule</th>
                                        <th>Nom</th>
                                        <th>Téléphone</th>
                                        <th>Quantité</th>
                                        <th>Date commande</th>
                                        <th>Service</th>
                                        <th>Avance</th>
                                        <th>Remise</th>
                                        <th>Livraison</th>
                                        <th>Statut</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="mpScanRows"></tbody>
                            </table>
                        </div>

                        <div class="mt-2">
                            <button type="button" id="mpScanBrutToggleBtn" class="btn btn-link btn-sm p-0">Afficher le texte lu par l'OCR</button>
                            <div id="mpScanBrutToggle" style="display: none;">
                                <textarea id="mpScanTexteBrut" class="form-control form-control-sm mt-1" rows="4" readonly></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Annuler</button>
                        <button type="button" id="mpScanValider" class="btn btn-success" onclick="mpValiderScan()" disabled>
                            <i class="fas fa-check-double mr-1"></i> Valider 0 commande
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Confirmation générique (sauvegarde / restauration) -->
        <div class="modal fade" id="mpConfirmModal" tabindex="-1" role="dialog" aria-labelledby="mpConfirmLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="mpConfirmLabel"><i class="fas fa-question-circle text-warning mr-2"></i> Confirmation</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Fermer"><span aria-hidden="true">&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p id="mpConfirmMessage" class="mb-0"></p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Annuler</button>
                        <button type="button" id="mpConfirmOkBtn" class="btn btn-danger">Confirmer</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal login -->
    <div class="modal fade" id="loginModal" tabindex="-1" role="dialog" aria-labelledby="loginModalLabel" aria-hidden="true" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="loginModalLabel"><i class="fas fa-user-shield text-primary mr-2"></i> Connexion</h5>
                </div>
                <div class="modal-body">
                    <div class="mp-login-brand">
                        <span class="header-logo"><img src="images/menageP.jpg" alt="Logo Menage Propre"></span>
                        <div>
                            <strong>Menage Propre</strong>
                            <small>Accédez à votre espace de gestion.</small>
                        </div>
                    </div>
                    <form id="loginForm">
                        <div class="form-group hint--top hint--rounded"  aria-label="Veuillez saisir votre pseudo">
                            <input type="text" class="form-control" id="username" placeholder="Pseudo" autocomplete="off" required>
                        </div>
                        <div class="form-group hint--top hint--rounded" aria-label="Veuillez le mot de passe">
                            <input type="password" class="form-control" id="password" placeholder="Mot de passe" autocomplete="off" required>
                        </div>
                    </form>
                </div>
                <div id="loginMessage" class="mp-alert" role="status" aria-live="polite" style="margin: 0 16px;"></div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" onclick="loginForm()">Se connecter</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Fenêtre d'import de fichiers (partagée avec indexs.php) -->
    <?php include __DIR__ . '/includes/import_ui.php'; ?>

    <script src="<?php echo mp_asset('js/jquery-3.5.1.min.js'); ?>"></script>
    <!-- Inclure jQuery UI -->
    <script src="<?php echo mp_asset('js/jquery-ui.min.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/bootstrap.min.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/popper.min.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/moment.min.js'); ?>"></script>

	<!-- DataTables JS -->
    <script type="text/javascript" charset="utf8" src="<?php echo mp_asset('js/jquery.dataTables.js'); ?>"></script>
    <script>
        // Session serveur (sans mot de passe) et jeton CSRF pour tous les appels AJAX.
        window.MP_SESSION = <?php echo json_encode($mpSessionUser, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.MP_CSRF = <?php echo json_encode(mp_csrf_token(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

        (function () {
            var nativeFetch = window.fetch;
            if (typeof nativeFetch === 'function') {
                window.fetch = function (input, init) {
                    init = init || {};
                    // On relit le jeton à chaque appel : il peut être renouvelé après la connexion.
                    var token = window.MP_CSRF || '';
                    var headers = new Headers(init.headers || (input && input.headers) || {});
                    if (token && !headers.has('X-CSRF-Token')) {
                        headers.set('X-CSRF-Token', token);
                    }
                    return nativeFetch.call(window, input, Object.assign({}, init, { headers: headers }));
                };
            }
            if (window.jQuery && window.jQuery.ajaxSetup) {
                window.jQuery.ajaxSetup({ headers: { 'X-CSRF-Token': window.MP_CSRF || '' } });
            }
        }());
    </script>
    <script src="<?php echo mp_asset('js/script.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/import.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/dashboard.js'); ?>"></script>
    <!-- OCR local : aucune photo n'est envoyée à un serveur externe -->
    <script src="<?php echo mp_asset('js/tesseract/tesseract.min.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/scan.js'); ?>"></script>
    <script src="<?php echo mp_asset('js/admin.js'); ?>"></script>
    <!-- <script src="https://cdn.jsdelivr.net/npm/chart.js"></script> -->
    <!-- <script src="js/chart.js"></script> -->
</body>

</html>
