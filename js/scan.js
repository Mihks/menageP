/**
 * Module de scan OCR des commandes (Tesseract.js local + webcam).
 * Aucune photo n'est envoyée sur Internet : tous les fichiers sont servis depuis js/tesseract/.
 */

const MP_SCAN_BASE = 'js/tesseract/';
const mpScanState = {
    worker: null,
    stream: null,
    rows: [],
    previewUrl: null,
    busy: false,
};

/* ---------- Utilitaires ---------- */

function mpScanEscape(value) {
    return escapeHtml(String(value === null || value === undefined ? '' : value));
}

function mpScanDigits(value) {
    return String(value || '').replace(/\D+/g, '');
}

function mpScanPhone(value) {
    let digits = mpScanDigits(value);
    if (digits.length === 12 && digits.substring(0, 3) === '221') {
        digits = digits.substring(3);
    }
    if (digits.length === 9 && digits.substring(0, 1) === '7') {
        return digits;
    }
    return '';
}

function mpScanStatus(message, kind) {
    const el = document.getElementById('mpScanStatus');
    if (!el) return;
    el.textContent = message;
    el.className = 'mp-scan-status' + (kind ? ' is-' + kind : '');
}

function mpScanProgress(event) {
    const bar = document.getElementById('mpScanProgress');
    if (!bar) return;
    const value = Math.round((Number(event && event.progress) || 0) * 100);
    bar.style.width = Math.max(0, Math.min(100, value)) + '%';
    const labels = {
        'loading tesseract core': 'Chargement du moteur OCR…',
        'initializing tesseract': 'Initialisation du moteur…',
        'loading language traineddata': 'Chargement de la langue française…',
        'initializing api': 'Préparation de la lecture…',
        'recognizing text': 'Lecture de la photo…',
    };
    if (event && labels[event.status]) {
        mpScanStatus(labels[event.status] + ' ' + value + '%', 'info');
    }
}

/** Charge la liste des services, même si script.js n'a pas encore terminé. */
async function mpScanServices() {
    if (Array.isArray(listServices) && listServices.length) {
        return listServices.slice();
    }
    const response = await fetch('get_services.php');
    const data = await response.json();
    if (!data.success || !Array.isArray(data.result)) {
        throw new Error(data.message || 'Services indisponibles.');
    }
    listServices = data.result.map(function (s) {
        return { id: s.id, nom: s.nom_service, prix: s.prix_service };
    });
    return listServices;
}

function mpScanServiceOptions(selected) {
    const options = ['<option value="">— Choisir —</option>'];
    (Array.isArray(listServices) ? listServices : []).forEach(function (service) {
        const id = mpScanEscape(service.id);
        const nom = mpScanEscape(service.nom);
        options.push('<option value="' + id + '"' + (String(selected) === String(service.id) ? ' selected' : '') + '>' + nom + '</option>');
    });
    return options.join('');
}

/** Matricule provisoire, calculé avec la même règle que ajouter.php. */
function mpScanMatricule(nom, dateCmde, offset) {
    const date = /^\d{4}-\d{2}-\d{2}$/.test(dateCmde || '') ? dateCmde : today;
    const prefixe = String(nom || '').trim().toUpperCase().substring(0, 3);
    const mois = date.substring(5, 7);
    const annee = date.substring(2, 4);

    // Le compteur serveur est global par mois ET année (strftime('%Y%m', date_cmde)).
    const moisAnnee = date.substring(0, 7);
    let maximum = 0;
    (Array.isArray(listCommandes) ? listCommandes : []).forEach(function (commande) {
        const matricule = String(commande.matricule || '');
        const parties = matricule.split('/')[0].split('-');
        if (parties.length < 3) return;

        let dateCommande = String(commande.dateCmde || commande.date_cmde || '').substring(0, 7);
        if (!dateCommande && matricule.indexOf('/') !== -1) {
            const anneeMat = matricule.split('/')[1].substring(0, 2);
            dateCommande = '20' + anneeMat + '-' + parties[1];
        }
        if (dateCommande !== moisAnnee) return;

        const valeur = parseInt(parties[parties.length - 1], 10);
        if (!isNaN(valeur) && valeur > maximum) maximum = valeur;
    });

    return prefixe + '-' + mois + '-' + String(maximum + offset + 1).padStart(3, '0') + '/' + annee;
}

