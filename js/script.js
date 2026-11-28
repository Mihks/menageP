// Échappement des valeurs injectées dans du HTML.
function escapeHtml(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Classe Commande
class Service {
    constructor(nom,prix,id) {
        this.nom = nom;
        this.prix = prix;
        this.id = id;
    };



    static ajouterLesServices(nom_service, prix_service) {
        nom_service = nom_service.trim();
        prix_service = parseFloat(prix_service.trim());
        // Vérification si les deux champs sont bien remplis
        if (nom_service && prix_service) {
    
            if(nom_service.length < 2 || nom_service.length > 50 ){
                showNotification(`Le nombre de caractères pour le nom du service doit être compris entre 2 et 50.`, 'red');
                return;
            }
            
            if(prix_service < 1 || prix_service > 50000000 ){
                showNotification(`Le prix du service doit être compris entre 1 et 50 000 000.`, 'red');
                return;
            }
            
    
            fetch(`ajouterService.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ nom_service, prix_service }),
            })
            .then(response => response.json())
            .then((data) => {
                if (data.success) {
                    loadService(); // Charger les service après l'ajout du service
                    saveToLocalStorage();
                    showNotification(data.message, 'green');
                    document.getElementById('formService').reset();
                } else {
                    showNotification(data.message, 'red'); // Afficher une notification d'échec
                }
            })
            .catch((error) => {
                showNotification(`Erreur lors de l'ajout du service : ${error}`, 'red'); // Afficher une notification d'erreur
            });
        } else {
            // Notification si l'une des données n'a pas été saisie
            showNotification(`Au moins une des données n'a pas été saisie`, 'red');
        }
    };
    



    
static editerService(index,nomService,prixService) {
    const service = listServices[index];
    nomService = nomService.trim();
    prixService = parseFloat(prixService.trim());
    if (index && nomService && prixService) {

        if (nomService.length < 5 || nomService.length > 25) {
            showNotification('le pseudo doit contenir au moins 5 caractères mais pas plus de 25 caractères.','red');
            return;
        }

        if (prixService.length < 1 || prixService.length > 50000000) {
            showNotification('le prix n\'est pas valide.','red');
            return;
        }

        const userData = {
            id: service.id,
            nom_service: nomService,
            prix_service: prixService
        };
        
        
    // Send the data via AJAX
    fetch(`editService.php`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(userData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            $('#editServiceModal').modal('hide');
            showNotification(data.message, 'green');
            service.nom = nomService;
            service.prix = prixService;
            Service.updateSelectService();
            Service.updateListeService();
            saveToLocalStorage();
        } else {
            showNotification(data.message, 'red');
        }
    })
    .catch(error => {
        console.error('Erreur:', error);
        showNotification('Une erreur est survenue', 'red');
    });

    }else{
        showNotification('Veuillez bien remplir vos champs...', 'red');
    }
};


static supprimerService(index) {
    const id = listServices[index].id;
    fetch(`supprimerService.php?id=${encodeURIComponent(id)}`, {
        method: 'POST',
    })
    .then(response => response.json())
    .then((data) => {
        if (data.success) {
            listServices.splice(index, 1);
            Service.updateSelectService();
            Service.updateListeService();
            saveToLocalStorage();
            $('#deleteServiceModal').modal('hide');
            showNotification(data.message, 'green');
            //afficherChiffresVentes($('#datePicker').val());
        } else {
            showNotification(data.message, 'red');
        }
    }).catch((e) => {
        showNotification(`Erreur lors de la suppression du service : ${e}`, 'red');
    });
};



static updateSelectService(){
    // Sélectionne tous les éléments avec la classe `optionService`
    const optionServices = document.getElementsByClassName('optionService');
     // Met à jour chaque <select> avec les nouvelles options
    Array.from(optionServices).forEach(selectElement => {
        // Vide les options existantes
        selectElement.innerHTML = '';
        listServices.forEach(service => {
            const option = document.createElement('option');
            option.value = service.id;
            option.innerText = `${service.nom} - ${service.prix} Fcfa`;
            selectElement.appendChild(option);
        });
    });
};


static updateListeService(filteredService = listServices) {
    tbodyService.innerHTML = '';  // Vider le corps de la table
    filteredService.forEach((service, index) => {  // Parcourir chaque service dans la liste filtrée
        const row = document.createElement('tr');  // Créer une nouvelle ligne de tableau
        row.innerHTML = `
            <td class="mp-client-name">${escapeHtml(service.nom)}</td>
            <td class="mp-price">${escapeHtml(service.prix)}</td>
            <td>
                <div class="mp-action-btns">
                    <button class="btn btn-warning btn-sm hint--left hint--warning hint--rounded"
                            aria-label="Éditer les infos de ${service.nom}"
                            onclick="showEditServiceModal(${index})">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="btn btn-danger btn-sm hint--left hint--error hint--rounded"
                            aria-label="Retirer ${service.nom} de la base de données"
                            onclick="showDeleteServiceModal(${index})">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </td>`;
            
        tbodyService.appendChild(row);  // Ajouter la ligne de tableau au corps de la table
    });
    // Réinitialiser DataTable après mise à jour
    $('#serviceTable').DataTable().clear().rows.add(tbodyService.querySelectorAll('tr')).draw();
};


static updateTabService(){
if(sessions.typeUser == "admin"){
    const tabPanelService = document.getElementById('tabPanelService');
    tabPanelService.innerHTML = '';  // Vider le panneau de la table
    tabPanelService.innerHTML =`<h6><i class="fas fa-plus-circle"></i> Ajouter un Service</h6>
                                <form id="formService">
                                    <div class="form-row">
                                        <div class="form-group col-md-2">
                                            <input id="serviceNomId" type="text" class="form-control" placeholder="Nom du service">
                                        </div>
                                        <div class="form-group col-md-2">
                                            <input id="prixServiceId" type="text" class="form-control" placeholder="Prix du service">
                                        </div>
                                    
                                        <div class="form-group col-md-1">
                                            <button id="myBtnService" type="button" class="btn btn-success btn-block hint--top hint--success hint--rounded" aria-label="Ajouter un nouveau service" onclick="ajouterService()">
                                                <i class="fas fa-check-circle"></i>
                                            </button>
                                        </div>
                                        <div class="form-group col-md-1">
                                            <button type="button" class="btn btn-info btn-block hint--top hint--info hint--rounded" aria-label="Voir la liste des service" data-toggle="modal" data-target="#serviceMenageModal" >
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </div>
                                    </div>
                                </form>`;
        }
};





}



// classe Commande
class Commande {
    constructor(nom, telephone, quantite, idService, service = null, idCmde = null, prix = null, statut = null, dateCmde = null, dateLivraison = null,matricule=null,avance=null,remise=null) {
        this.nom = nom;
        this.telephone = telephone;
        this.quantite = quantite;
        this.idService = idService;
        this.service = service;
        this.idCmde = idCmde;
        this.prix = prix;
        this.statut = statut;
        this.dateCmde = dateCmde;
        this.dateLivraison = dateLivraison;
        this.matricule = matricule;
        this.avance = avance;
        this.remise = remise;
    }

