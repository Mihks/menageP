<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_login();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

$required = ['nom', 'telephone', 'quantite', 'idService', 'dateCmde'];
foreach ($required as $field) {
    if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
        mp_fail('Données manquantes : ' . $field . '.');
    }
}

$dateCmde = mp_valid_date($data['dateCmde']);
if ($dateCmde === null) {
    mp_fail('Date de commande invalide (format attendu : aaaa-mm-jj).');
}

$dateLivraisonRaw = $data['dateLivraison'] ?? null;
$dateLivraison = null;
if ($dateLivraisonRaw !== null && trim((string)$dateLivraisonRaw) !== '') {
    $dateLivraison = mp_valid_date($dateLivraisonRaw);
    if ($dateLivraison === null) {
        mp_fail('Date de livraison invalide.');
    }
}

$nom = mp_text($data['nom']);
$telephone = mp_text($data['telephone']);
$quantite = (int)$data['quantite'];
$avance = max(0, (float)($data['avance'] ?? 0));
$remise = max(0, (float)($data['remise'] ?? 0));
$idService = (string)$data['idService'];
$statut = $dateLivraison === null ? 'En cours' : 'Terminé';

if ($nom === '' || $telephone === '' || $quantite < 1) {
    mp_fail('Vérifiez le nom, le téléphone et la quantité.');
}

function get_matricule(PDO $pdo, string $nom, string $dateCmde): string
{
    $prefix = strtoupper(substr($nom, 0, 3));
    $mois = substr($dateCmde, 5, 2);
    $annee = substr($dateCmde, 2, 2);

    $query = $pdo->prepare("
        SELECT IFNULL(MAX(CAST(SUBSTR(matricule, 8, 3) AS INTEGER)), 0) + 1 AS prochain_increm
        FROM commande
        WHERE strftime('%Y%m', date_cmde) = strftime('%Y%m', ?)");
    $query->execute([$dateCmde]);
    $result = $query->fetch(PDO::FETCH_ASSOC);
    $increm = str_pad((string)($result['prochain_increm'] ?? 1), 3, '0', STR_PAD_LEFT);

    return $prefix . '-' . $mois . '-' . $increm . '/' . $annee;
}

function uuidv4(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

try {
    $query = $pdo->prepare('SELECT prix_service FROM service WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $query->execute([$idService]);
    $prix = $query->fetchColumn();

    if ($prix === false) {
        mp_fail('Ce service n’est pas défini.');
    }

    $commandeId = uuidv4();
    $matricule = get_matricule($pdo, $nom, $dateCmde);
    $stmt = $pdo->prepare("
        INSERT INTO commande (
            id, nom_client, tel_client, quantite, id_service, prix,
            matricule, avance, remise, date_cmde, date_livraison, etat, updated_at, sync_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, 'pending_local')
    ");
    $stmt->execute([
        $commandeId, $nom, $telephone, $quantite, $idService,
        $prix * $quantite, $matricule,
        $avance, $remise, $dateCmde, $dateLivraison, $statut,
    ]);

    mp_audit($pdo, 'create', 'commande', $commandeId, [
        'matricule' => $matricule,
        'nom' => $nom,
        'telephone' => $telephone,
        'quantite' => $quantite,
        'date_cmde' => $dateCmde,
    ]);

    mp_json(['success' => true, 'message' => 'Commande ajoutée et marquée pour synchronisation.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'l’ajout d’une commande'), 500, $e->getMessage());
}