/* ---------- Lecture du texte OCR ---------- */

/**
 * Découpe une ligne en { nom, telephone, quantite }.
 * Le téléphone est recherché avant la quantité pour éviter de confondre les chiffres.
 */
function mpScanParseLigne(ligne, nomPrecedent) {
    const texte = String(ligne || '').replace(/\u00a0/g, ' ').trim();
    if (!texte) return null;

    // Numéro sénégalais : 77..., 78..., éventuellement préfixé par +221 / 00221.
    const phoneRe = /(?<!\d)(?:\+?221|00 ?221)?[ .-]?(7\d(?:[ .-]?\d){7})(?!\d)/g;
    const found = phoneRe.exec(texte);
    if (!found) {
        // Ligne sans téléphone : on la mémorise comme nom possible pour la ligne suivante.
        if (!/\d/.test(texte) && /[A-Za-zÀ-ÿ]{2,}/.test(texte)) {
            return { nomSeul: texte.replace(/^(mr|mme|m|client|nom)\.?\s+/i, '').trim() };
        }
        return null;
    }

    const telephone = mpScanPhone(found[1]);
    if (!telephone) return null;

    const avant = texte.substring(0, found.index);
    const apres = texte.substring(found.index + found[0].length);
    const numsApres = apres.match(/\d+(?:[.,]\d+)?/g) || [];
    const numsAvant = avant.match(/\d+(?:[.,]\d+)?/g) || [];

    let quantite = '';
    let zoneQuantite = '';
    if (numsApres.length) {
        quantite = numsApres[numsApres.length - 1];
        zoneQuantite = 'apres';
    } else if (numsAvant.length) {
        quantite = numsAvant[numsAvant.length - 1];
        zoneQuantite = 'avant';
    }
    if (quantite) {
        quantite = quantite.replace(',', '.');
        if (parseFloat(quantite) > 100) quantite = '';
    }

    let nomSource = avant;
    if (zoneQuantite === 'avant') {
        nomSource = avant.replace(new RegExp(quantite.replace('.', '\\.') + '\\s*$'), '');
    }
    nomSource = nomSource
        .replace(/\d+/g, ' ')
        .replace(/[,;:|]/g, ' ')
        .replace(/[-–]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    nomSource = nomSource.replace(/^(mr|mme|m|client|nom)\.?\s+/i, '');
    if (!nomSource && nomPrecedent) nomSource = nomPrecedent;

    const nom = nomSource
        .split(' ')
        .filter(Boolean)
        .map(function (mot) { return mot.charAt(0).toUpperCase() + mot.substring(1).toLowerCase(); })
        .join(' ')
        .substring(0, 60);

    if (!nom) return null;
    return { nom: nom, telephone: telephone, quantite: quantite };
}

function mpScanParseTexte(texte) {
    const lignes = String(texte || '')
        .replace(/\r/g, '')
        .split('\n')
        .map(function (l) { return l.replace(/\t/g, ' ').trim(); })
        .filter(Boolean);

    const resultats = [];
    let nomPrecedent = '';
    lignes.forEach(function (ligne) {
        const parse = mpScanParseLigne(ligne, nomPrecedent);
        if (parse && parse.nomSeul) {
            nomPrecedent = parse.nomSeul;
        } else if (parse && parse.nom && parse.telephone) {
            resultats.push({
                nom: parse.nom,
                telephone: parse.telephone,
                quantite: parse.quantite,
                checked: true,
            });
            nomPrecedent = parse.nom;
        }
    });
    return resultats.slice(0, 100);
}

/* ---------- Interface ---------- */

function ouvrirScanModal() {
    $('#scanModal').modal('show');
}

async function mpScanPreparer() {
    try {
        await mpScanServices();
    } catch (error) {
        mpScanStatus('Services indisponibles : ' + (error && error.message ? error.message : error), 'error');
    }

    const dateField = document.getElementById('scanDateCmde');
    if (dateField && !dateField.value) dateField.value = today;
    const livraisonField = document.getElementById('scanDateLivraison');
    if (livraisonField && !livraisonField.value) livraisonField.value = '';

    const selects = ['scanService', 'scanEtat', 'scanLigneService', 'scanLigneEtat'];
    selects.forEach(function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        const selected = el.value;
        if (id === 'scanService' || id === 'scanLigneService') {
            el.innerHTML = mpScanServiceOptions(selected);
        } else {
            el.value = selected || 'En cours';
        }
    });

    mpScanState.rows = [];
    mpScanRenderRows();
    mpScanStatus('Choisissez une photo ou utilisez la webcam.', '');
    const bar = document.getElementById('mpScanProgress');
    if (bar) bar.style.width = '0%';
}