    static ajouter(nom, telephone, quantite, idService, avance,remise,dateCmde,dateLivraison) {
        nom = nom.trim().toLowerCase();
        telephone = telephone.trim();
        quantite = parseFloat(quantite.trim());
        idService = idService.trim();
        avance = parseFloat(avance.trim());
        remise = parseFloat(remise.trim());

        if (nom && telephone && quantite && idService && dateCmde ) {
            
            // Vérification de la longueur du nom
            if (nom.length < 2 || nom.length > 20) {
                showNotification('Le nom doit être compris entre 2 et 20 caractères.', 'red');
                return;
            }
            
            // Vérification du format du numéro de téléphone
            if (!isValidSenegalPhoneNumber(telephone)) {
                showNotification('le numéro ne respecte pas le format requis.', 'red');
                return;
            }

            // Vérification de la quantité (doit être entre 1 et 100)
            if (quantite < 1 || quantite > 100) {
                showNotification('La quantité doit être comprise entre 1 et 100.', 'red');
                return;
            }

            

            // Vérification de l'existence de l'ID de service dans la liste
            if (!listServices.find(service => service.id == idService)) {
                showNotification("Cet ID de service n'existe pas.", 'red');
                return;
            }

            const serviceS = listServices.find(service => service.id == idService);
            const prixComp = parseFloat(serviceS.prix * quantite);

            // Vérification de la valeur de avance
            if ((!isNaN(avance) && avance > prixComp) || avance < 0) {
                showNotification("L'avance doit être inférieure ou égale au prix à payer.", 'red');
                return;
            }


            // Vérification de la valeur de avance
            if ((!isNaN(remise) && remise > prixComp) || remise < 0) {
                showNotification("La doit être inférieure ou égale au prix à payer.", 'red');
                return;
            }


            fetch(`ajouter.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    nom: nom,
                    telephone: telephone,
                    quantite: quantite,
                    idService: idService,
                    avance: avance,
                    remise: remise,
                    dateCmde: dateCmde,
                    dateLivraison: dateLivraison || null
                }),
            })
            .then(response => response.json())
            .then((data) => {
                if (data.success) {
                    loadCommandes();
                    afficherChiffresVentes($('#datePicker').val());
                    afficherChiffresVentesMensuel($('#datePicker').val());
                    showNotification(data.message, 'green');
                    document.getElementById('formAjout').reset();
                    $('#dateCmde').val(today);
                    $('#dateLivraisonId').val(dateLivraison);
                    saveToLocalStorage();
                } else {
                    showNotification(data.message, 'red');
                }
            })
            .catch((error) => {
                showNotification(`Erreur lors de l'ajout de la commande ${error}`, 'red');
            });
        } else {
            showNotification(`Au moins une des données n'a pas été saisie`, 'red');
        }
    }

    static supprimer(index) {
        const id = listCommandes[index].idCmde;
        fetch(`supprimer.php?id=${encodeURIComponent(id)}`, {
            method: 'POST',
        })
        .then(response => response.json())
        .then((data) => {
            if (data.success) {
                listCommandes.splice(index, 1);
                Commande.updateListe();
                $('#deleteModal').modal('hide');
                showNotification(data.message, 'green');
                afficherChiffresVentes($('#datePicker').val());
                afficherChiffresVentesMensuel($('#datePicker').val());
                saveToLocalStorage();
            } else {
                showNotification(data.message, 'red');
            }
        }).catch(() => {
            showNotification(`Erreur lors de la suppression de la commande.`, 'red');
        });
    }

    static editer(index, nom, telephone, quantite, idService) {

        nom = nom.trim().toLowerCase();
        telephone = telephone.trim();
        quantite = parseFloat(quantite.trim());
        idService = idService.trim();

        // Vérification de la longueur du nom
        if (nom.length < 2 || nom.length > 20) {
            showNotification('Le nom doit être compris entre 2 et 20 caractères.', 'red');
            return;
        }
        
        // Vérification du format du numéro de téléphone
        if (!isValidSenegalPhoneNumber(telephone)) {
            showNotification('le numéro ne respecte pas le format requis.', 'red');
            return;
        }

        // Vérification de la quantité (doit être entre 1 et 100)
        if (quantite < 1 || quantite > 100) {
            showNotification('La quantité doit être comprise entre 1 et 100.', 'red');
            return;
        }

        // Vérification de l'existence de l'ID de service dans la liste
        if (!listServices.find(service => service.id == idService)) {
            showNotification("Cet ID de service n'existe pas.", 'red');
            return;
        }

        const id = listCommandes[index].idCmde;
        const date_cmde = listCommandes[index].dateCmde;
        const statut_cmde = listCommandes[index].statut;
        const date_livraison = listCommandes[index].dateLivraison;
        const matricule = listCommandes[index].matricule;
        
        fetch(`editer.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ id, nom, telephone, quantite, idService }),
        })
        .then(response => response.json())
        .then((data) => {
            if (data.success) {
                
                const searchService = listServices.find(service => service.id == idService);
                const prixTotal = searchService.prix * quantite;
                const nom_service = searchService.nom;
                listCommandes[index] = new Commande(nom, telephone, quantite, idService,
                nom_service, id, prixTotal, statut_cmde, date_cmde, date_livraison,matricule);
                Commande.updateListe();
                $('#editModal').modal('hide');
                showNotification(data.message, 'green');
                afficherChiffresVentes($('#datePicker').val());
                afficherChiffresVentesMensuel($('#datePicker').val());
                saveToLocalStorage();
            } else {
                showNotification(data.message, 'red');
            }
        })
        .catch((error) => {
            showNotification(`Erreur lors de la modification de la commande. ${error}`, 'red');
        });
    }

    static statut(index, statut) {
        const id = listCommandes[index].idCmde;
        const now = moment();
        const formattedDate = statut == "En cours" ? null : now.format('YYYY-MM-DD HH:mm:ss');
        fetch(`edit_statut.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ id, statut,formattedDate}),
        })
        .then(response => response.json())
        .then((data) => {
            if (data.success) {
                listCommandes[index].statut = statut;
                listCommandes[index].dateLivraison = formattedDate;
                Commande.updateListe();
                $('#statutModal').modal('hide');
                showNotification(data.message, 'green');
                afficherChiffresVentes($('#datePicker').val());
                afficherChiffresVentesMensuel($('#datePicker').val());
                saveToLocalStorage();
            } else {
                showNotification(data.message, 'red');
            }
        })
        .catch((error) => {
            showNotification(`Erreur lors de la modification du statut de la commande. ${error}`, 'red');
        });
    };

    static updateListe(filteredCommandes = listCommandes) {
        tabBody.innerHTML = '';
        filteredCommandes.forEach((commande, index) => {
            const row = document.createElement('tr');
            const enCours = commande.statut === 'En cours';
            const statutBadge = `<span class="mp-badge ${enCours ? 'is-warning' : 'is-success'}">${escapeHtml(commande.statut)}</span>`;
            const livraisonBadge = commande.dateLivraison === null
                ? '<span class="mp-badge is-muted">Non défini</span>'
                : `<span class="mp-badge is-info">${escapeHtml(formatDate(new Date(commande.dateLivraison)))}</span>`;
            row.innerHTML = `
            <td><small class="mp-matricule">${escapeHtml(commande.matricule)}</small></td>
            <td class="mp-client-name">${escapeHtml(commande.nom)}</td>
            <td>${escapeHtml(commande.telephone)}</td>
            <td>${escapeHtml(commande.service)}</td>
            <td>${escapeHtml(commande.quantite)}</td>
            <td class="mp-price hint--top hint--warning hint--rounded" aria-label="${escapeHtml(commande.prix)} Fcfa">${escapeHtml(commande.prix)}</td>
            <td>${statutBadge}</td>
            <td>${escapeHtml(formatDate(new Date(commande.dateCmde)))}</td>
            <td>${escapeHtml(commande.dateCmde)}</td>
            <td>${livraisonBadge}</td>
            <td>
                <div class="mp-action-btns">
                    <button class="btn btn-info btn-sm hint--top hint--rounded" aria-label="Afficher la facture du ${commande.telephone}" onclick="showFactureModal(${index})">
                        <i class="fas fa-eye"></i>
                    </button>
                    <button class="btn ${commande.statut === 'En cours' ? 'btn-secondary' : 'btn-success'} btn-sm hint--top hint--rounded" aria-label="Editer le statut de commande de ${commande.nom}" onclick="showStatutModal(${index})">
                        <i class="fas ${commande.statut === 'En cours' ? 'fa-unlock' : 'fa-lock'}"></i>
                    </button>
                    ${sessions.typeUser === "admin" ? `
                        <button class="btn btn-warning btn-sm hint--left hint--warning hint--rounded" aria-label="Editer les infos de ${commande.nom}" onclick="showEditModal(${index})">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-danger btn-sm hint--left hint--error hint--rounded" aria-label="Retirer ${commande.nom} de la base de données" onclick="showDeleteModal(${index})">
                            <i class="fas fa-trash"></i>
                        </button>` : ''}
                </div>
            </td>
        `;
        
            tabBody.appendChild(row);
        });

        // Réinitialiser DataTable après mise à jour
        $('#commandesTable').DataTable().clear().rows.add(tabBody.querySelectorAll('tr')).draw();
    }

    
}