function mpScanRenderRows() {
    const tbody = document.getElementById('mpScanRows');
    const counter = document.getElementById('mpScanCount');
    if (!tbody) return;

    if (!mpScanState.rows.length) {
        tbody.innerHTML = '<tr class="mp-scan-empty"><td colspan="12" class="text-center py-4 text-muted">' +
            '<i class="fas fa-image mr-2"></i>Aucune commande détectée pour le moment.</td></tr>';
    } else {
        const dateGlobal = (document.getElementById('scanDateCmde') || {}).value || today;
        tbody.innerHTML = mpScanState.rows.map(function (row, index) {
            const dateCmde = /^\d{4}-\d{2}-\d{2}$/.test(row.dateCmde || '') ? row.dateCmde : dateGlobal;
            const matricule = mpScanMatricule(row.nom, dateCmde, index);
            return '<tr data-index="' + index + '">' +
                '<td class="text-center"><input type="checkbox" class="mp-scan-check" ' + (row.checked ? 'checked' : '') +
                    ' onchange="mpScanSetChecked(' + index + ', this.checked)" aria-label="Sélectionner la ligne ' + (index + 1) + '"></td>' +
                '<td><input type="text" class="form-control form-control-sm mp-scan-mat" value="' + mpScanEscape(matricule) + '" readonly></td>' +
                '<td><input type="text" class="form-control form-control-sm mp-scan-nom" value="' + mpScanEscape(row.nom) +
                    '" oninput="mpScanSetField(' + index + ', \'nom\', this.value)" placeholder="Nom du client"></td>' +
                '<td><input type="text" class="form-control form-control-sm mp-scan-tel" value="' + mpScanEscape(row.telephone) +
                    '" oninput="mpScanSetField(' + index + ', \'telephone\', this.value)" placeholder="77…"></td>' +
                '<td><input type="text" class="form-control form-control-sm mp-scan-qte" value="' + mpScanEscape(row.quantite) +
                    '" oninput="mpScanSetField(' + index + ', \'quantite\', this.value)" placeholder="Qte"></td>' +
                '<td><input type="date" class="form-control form-control-sm" value="' + mpScanEscape(dateCmde) +
                    '" onchange="mpScanSetField(' + index + ', \'dateCmde\', this.value)"></td>' +
                '<td><select class="form-control form-control-sm" onchange="mpScanSetField(' + index + ', \'idService\', this.value)">' +
                    mpScanServiceOptions(row.idService) + '</select></td>' +
                '<td><input type="number" min="0" step="any" class="form-control form-control-sm" value="' + mpScanEscape(row.avance) +
                    '" oninput="mpScanSetField(' + index + ', \'avance\', this.value)" placeholder="0"></td>' +
                '<td><input type="number" min="0" step="any" class="form-control form-control-sm" value="' + mpScanEscape(row.remise) +
                    '" oninput="mpScanSetField(' + index + ', \'remise\', this.value)" placeholder="0"></td>' +
                '<td><input type="date" class="form-control form-control-sm" value="' + mpScanEscape(row.dateLivraison || '') +
                    '" onchange="mpScanSetField(' + index + ', \'dateLivraison\', this.value)"></td>' +
                '<td><select class="form-control form-control-sm" onchange="mpScanSetField(' + index + ', \'etat\', this.value)">' +
                    '<option value="En cours"' + (row.etat === 'En cours' ? ' selected' : '') + '>En cours</option>' +
                    '<option value="Terminé"' + (row.etat === 'Terminé' ? ' selected' : '') + '>Terminé</option>' +
                    '</select></td>' +
                '<td class="text-center"><button type="button" class="btn btn-outline-danger btn-sm" ' +
                    'onclick="mpScanSupprimerLigne(' + index + ')" aria-label="Supprimer la ligne ' + (index + 1) + '">' +
                    '<i class="fas fa-trash"></i></button></td>' +
                '</tr>';
        }).join('');
    }

    if (counter) counter.textContent = mpScanState.rows.length + ' ligne' + (mpScanState.rows.length > 1 ? 's' : '');
    const valider = document.getElementById('mpScanValider');
    if (valider) {
        const cochées = mpScanState.rows.filter(function (r) { return r.checked; }).length;
        valider.disabled = mpScanState.busy || cochées === 0;
        valider.innerHTML = '<i class="fas fa-check-double mr-1"></i> Valider ' + cochées + ' commande' + (cochées > 1 ? 's' : '');
    }
    const selectAll = document.getElementById('mpScanSelectAll');
    if (selectAll) {
        selectAll.checked = mpScanState.rows.length > 0 && mpScanState.rows.every(function (r) { return r.checked; });
    }
}