//fonction
const getDateOnly = (datetime)=> {
    return datetime.toISOString().split('T')[0];
}
const getTime = (date)=> {
    if (!(date instanceof Date) || isNaN(date.getTime())) {
        return '00:00:00'; // Valeur par défaut pour les données invalides
    }
    return date.toTimeString().split(' ')[0];
}

const formatDate = (date)=> {
    // Vérifiez si la date est valide
    if (isNaN(date.getTime())) {
        return 'Date invalide';
    }

    // Définir les noms des jours de la semaine et des mois
    const days = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'];
    const months = ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];

    // Extraire les parties de la date
    const dayName = days[date.getDay()];
    const monthName = months[date.getMonth()];
    const day = date.getDate();
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const seconds = String(date.getSeconds()).padStart(2, '0');
    // Formater la date
    return getTime(date) === "00:00:00"? `${dayName} ${day} ${monthName} ${year}` : `${dayName} ${day} ${monthName} ${year} ${hours}:${minutes}`;
}

// Variables globales
let listCommandes = [];
let listServices = [];
let sessions = {};
let adminUsers = [];
let loginRetry = false;
const notification = document.getElementById('notif');
const tabBody = document.querySelector('.myTbody');
const tbodyService = document.querySelector('.TbodyS');
//const serverUrl ='';
// Options de localisation en français
let options = {
    dateFormat: 'yy-mm-dd',  // Format de date
    monthNames: ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
    monthNamesShort: ['jan', 'fév', 'mar', 'avr', 'mai', 'juin', 'juil', 'août', 'sep', 'oct', 'nov', 'déc'],
    dayNames: ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
    dayNamesShort: ['dim', 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam'],
    dayNamesMin: ['Di', 'Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa'],
    firstDay: 1  // Lundi comme premier jour de la semaine
};
 // Obtenez la date du jour au format "yyyy-mm-dd"
let today = new Date().toISOString().split('T')[0];
// Obtenez la date actuelle ajustée pour Dakar
//let today = moment().tz('Africa/Dakar').startOf('day').toDate();

let loaderTableFR = {
    "language": {
        "sProcessing": "Traitement en cours...",
        "sSearch": "Rechercher&nbsp;:",
        "sLengthMenu": "Afficher _MENU_ &eacute;l&eacute;ments",
        "sInfo": "Affichage de l'&eacute;l&eacute;ment _START_ &agrave; _END_ sur _TOTAL_ &eacute;l&eacute;ments",
        "sInfoEmpty": "Affichage de l'&eacute;l&eacute;ment 0 &agrave; 0 sur 0 &eacute;l&eacute;ments",
        "sInfoFiltered": "(filtr&eacute; de _MAX_ &eacute;l&eacute;ments au total)",
        "sInfoPostFix": "",
        "sLoadingRecords": "Chargement en cours...",
        "sZeroRecords": "Aucun &eacute;l&eacute;ment &agrave; afficher",
        "sEmptyTable": "Aucune donn&eacute;e disponible dans le tableau",
        "oPaginate": {
            "sFirst": "Premier",
            "sPrevious": "Pr&eacute;c&eacute;dent",
            "sNext": "Suivant",
            "sLast": "Dernier"
        },
        "oAria": {
            "sSortAscending": ": activer pour trier la colonne par ordre croissant",
            "sSortDescending": ": activer pour trier la colonne par ordre d&eacute;croissant"
        },
        "select": {
            "rows": {
                "_": "%d lignes séléctionnées",
                "0": "Aucune ligne séléctionnée",
                "1": "1 ligne séléctionnée"
            }
        }
    }
}


// Fonctions utilitaires affiche notification
const showNotification = (message, color) => {
    const tone = color === 'red' ? 'is-error' : color === 'green' ? 'is-success' : 'is-info';
    notification.innerHTML = `<span class="mp-toast ${tone}" role="status"><img src="images/notification.gif" alt=""> <span>${escapeHtml(message)}</span></span>`;
    window.clearTimeout(showNotification.timer);
    showNotification.timer = window.setTimeout(() => {
        notification.innerHTML = `<span class="mp-notif-idle"><img src="images/lessive.gif" alt="" width="34" height="34"></span>`;
    }, 5000);
};

const ajouterCommande = () => {
    const nomCmde = document.getElementById('nomId').value;
    const telephoneCmde = document.getElementById('telId').value;
    const quantiteCmde = document.getElementById('quantiteId').value;
    const idserviceCmde = document.getElementById('serviceId').value;
    const avance = document.getElementById('avanceId').value;
    const remise = document.getElementById('remiseId').value;
    const dateCmde = document.getElementById('dateCmde').value;
    const dateLivraison = document.getElementById('dateLivraisonId').value;
    Commande.ajouter(nomCmde, telephoneCmde, quantiteCmde, idserviceCmde,avance,remise,dateCmde,dateLivraison);
};

const ajouterService = () => {
    const nomService = document.getElementById('serviceNomId').value;
    const prixService = document.getElementById('prixServiceId').value;
    Service.ajouterLesServices(nomService,prixService);
    
};

// Fonction pour vérifier la session utilisateur
const checkUserSession = () => {

    // Vérifier si les données de session existent
    if (sessions) {
        // Vérifier si l'utilisateur est connecté
        if (sessions.id) {
            $("#loginModal").modal('hide');
            loadUser();
            loadService();
            // Si l'utilisateur est un admin, mettre à jour l'onglet Service
            if (sessions.typeUser === "admin") {
                Service.updateTabService();
            }
            loadCommandes();
            saveToLocalStorage();
            afficherChiffresVentes($('#datePicker').val());
            afficherChiffresVentesMensuel($('#datePicker').val());
            window.dispatchEvent(new Event('mp:session'));
            //showNotification(`Bienvenue ${sessions.pseudo}`, 'green');
        } else {
            $("#loginModal").modal('show');
            window.dispatchEvent(new Event('mp:session'));
        }
    } else {
        // Si aucune session n'est trouvée, afficher le modal de connexion
        $("#loginModal").modal('show');
        window.dispatchEvent(new Event('mp:session'));
    }
};





const loadUser = ()=>{
    const compte = document.getElementById('compte');
    if (!compte) {
        return;
    }
    const pseudo = escapeHtml(sessions.pseudo);
    const typeUser = escapeHtml(sessions.typeUser);
    const isAdmin = sessions.typeUser === 'admin';
    compte.innerHTML = `<div class="mp-account-info">
                            <h5 class="mp-account-title"><i class="fas fa-user-circle"></i> Mon Compte</h5>
                            <p class="mp-field-label">Pseudo</p>
                            <p class="mp-field-value" id="compteNomUser">${pseudo}</p>

                            <p class="mp-field-label">Type de compte</p>
                            <p class="mp-field-value" id="compteTypeUser"><span class="mp-badge ${isAdmin ? 'is-info' : 'is-muted'}">${typeUser}</span></p>

                            <p class="mp-field-label">Mot de passe</p>
                            <p class="mp-field-value mp-password-dots">••••••••</p>
                        </div>

                        <div class="mp-account-actions">
                            <button id="buttonEditUser" class="btn btn-outline-primary btn-rounded" aria-label="Editer les informations de ${pseudo}" onclick="showEditUserModal(${Number(sessions.id)})">
                                <i class="fas fa-edit"></i> Editer les informations
                            </button>
                            <button class="btn btn-danger btn-rounded" aria-label="Deconnexion" onclick="deconn()">
                                <i class="fas fa-sign-out-alt"></i> Déconnexion
                            </button>
                        </div>
                        ${isAdmin ? `
                        <div class="mp-users-admin">
                            <div class="d-flex justify-content-between align-items-center flex-wrap">
                                <h6 class="mp-users-title"><i class="fas fa-user-cog"></i> Utilisateurs</h6>
                                <button type="button" class="btn btn-outline-success btn-sm" onclick="showAddUserModal()">
                                    <i class="fas fa-user-plus"></i> Nouvel utilisateur
                                </button>
                            </div>
                            <div id="usersList" class="mp-users-list"><small>Chargement des utilisateurs…</small></div>
                        </div>` : ''}`;
    if (isAdmin) {
        loadUsers();
    }
};

const loadCommandes = () => {
    fetch(`get_commandes.php`)
        .then(response => response.json())
        .then(commandes => {
            if (commandes.success) {
                listCommandes = commandes.result.map(commande => new Commande(
                    commande.nom_client, commande.tel_client, commande.quantite, commande.id_service,
                    commande.nom_service, commande.idCmde, commande.prix, commande.etat,
                    commande.date_cmde, commande.date_livraison,commande.matricule,commande.avance,commande.remise
                ));
                Commande.updateListe();
                saveToLocalStorage();
            }else{
                showNotification(`${commandes.message}`, 'red');
            }
            
        }).catch((error) => {
            showNotification(`Erreur lors du chargement des commandes : ${error}`, 'red');
        });
};



const loadService = () => {
        fetch(`get_services.php`)
        .then(response => response.json())
        .then(services => {
            if (services.success) {
                listServices = services.result.map(service=> new Service(service.nom_service,service.prix_service,service.id));
                Service.updateSelectService();
                Service.updateListeService();
            }else{
                showNotification(`${services.message}`, 'red');
            }
        })
        .catch((e) => {
            showNotification(`Erreur lors du chargement des services : ${e}`, 'red');
        });
    
};



const showDeleteModal = (index) => {
    document.getElementById('deleteIndex').value = index;
    $('#deleteModal').modal('show');
};

const showDeleteServiceModal = (index) => {
    document.getElementById('deleteServiceIndex').value = index;
    $('#serviceMenageModal').modal('hide');
    $('#deleteServiceModal').modal('show');
};

const confirmDelete = () => {
    const index = document.getElementById('deleteIndex').value;
    Commande.supprimer(index);
};

const confirmDeleteService = () => {
    const index = document.getElementById('deleteServiceIndex').value;
    Service.supprimerService(index);
};

const showEditModal = (index) => {
    const commande = listCommandes[index];
    document.getElementById('editNomId').value = commande.nom;
    document.getElementById('editTelId').value = commande.telephone;
    document.getElementById('editQuantiteId').value = commande.quantite;
    document.getElementById('editServiceId').value = commande.idService;
    document.getElementById('editIndex').value = index;
    $('#editModal').modal('show');
};

const showEditServiceModal = (index) => {
    const service = listServices[index];
    document.getElementById('editServiceNomId').value = service.nom;
    document.getElementById('editServicePrixId').value = service.prix;
    document.getElementById('editServiceIndex').value = index;
    $('#serviceMenageModal').modal('hide');
    $('#editServiceModal').modal('show');
};

const showEditUserModal = (user_id) => {
    // Le mot de passe n'est jamais pré-rempli : il doit être ressaisi et confirmé.
    const id = Number(user_id);
    const found = adminUsers.find(user => Number(user.id) === id);
    const isSelf = id === Number(sessions.id);
    const pseudo = found ? found.pseudo : (isSelf ? sessions.pseudo : '');

    if (!pseudo) {
        showNotification('Utilisateur non trouvé', 'red');
        return;
    }

    document.getElementById('editUserNomId').value = pseudo;
    document.getElementById('editPasswordId').value = '';
    document.getElementById('editPasswordConfirmId').value = '';
    document.getElementById('editUserIndex').value = id;

    $('#editUserModal').modal('show');
};



const showFactureModal = (index) => {
    const commande = listCommandes[index];
    const idService = listCommandes[index].idService;
    const service = listServices.find(service => service.id == idService);

    const prix = parseFloat(commande.prix) || 0;  // Si commande.prix est NaN ou undefined, assigner 0
    const remise = parseFloat(commande.remise) || 0;  // Si commande.remise est NaN ou undefined, assigner 0
    const avanceNum = parseFloat(commande.avance) || 0;  // Assurez-vous que avance est un nombre
    const quantite = parseFloat(commande.quantite) || 1; // Si commande.quantite est NaN ou undefined/null, assigner 1
    const reste = prix - avanceNum;
    const prixService = prix / quantite;
    const montantRegle = prix - remise;

    // Mettre à jour les éléments du modal avec les informations de la commande
    document.getElementById('factureNom').textContent = commande.nom;
    document.getElementById('factureTelephone').textContent = commande.telephone;
    document.getElementById('factureMatricule').textContent = commande.matricule;
    $('.factureService').text(service.nom);
    document.getElementById('factureDate').innerHTML = commande.dateLivraison === null ? 'Non défini' : commande.dateLivraison;
    document.getElementById('facturePrixAvance').innerHTML = avanceNum;
    document.getElementById('facturePrixReste').textContent = reste;
    document.getElementById('factureStatut').textContent = commande.statut;
    document.getElementById('facturePrix').textContent = prix;
    document.getElementById('factureQuantite').textContent = commande.quantite;
    document.getElementById('facturePrixService').textContent = prixService;
    document.getElementById('factureRemise').textContent = remise;
    document.getElementById('factureRegle').textContent = montantRegle;

    // Afficher le modal
    $('#factureModal').modal('show');
};


const confirmEdit = () => {
    const index = document.getElementById('editIndex').value;
    const nom = document.getElementById('editNomId').value;
    const telephone = document.getElementById('editTelId').value;
    const quantite = document.getElementById('editQuantiteId').value;
    const idService = document.getElementById('editServiceId').value;
    Commande.editer(index, nom, telephone, quantite, idService);
};


const confirmEditService = () => {
    const index = document.getElementById('editServiceIndex').value;
    const nomservice = document.getElementById('editServiceNomId').value;
    const prixservice = document.getElementById('editServicePrixId').value;
    Service.editerService(index, nomservice, prixservice);
};
const confirmEditUser = () => {
    const index = document.getElementById('editUserIndex').value;
    const nom = document.getElementById('editUserNomId').value;
    const password = document.getElementById('editPasswordId').value;
    const passwordConfirm = document.getElementById('editPasswordConfirmId').value;
    editerUser(index, nom, password, passwordConfirm);
};

const loadUsers = () => {
    const container = document.getElementById('usersList');
    if (!container) {
        return;
    }
    fetch(`get_users.php`)
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                container.textContent = data.message || 'Impossible de charger les utilisateurs.';
                return;
            }
            const users = data.users || [];
            adminUsers = users;
            if (users.length === 0) {
                container.textContent = 'Aucun utilisateur enregistré.';
                return;
            }
            let html = '<div class="table-responsive"><table class="table table-sm table-striped mp-users-table">';
            html += '<thead><tr><th>Pseudo</th><th>Type</th><th>Téléphone</th><th>Actions</th></tr></thead><tbody>';
            users.forEach(user => {
                const isSelf = Number(user.id) === Number(sessions.id);
                const typeClass = user.typeUser === 'admin' ? 'is-info' : 'is-muted';
                const editBtn = `<button type="button" class="btn btn-outline-primary btn-sm" aria-label="Éditer le compte de ${escapeHtml(user.pseudo)}" onclick="showEditUserModal(${Number(user.id)})"><i class="fas fa-edit"></i> Éditer</button>`;
                const deleteBtn = isSelf
                    ? '<span class="mp-badge is-muted">Vous</span>'
                    : `<button type="button" class="btn btn-danger btn-sm" aria-label="Supprimer le compte de ${escapeHtml(user.pseudo)}" onclick="demanderSuppressionUser(${Number(user.id)}, this)"><i class="fas fa-trash"></i> Supprimer</button>`;
                const action = `<div class="mp-users-actions">${editBtn}${deleteBtn}</div>`;
                html += `<tr><td class="mp-client-name">${escapeHtml(user.pseudo)}</td><td><span class="mp-badge ${typeClass}">${escapeHtml(user.typeUser)}</span></td><td>${escapeHtml(user.tel || '—')}</td><td>${action}</td></tr>`;
            });
            html += '</tbody></table></div>';
            container.innerHTML = html;
        })
        .catch(() => {
            container.textContent = 'Erreur lors du chargement des utilisateurs.';
        });
};