function mpScanSetField(index, field, value) {
    if (!mpScanState.rows[index]) return;
    mpScanState.rows[index][field] = value;
    if (field === 'nom' || field === 'dateCmde') {
        // Recalcule uniquement les matricules sans redessiner les champs en cours de saisie.
        const lignes = document.querySelectorAll('#mpScanRows tr[data-index]');
        lignes.forEach(function (tr) {
            const i = parseInt(tr.getAttribute('data-index'), 10);
            const row = mpScanState.rows[i];
            if (!row) return;
            const dateGlobal = (document.getElementById('scanDateCmde') || {}).value || today;
            const date = /^\d{4}-\d{2}-\d{2}$/.test(row.dateCmde || '') ? row.dateCmde : dateGlobal;
            const cell = tr.querySelector('.mp-scan-mat');
            if (cell) cell.value = mpScanMatricule(row.nom, date, i);
        });
    }
}

function mpScanSetChecked(index, checked) {
    if (mpScanState.rows[index]) mpScanState.rows[index].checked = checked;
    mpScanRenderRows();
}

function mpScanSelectAll(checked) {
    mpScanState.rows.forEach(function (row) { row.checked = checked; });
    mpScanRenderRows();
}

function mpScanSupprimerLigne(index) {
    mpScanState.rows.splice(index, 1);
    mpScanRenderRows();
}

function mpScanAjouterLigne() {
    mpScanState.rows.push({
        nom: '',
        telephone: '',
        quantite: '',
        dateCmde: (document.getElementById('scanDateCmde') || {}).value || today,
        idService: (document.getElementById('scanService') || {}).value || '',
        avance: (document.getElementById('scanAvance') || {}).value || '0',
        remise: (document.getElementById('scanRemise') || {}).value || '0',
        dateLivraison: (document.getElementById('scanDateLivraison') || {}).value || '',
        etat: (document.getElementById('scanEtat') || {}).value || 'En cours',
        checked: true,
    });
    mpScanRenderRows();
}