const showAddUserModal = () => {
    ['newUserPseudo', 'newUserPassword', 'newUserPasswordConfirm', 'newUserTel'].forEach(id => {
        const field = document.getElementById(id);
        if (field) field.value = '';
    });
    const typeField = document.getElementById('newUserType');
    if (typeField) typeField.value = 'gerant';
    $('#addUserModal').modal('show');
};

const confirmAddUser = () => {
    ajouterUser(
        document.getElementById('newUserPseudo').value,
        document.getElementById('newUserPassword').value,
        document.getElementById('newUserPasswordConfirm').value,
        document.getElementById('newUserType').value,
        document.getElementById('newUserTel').value
    );
};

const ajouterUser = (pseudo, password, passwordConfirm, typeUser, tel) => {
    pseudo = String(pseudo || '').trim();
    password = String(password || '');
    passwordConfirm = String(passwordConfirm || '');
    tel = String(tel || '').trim();

    if (!pseudo || !password) {
        showNotification('Renseignez le pseudo et le mot de passe.', 'red');
        return;
    }
    if (pseudo.length < 5 || pseudo.length > 25) {
        showNotification('Le pseudo doit contenir entre 5 et 25 caractères.', 'red');
        return;
    }
    if (password.length < 8 || password.length > 72) {
        showNotification('Le mot de passe doit contenir entre 8 et 72 caractères.', 'red');
        return;
    }
    if (password !== passwordConfirm) {
        showNotification('Les mots de passe ne correspondent pas.', 'red');
        return;
    }
    if (['admin', 'gerant'].indexOf(typeUser) === -1) {
        showNotification('Type de compte invalide.', 'red');
        return;
    }

    fetch(`addUser.php`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            pseudo: pseudo,
            password: password,
            password_confirmation: passwordConfirm,
            typeUser: typeUser,
            tel: tel
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification(data.message, 'green');
            $('#addUserModal').modal('hide');
            loadUsers();
        } else {
            showNotification(data.message, 'red');
        }
    })
    .catch(() => {
        showNotification('Une erreur est survenue lors de l’ajout de l’utilisateur.', 'red');
    });
};