function mpAppliquerAToutes() {
    const dateCmde = (document.getElementById('scanDateCmde') || {}).value || '';
    const dateLivraison = (document.getElementById('scanDateLivraison') || {}).value || '';
    const service = (document.getElementById('scanService') || {}).value || '';
    const avance = (document.getElementById('scanAvance') || {}).value || '0';
    const remise = (document.getElementById('scanRemise') || {}).value || '0';
    const etat = (document.getElementById('scanEtat') || {}).value || 'En cours';

    if (!mpScanState.rows.length) {
        mpScanStatus('Ajoutez d’abord des lignes à partir d’une photo.', 'error');
        return;
    }
    const ciblées = mpScanState.rows.filter(function (r) { return r.checked; });
    const cibles = ciblées.length ? ciblées : mpScanState.rows;
    cibles.forEach(function (row) {
        if (dateCmde) row.dateCmde = dateCmde;
        if (dateLivraison) row.dateLivraison = dateLivraison;
        if (service) row.idService = service;
        row.avance = avance;
        row.remise = remise;
        row.etat = etat;
    });
    mpScanRenderRows();
    mpScanStatus('Champs appliqués à ' + cibles.length + ' ligne' + (cibles.length > 1 ? 's' : '') + '. Vérifiez les données avant validation.', 'success');
}

/* ---------- OCR et webcam ---------- */

async function mpScanGetWorker() {
    if (mpScanState.worker) return mpScanState.worker;
    if (typeof Tesseract === 'undefined' || !Tesseract.createWorker) {
        throw new Error('Moteur OCR indisponible (js/tesseract/tesseract.min.js).');
    }
    mpScanStatus('Chargement du moteur OCR…', 'info');
    mpScanState.worker = await Tesseract.createWorker('fra', 1, {
        workerPath: MP_SCAN_BASE + 'worker.min.js',
        corePath: MP_SCAN_BASE + 'core',
        langPath: MP_SCAN_BASE + 'lang',
        gzip: true,
        logger: mpScanProgress,
    });
    return mpScanState.worker;
}

async function mpScanTraiterImage(file) {
    if (!file || mpScanState.busy) return;
    mpScanState.busy = true;
    mpScanSetBoutons(true);

    if (mpScanState.previewUrl) URL.revokeObjectURL(mpScanState.previewUrl);
    mpScanState.previewUrl = URL.createObjectURL(file);
    const preview = document.getElementById('mpScanPreview');
    if (preview) {
        preview.src = mpScanState.previewUrl;
        preview.style.display = 'block';
    }

    try {
        const worker = await mpScanGetWorker();
        mpScanStatus('Lecture de la photo… 0%', 'info');
        const result = await worker.recognize(file);
        const texte = result && result.data && result.data.text ? result.data.text : '';
        const trouvees = mpScanParseTexte(texte);

        const globalDate = (document.getElementById('scanDateCmde') || {}).value || today;
        const globalService = (document.getElementById('scanService') || {}).value || '';
        const globalAvance = (document.getElementById('scanAvance') || {}).value || '0';
        const globalRemise = (document.getElementById('scanRemise') || {}).value || '0';
        const globalEtat = (document.getElementById('scanEtat') || {}).value || 'En cours';
        const globalLivraison = (document.getElementById('scanDateLivraison') || {}).value || '';

        trouvees.forEach(function (row) {
            row.dateCmde = globalDate;
            row.dateLivraison = globalLivraison;
            row.idService = globalService;
            row.avance = globalAvance;
            row.remise = globalRemise;
            row.etat = globalEtat;
        });
        mpScanState.rows = trouvees;
        mpScanRenderRows();

        const brut = document.getElementById('mpScanTexteBrut');
        if (brut) brut.value = texte;

        if (trouvees.length) {
            mpScanStatus(trouvees.length + ' client' + (trouvees.length > 1 ? 's' : '') + ' détecté' + (trouvees.length > 1 ? 's' : '') +
                '. Corrigez les lignes, complétez les services puis validez.', 'success');
        } else {
            mpScanStatus('Aucune commande lisible. Vérifiez la photo ou ajoutez une ligne manuellement.', 'error');
            document.getElementById('mpScanBrutToggle').style.display = 'block';
        }
    } catch (error) {
        mpScanStatus('Erreur OCR : ' + (error && error.message ? error.message : error), 'error');
        showNotification('Impossible de lire la photo.', 'red');
    } finally {
        mpScanState.busy = false;
        mpScanSetBoutons(false);
        const bar = document.getElementById('mpScanProgress');
        if (bar) bar.style.width = '100%';
    }
}