const demanderSuppressionUser = (userId, button) => {
    userId = Number(userId);
    if (!userId || userId === Number(sessions.id)) {
        showNotification('Vous ne pouvez pas supprimer votre propre compte.', 'red');
        return;
    }
    const row = button && button.closest ? button.closest('tr') : null;
    const pseudo = row && row.cells && row.cells[0] ? row.cells[0].textContent.trim() : 'ce compte';
    const idField = document.getElementById('deleteUserId');
    const messageField = document.getElementById('deleteUserMessage');
    if (!idField || !messageField) {
        showNotification('Formulaire de confirmation indisponible.', 'red');
        return;
    }
    idField.value = String(userId);
    messageField.textContent = 'Voulez-vous vraiment supprimer le compte « ' + pseudo + ' » ?';
    $('#deleteUserModal').modal('show');
};

// Conservé pour compatibilité : ouvre la confirmation au lieu de supprimer directement.
const supprimerUser = (userId, button) => {
    demanderSuppressionUser(userId, button);
};

const confirmerSuppressionUser = () => {
    const idField = document.getElementById('deleteUserId');
    const userId = idField ? Number(idField.value) : 0;
    if (!userId || userId === Number(sessions.id)) {
        $('#deleteUserModal').modal('hide');
        showNotification('Vous ne pouvez pas supprimer votre propre compte.', 'red');
        return;
    }
    const confirmButton = document.getElementById('deleteUserConfirmBtn');
    if (confirmButton) confirmButton.disabled = true;
    $('#deleteUserModal').modal('hide');
    fetch(`deleteUser.php`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({ user_id: userId })
    })
    .then(response => response.json())
    .then(data => {
        showNotification(data.message || (data.success ? 'Utilisateur supprimé.' : 'Suppression impossible.'), data.success ? 'green' : 'red');
        loadUsers();
    })
    .catch(() => {
        showNotification('Une erreur est survenue lors de la suppression de l’utilisateur.', 'red');
    })
    .finally(() => {
        if (confirmButton) confirmButton.disabled = false;
        if (idField) idField.value = '';
    });
};


const showStatutModal = (index) => {
    const commande = listCommandes[index];
    document.getElementById('statutIndex').value = index;
    document.getElementById('statutId').value = commande.statut;
    $('#statutModal').modal('show');
};


const confirmStatut = () => {
    const index = document.getElementById('statutIndex').value;
    const statut = document.getElementById('statutId').value;
    Commande.statut(index,statut);

};

const saveToLocalStorage = () => {
    localStorage.setItem('listCommandes', JSON.stringify(listCommandes));
    localStorage.setItem('listService', JSON.stringify(listServices));
    // On ne persiste jamais le mot de passe, même dans le navigateur.
    localStorage.setItem('sessions', JSON.stringify({
        id: sessions.id || null,
        pseudo: sessions.pseudo || '',
        typeUser: sessions.typeUser || ''
    }));
};


const loadFromLocalStorage = () => {
    // Charger les commandes
    const savedCommandes = localStorage.getItem('listCommandes');
    if (savedCommandes) {
        listCommandes = JSON.parse(savedCommandes);
    }

    // Charger les services
    const savedServices = localStorage.getItem('listService');
    if (savedServices) {
        listServices = JSON.parse(savedServices);
    }

    // Charger les sessions (sans jamais restaurer de mot de passe)
    const savedSessions = localStorage.getItem('sessions');
    if (savedSessions) {
        try {
            const parsed = JSON.parse(savedSessions);
            sessions = {
                id: parsed.id || null,
                pseudo: parsed.pseudo || '',
                typeUser: parsed.typeUser || ''
            };
        } catch (e) {
            sessions = {};
        }
    }

    // La session serveur fait foi : elle est fournie par index.php.
    if (window.MP_SESSION && window.MP_SESSION.id) {
        sessions = {
            id: window.MP_SESSION.id,
            pseudo: window.MP_SESSION.pseudo,
            typeUser: window.MP_SESSION.typeUser
        };
    } else if (window.MP_SESSION === null) {
        sessions = {};
        localStorage.removeItem('sessions');
    }

};


const isValidSenegalPhoneNumber = (number) => {
    // Regex pour valid er les numéros de téléphone sénégalais avec les préfixes spécifiés
    const regex = /^(?:77|78|70|76|75|31|33|34|35|36|37)[0-9]{7}$/;
    return regex.test(number);
}


const editerUser = (userId, userName, userPassword, userPasswordConfirm) => {
    const id = Number(userId);
    userName = String(userName || '').trim();
    userPassword = String(userPassword || '');
    userPasswordConfirm = String(userPasswordConfirm || '');

    if (!id || !userName || !userPassword) {
        showNotification('Veuillez bien remplir vos champs...', 'red');
        return;
    }
    if (userPassword !== userPasswordConfirm) {
        showNotification('Les mots de passe ne correspondent pas.', 'red');
        return;
    }
    if (userName.length < 5 || userName.length > 25) {
        showNotification('le pseudo doit contenir au moins 5 caractères mais pas plus de 25 caractères.', 'red');
        return;
    }
    if (userPassword.length < 8 || userPassword.length > 72) {
        showNotification('Le mot de passe doit être compris entre 8 et 72 caractères.', 'red');
        return;
    }

    const userData = {
        id: id,
        pseudo: userName,
        password: userPassword,
        password_confirmation: userPasswordConfirm
    };

    fetch('editUser.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(userData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification(data.message, 'green');
            $('#editUserModal').modal('hide');
            // La session locale ne change que si l'administrateur édite son propre compte.
            if (id === Number(sessions.id)) {
                sessions.pseudo = (data.session && data.session.pseudo) || userName;
                window.MP_SESSION = {
                    id: sessions.id,
                    pseudo: sessions.pseudo,
                    typeUser: sessions.typeUser
                };
                $("#compteNomUser").text(sessions.pseudo);
                saveToLocalStorage();
            }
            loadUsers();
        } else {
            showNotification(data.message, 'red');
        }
    })
    .catch(error => {
        console.error('Erreur:', error);
        showNotification('Une erreur est survenue', 'red');
    });
};