function mpScanSetBoutons(busy) {
    const fileBtn = document.getElementById('mpScanFileBtn');
    const camBtn = document.getElementById('mpScanCamBtn');
    const captureBtn = document.getElementById('mpScanCaptureBtn');
    const valider = document.getElementById('mpScanValider');
    if (fileBtn) fileBtn.disabled = busy;
    if (camBtn) camBtn.disabled = busy;
    if (captureBtn) captureBtn.disabled = busy;
    if (valider) valider.disabled = busy;
}

async function mpScanDemarrerWebcam() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        mpScanStatus('La webcam n’est pas disponible dans ce navigateur.', 'error');
        return;
    }
    if (!window.isSecureContext) {
        mpScanStatus('La webcam nécessite HTTPS ou localhost.', 'error');
        return;
    }
    try {
        mpScanArreterWebcam();
        mpScanState.stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
            audio: false,
        });
        const video = document.getElementById('mpScanVideo');
        video.srcObject = mpScanState.stream;
        video.style.display = 'block';
        await video.play();
        document.getElementById('mpScanCaptureBtn').style.display = 'inline-block';
        document.getElementById('mpScanStopBtn').style.display = 'inline-block';
        document.getElementById('mpScanCamBtn').style.display = 'none';
        mpScanStatus('Webcam active. Cadrez la liste puis cliquez sur « Prendre la photo ».', 'success');
    } catch (error) {
        const name = error && error.name ? error.name : '';
        const aide = ' Avec PHPDesktop Chrome, activez le flux média : redémarrez avec --enable-media-stream ou ajoutez "enable-media-stream": "" dans la section "chrome" de settings.json. Sinon, ouvrez en http://localhost ou http://127.0.0.1 et autorisez la caméra.';
        let message;
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
            message = 'Caméra refusée par le navigateur.';
        } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            message = 'Aucune caméra détectée sur cet ordinateur.';
        } else if (name === 'NotReadableError' || name === 'TrackStartError') {
            message = 'La caméra est déjà utilisée par une autre application (Teams, Zoom, etc.).';
        } else {
            message = 'Accès webcam impossible : ' + (error && error.message ? error.message : error);
        }
        mpScanStatus(message + aide, 'error');
    }
}

function mpScanArreterWebcam() {
    if (mpScanState.stream) {
        mpScanState.stream.getTracks().forEach(function (track) { track.stop(); });
        mpScanState.stream = null;
    }
    const video = document.getElementById('mpScanVideo');
    if (video) {
        video.srcObject = null;
        video.style.display = 'none';
    }
    const capture = document.getElementById('mpScanCaptureBtn');
    const stop = document.getElementById('mpScanStopBtn');
    const cam = document.getElementById('mpScanCamBtn');
    if (capture) capture.style.display = 'none';
    if (stop) stop.style.display = 'none';
    if (cam) cam.style.display = 'inline-block';
}

function mpScanCapturerWebcam() {
    const video = document.getElementById('mpScanVideo');
    const canvas = document.getElementById('mpScanCanvas');
    if (!video || !video.videoWidth || !canvas) {
        mpScanStatus('La webcam n’a pas encore d’image.', 'error');
        return;
    }
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    canvas.toBlob(function (blob) {
        mpScanArreterWebcam();
        if (!blob) {
            mpScanStatus('Capture impossible.', 'error');
            return;
        }
        const file = new File([blob], 'scan-webcam.png', { type: 'image/png' });
        mpScanTraiterImage(file);
    }, 'image/png');
}