const afficherChiffresVentes = (date) => {
    if (!sessions || sessions.typeUser !== 'admin') {
        $("#chiffresVentes").html('');
        return;
    }
    $.ajax({
        url: `chiffres.php`,
        method: 'GET',
        data: { date: date },
        success: function(responseData) {
           // let responseData = JSON.parse(response);
            if (responseData.success) {
                $("#chiffresVentes").html(`
                    <div class="box">
                        <h6>Stock </h6>
                        <p>
                          <b>
                            ${responseData.jour.totalCommandes}
                            <small>Cmde pour </small>
                            ${responseData.jour.qte} kg
                          </b><br>
                          <small>Journalier</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.semaine.totalCommandes}
                            <small>Cmde pour </small>
                            ${responseData.semaine.qte} kg
                          </b><br>
                          <small>Hebdo</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.mois.totalCommandes}
                            <small>Cmde pour </small>
                            ${responseData.mois.qte} kg
                          </b><br>
                          <small>Mensuel</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.annee.totalCommandes}
                            <small>Cmde pour </small>
                            ${responseData.annee.qte} kg
                          </b><br>
                          <small>Annuel</small>
                        </p>

                    </div>
                    <div class="box">
                       <h6>Livraison</h6>

                        <p>
                          <b>
                            ${responseData.jour.commandesLivrees}
                            <small>livré(s) pour </small>
                            ${responseData.jour.qteLivree} kg
                          </b><br>
                          <small>Journalier</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.semaine.commandesLivrees}
                            <small>livré(s) pour </small>
                            ${responseData.semaine.qteLivree} kg
                          </b><br>
                          <small>Hebdo</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.mois.commandesLivrees}
                            <small>livré(s) pour </small>
                            ${responseData.mois.qteLivree} kg
                          </b><br>
                          <small>Mensuelle</small>
                        </p>

                        <p>
                          <b>
                            ${responseData.annee.commandesLivrees}
                            <small>livré(s) pour </small>
                            ${responseData.annee.qteLivree} kg
                          </b><br>
                          <small>Annuel</small>
                        </p>

                    </div>
                    <div class="box">
                        <h6>Gain Fcfa</h6>

                        <p>
                          <b>
                            ${responseData.jour.gainTotal}
                            <small>généré(s) pour </small>
                            ${responseData.jour.gain}
                          </b><br>
                          <small>Journalier</small>
                        </p>

                        ${
                          sessions.typeUser === "admin"
                          ? `
                            <p>
                              <b>
                                ${responseData.semaine.gainTotal}
                                <small>généré(s) pour </small>
                                ${responseData.semaine.gain}
                              </b><br>
                              <small>Hebdo</small>
                            </p>

                            <p>
                              <b>
                                ${responseData.mois.gainTotal}
                                <small>généré(s) pour </small>
                                ${responseData.mois.gain}
                              </b><br>
                              <small>Mensuel</small>
                            </p>

                            <p>
                              <b>
                                ${responseData.annee.gainTotal}
                                <small>généré(s) pour </small>
                                ${responseData.annee.gain}
                              </b><br>
                              <small>Annuel</small>
                            </p>
                          `
                          : ""
                        }

                    </div>
                `);
            }
        },
        error: function(e) {
            $("#chiffresVentes").html(`<p>Erreur lors de la récupération des chiffres de vente. ${e.message}</p>`);
        }
    });
};


const afficherChiffresVentesMensuel = (date) => {
    if (sessions.typeUser=="admin") {
        
    $.ajax({
        url: `chiffres_mensuel.php`,
        method: 'GET',
        data: { date: date },
        success: function(responseData) {
           // let responseData = JSON.parse(response);
           if (responseData.success) {
    $("#chiffresVentesM").html(`
                <div class="box" style="margin:15px;">
                    <h6>Caisse Réelle Fcfa</h6>

                    <p><small>Jour</small> :
                        <b>${responseData.jour.caisse}</b>
                    </p>

                    ${
                        sessions.typeUser === "admin"
                        ? `
                            <p><small>Hebdo</small> :
                                <b>${responseData.semaine.caisse}</b>
                            </p>
                            <p><small>Mois</small> :
                                <b>${responseData.mois.caisse}</b>
                            </p>
                            <p><small>Année</small> :
                                <b>${responseData.annee.caisse}</b>
                            </p>
                          `
                        : ""
                    }
                </div>
            `);
        }

        },
        error: function(e) {
            $("#chiffresVentesM").html(`<p>Erreur lors de la récupération des chiffres de vente. ${e.message}</p>`);
        }
    });

} else {
    $("#chiffresVentesM").html(`<p></p>`);
}
};





const loginForm = () => {
    let username = $("#username").val().trim();
    // Le mot de passe est transmis tel quel : un espace initial/final fait partie du secret.
    let password = $("#password").val();

    if (!username || !password) {
        $("#loginMessage").text('Veuillez remplir tous les champs.');
        return;
    }
    if (username.length < 5 || username.length > 25) {
        $("#loginMessage").text('Le pseudo doit être compris entre 5 et 25 caractères.');
        return;
    }
    if (password.length < 8 || password.length > 72) {
        $("#loginMessage").text('Le mot de passe doit être compris entre 8 et 72 caractères.');
        return;
    }

    const sendLogin = () => {
        $.ajax({
            url: 'login.php',
            method: 'POST',
            data: { username: username, password: password },
            dataType: 'json',
            success: function(response) {
                loginRetry = false;
                if (response.success) {
                    // Le jeton peut avoir été renouvelé avec la session : on le synchronise partout.
                    if (response.csrf) {
                        window.MP_CSRF = response.csrf;
                        $.ajaxSetup({ headers: { 'X-CSRF-Token': response.csrf } });
                    }
                    $("#loginModal").modal('hide');
                    sessions = {
                        pseudo: response.session.pseudo,
                        id: response.session.id,
                        typeUser: response.session.typeUser
                    };
                    window.MP_SESSION = {
                        pseudo: response.session.pseudo,
                        id: response.session.id,
                        typeUser: response.session.typeUser
                    };
                    if (response.session.id) {
                        loadUser();
                        loadService();
                        if (response.session.typeUser == "admin") {
                            Service.updateTabService();
                        }
                        loadCommandes();
                        afficherChiffresVentes($('#datePicker').val());
                        afficherChiffresVentesMensuel($('#datePicker').val());
                        showNotification(`${response.message}`, 'green');
                        saveToLocalStorage();
                        window.dispatchEvent(new Event('mp:session'));
                    }
                } else {
                    $("#loginMessage").text(response.message || 'Connexion impossible.');
                    $("#loginModal").modal('show');
                }
            },
            error: function(e) {
                const serverMessage = e.responseJSON && e.responseJSON.message ? e.responseJSON.message : '';
                // 403 = jeton CSRF périmé (page restée ouverte trop longtemps) : on le renouvelle et on réessaie une fois.
                if (e.status === 403 && !loginRetry && /jeton/i.test(serverMessage)) {
                    loginRetry = true;
                    $.getJSON('csrf.php', function(data) {
                        if (data && data.csrf) {
                            window.MP_CSRF = data.csrf;
                            $.ajaxSetup({ headers: { 'X-CSRF-Token': data.csrf } });
                            sendLogin();
                        } else {
                            loginRetry = false;
                            $("#loginMessage").text('Impossible de renouveler le jeton de sécurité. Rechargez la page.');
                        }
                    }).fail(function() {
                        loginRetry = false;
                        $("#loginMessage").text('Impossible de renouveler le jeton de sécurité. Rechargez la page.');
                    });
                    return;
                }
                loginRetry = false;
                $("#loginMessage").text(serverMessage || `Erreur : ${e.statusText}.`);
            }
        });
    };

    sendLogin();
};

const deconn = () => {
    $.ajax({
        url: 'logout.php',
        type: 'POST',
        success: function(response) {
            if(response.success){
                // Vider le localStorage
                localStorage.clear();

                // Recharger la page après avoir vidé le localStorage
                window.location.reload();
            } else {
                console.error('Erreur lors de la déconnexion :', response.message);
            }
        },
        error: function(xhr, status, error) {
            // Gérer les erreurs ici
            console.error('Erreur lors de la déconnexion :', error);
        }
    });
};



const validateDates = ()=> {
    var dateCmde = $("#dateCmde").datepicker("getDate");
    var dateLivraison = $("#dateLivraisonId").datepicker("getDate");

    if (dateCmde && dateLivraison && dateCmde > dateLivraison) {
        showNotification("La date de commande doit être antérieure à la date de livraison.",'red');
        $("#dateLivraisonId").datepicker("setDate", today).blur(); // Réinitialiser la date de livraison
    }
}


const numberFormatShort = (n, precision = 1) => {
    let nFormat, suffix;
    if (n < 900) {
        // 0 - 900
        nFormat = n.toFixed(precision);
        suffix = '';
    } else if (n < 900000) {
        // 0.9k - 850k
        nFormat = (n / 1000).toFixed(precision);
        suffix = 'K';
    } else if (n < 900000000) {
        // 0.9m - 850m
        nFormat = (n / 1000000).toFixed(precision);
        suffix = 'M';
    } else if (n < 900000000000) {
        // 0.9b - 850b
        nFormat = (n / 1000000000).toFixed(precision);
        suffix = 'B';
    } else {
        // 0.9t+
        nFormat = (n / 1000000000000).toFixed(precision);
        suffix = 'T';
    }

    // Remove unnecessary zeroes after decimal. "1.0" -> "1"; "1.00" -> "1"
    // Intentionally does not affect partials, eg "1.50" -> "1.50"
    if (precision > 0) {
        const dotZero = '.' + '0'.repeat(precision);
        nFormat = nFormat.replace(dotZero, '');
    }

    return nFormat + suffix;
};


// Initialisation
$(document).ready(function () {
    // Rechargement manuel de l'application (utile après une mise à jour des fichiers).
    $('#mpReloadBtn').on('click', function () {
        if (this.disabled) {
            return;
        }
        this.disabled = true;
        this.classList.add('is-loading');
        var target = new URL(window.location.href);
        target.searchParams.set('_mp_reload', String(Date.now()));
        window.location.href = target.toString();
    });

    //initialisation
    showNotification(`Chargement...`,'green');
    loadFromLocalStorage();
    checkUserSession();
    saveToLocalStorage();
   // Initialisation des datatables
    var table = $('#commandesTable').DataTable(Object.assign({
        "order": [[8, "desc"]], // Tri par défaut sur la colonne 8 (Date de tri) en ordre décroissant
        "columnDefs": [
            {
                "targets": 7,  // Colonne visible (affichage de la date pour l'utilisateur)
                "render": function(data, type, row) {
                    return data;  // Affichage tel quel
                },
                "orderable": false // Désactiver le tri natif de la colonne 7
            },
            {
                "targets": 8,  // Colonne cachée utilisée pour le tri
                "visible": false,  // Cette colonne est cachée
                "searchable": false  // Elle n'est pas utilisable pour la recherche
            }
        ]   
    }, loaderTableFR));

    // Ajouter le curseur "pointer" et les icônes de tri sur la colonne 7
    $('#commandesTable th:nth-child(8)')
        .css('cursor', 'pointer')  // Ajouter le curseur "pointer"
        .addClass('sorting');  // Ajouter la classe "sorting" pour les icônes de tri

    // Ajouter l'événement de clic pour la colonne 7
    $('#commandesTable').on('click', 'th:nth-child(8)', function() {
        var currentOrder = table.order()[0];

        // Si la colonne 8 est déjà triée dans un ordre donné, on inverse cet ordre
        if (currentOrder[0] === 8) {
            table.order([8, currentOrder[1] === 'asc' ? 'desc' : 'asc']).draw();
        } else {
            // Sinon, on trie simplement par la colonne 8 en ordre ascendant
            table.order([8, 'asc']).draw();
        }
        
        // Mettre à jour la classe de tri sur la colonne 7
        $(this).removeClass('sorting_asc sorting_desc')
            .addClass(currentOrder[1] === 'asc' ? 'sorting_asc' : 'sorting_desc');
    });


    $('#serviceTable').DataTable(loaderTableFR);


// Définir les configurations spécifiques pour chaque datepicker
const datepickersConfig = {
    "#datePicker": {
        maxDate: today,
        defaultDate: today, // Date du jour par défaut
        onSelect: function(dateText) {
            afficherChiffresVentes(dateText);
            afficherChiffresVentesMensuel(dateText)
        }
    },
    "#dateCmde": {
        maxDate: today,
        defaultDate: today, // Date spécifique pour #dateCmde
        onSelect: function(dateText) {
            // Code spécifique pour #dateCmde
            validateDates();
        }
    },
    "#dateLivraisonId": {
        maxDate: today,
        defaultDate: null, // Date spécifique pour #dateLivraisonId
        onSelect: function(dateText) {
            validateDates();
        }
    }
};

// Initialiser les datepickers en utilisant la configuration définie et les options de localisation
$.each(datepickersConfig, function(selector, config) {
    const finalConfig = $.extend({}, options, config); // Combiner les options générales et spécifiques
    $(selector).datepicker(finalConfig).datepicker("setDate", finalConfig.defaultDate);
});



    $("#datePicker").change(function(){
        afficherChiffresVentes($(this).val());
        afficherChiffresVentesMensuel($(this).val());
    });

    // Afficher immédiatement les chiffres de vente pour la date du jour
    afficherChiffresVentes(today);
    afficherChiffresVentesMensuel(today);

    $("#toggleDateLivraison").click(function() {
        $("#divDateLivraison").toggle('slow', function() {
            // Mettre à jour le texte et l'icône après la fin de l'animation
            if ($("#divDateLivraison").is(":visible")) {
                $("#dateLivraisonId").val(today); // Remplit le champ avec la date d'aujourd'hui
                $("#toggleDateLivraison").html('<i class="fas fa-eye-slash"></i>'); // Change l'icône en oeil barré
                $('#divBtnDateLivraison').attr('aria-label', "Masquer la date de livraison"); // Met à jour l'attribut aria-label
            } else {
                $("#dateLivraisonId").val(""); // Vide le champ lorsque la date est masquée
                $("#toggleDateLivraison").html('<i class="fas fa-eye"></i>'); // Change l'icône en oeil
                $('#divBtnDateLivraison').attr('aria-label', "Afficher la date de livraison"); // Met à jour l'attribut aria-label
            }
        });
    });


$("#syncBtn").on("click", function () {

    showNotification("Synchronisation en cours...", "green");

    $.ajax({
        url: "sync_local_to_web.php",
        method: "POST",
        dataType: "json",

        success: function(data) {
            // Affiche juste le message
            showNotification(data.message, data.success ? "green" : "red");
            loadCommandes();
            // Pour debug complet (optionnel)
            console.log("Réponse serveur complète :", data);
        },

        error: function(xhr) {
            showNotification("Erreur réseau : " + xhr.responseText, "red");
            console.log("Réponse serveur complète :",xhr.responseText);
        }
    });

});


});