/* ---------- Validation groupée ---------- */

async function mpValiderScan() {
    if (mpScanState.busy) return;
    const cochées = mpScanState.rows.filter(function (r) { return r.checked; });
    if (!cochées.length) {
        mpScanStatus('Cochez au moins une ligne à valider.', 'error');
        return;
    }

    for (let i = 0; i < cochées.length; i++) {
        const row = cochées[i];
        if (!row.nom || row.nom.trim().length < 2) {
            mpScanStatus('Ligne ' + (i + 1) + ' : le nom est obligatoire.', 'error');
            return;
        }
        if (!mpScanPhone(row.telephone)) {
            mpScanStatus('Ligne ' + (i + 1) + ' : téléphone invalide (ex. 771868400).', 'error');
            return;
        }
        const qte = parseFloat(String(row.quantite).replace(',', '.'));
        if (!(qte >= 1 && qte <= 100)) {
            mpScanStatus('Ligne ' + (i + 1) + ' : quantité comprise entre 1 et 100 attendue.', 'error');
            return;
        }
        if (!row.idService) {
            mpScanStatus('Ligne ' + (i + 1) + ' : choisissez un service.', 'error');
            return;
        }
        if (!/^\d{4}-\d{2}-\d{2}$/.test(row.dateCmde || '')) {
            mpScanStatus('Ligne ' + (i + 1) + ' : date de commande invalide.', 'error');
            return;
        }
    }

    mpScanState.busy = true;
    mpScanSetBoutons(true);
    mpScanStatus('Enregistrement des ' + cochées.length + ' commandes…', 'info');

    try {
        const response = await fetch('addCommandesBatch.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                commandes: cochées.map(function (row) {
                    return {
                        nom: row.nom,
                        telephone: mpScanPhone(row.telephone),
                        quantite: parseFloat(String(row.quantite).replace(',', '.')),
                        idService: row.idService,
                        dateCmde: row.dateCmde,
                        dateLivraison: row.dateLivraison || null,
                        avance: row.avance === '' ? 0 : parseFloat(row.avance) || 0,
                        remise: row.remise === '' ? 0 : parseFloat(row.remise) || 0,
                        etat: row.etat || 'En cours',
                    };
                }),
            }),
        });
        const data = await response.json();
        if (!data.success) {
            mpScanStatus(data.message || 'Enregistrement impossible.', 'error');
            showNotification(data.message || 'Enregistrement impossible.', 'red');
            return;
        }

        $('#scanModal').modal('hide');
        loadCommandes();
        afficherChiffresVentes($('#datePicker').val());
        afficherChiffresVentesMensuel($('#datePicker').val());
        saveToLocalStorage();
        showNotification(data.message, 'green');
    } catch (error) {
        mpScanStatus('Erreur réseau : ' + (error && error.message ? error.message : error), 'error');
        showNotification('Erreur lors de l’enregistrement.', 'red');
    } finally {
        mpScanState.busy = false;
        mpScanSetBoutons(false);
    }
}

/* ---------- Initialisation ---------- */

$(document).ready(function () {
    $('#scanModal').on('shown.bs.modal', function () {
        mpScanPreparer();
    });
    $('#scanModal').on('hidden.bs.modal', function () {
        mpScanArreterWebcam();
    });
    $('#scanFileInput').on('change', function () {
        if (this.files && this.files[0]) mpScanTraiterImage(this.files[0]);
        this.value = '';
    });
    $('#mpScanBrutToggleBtn').on('click', function () {
        const zone = document.getElementById('mpScanBrutToggle');
        if (zone) zone.style.display = zone.style.display === 'none' ? 'block' : 'none';
    });
});
