<?php
/**
 * Validation groupée des commandes détectées par scan OCR.
 * Réservé aux utilisateurs connectés (comme ajouter.php), avec CSRF.
 */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_login();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data) || !isset($data['commandes']) || !is_array($data['commandes'])) {
    mp_fail('Liste de commandes invalide.');
}

$rows = $data['commandes'];
if (count($rows) < 1 || count($rows) > 100) {
    mp_fail('La liste doit contenir entre 1 et 100 commandes.');
}

function mp_batch_matricule(PDO $pdo, string $nom, string $dateCmde): string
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

function mp_batch_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/** Normalise un numéro sénégalais en 9 chiffres, ou renvoie null. */
function mp_batch_phone($value): ?string
{
    $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
    if (strlen($digits) === 12 && substr($digits, 0, 3) === '221') {
        $digits = substr($digits, 3);
    }
    if (strlen($digits) === 9 && substr($digits, 0, 1) === '7') {
        return $digits;
    }
    return null;
}

$prepared = [];

foreach ($rows as $index => $row) {
    $num = $index + 1;
    if (!is_array($row)) {
        mp_fail('Ligne ' . $num . ' : données invalides.');
    }

    $nom = mp_text($row['nom'] ?? '');
    $telephone = mp_batch_phone($row['telephone'] ?? '');
    $quantiteRaw = $row['quantite'] ?? null;
    $idServiceRaw = $row['idService'] ?? null;
    $dateCmde = mp_valid_date($row['dateCmde'] ?? '');
    $dateLivraisonRaw = $row['dateLivraison'] ?? null;
    $avanceRaw = $row['avance'] ?? 0;
    $remiseRaw = $row['remise'] ?? 0;
    $etat = mp_text($row['etat'] ?? 'En cours');

    if (!preg_match('/^.{2,60}$/us', $nom)) {
        mp_fail('Ligne ' . $num . ' : le nom doit contenir entre 2 et 60 caractères.');
    }
    if ($telephone === null) {
        mp_fail('Ligne ' . $num . ' : numéro de téléphone invalide.');
    }
    if (!is_numeric($quantiteRaw)) {
        mp_fail('Ligne ' . $num . ' : quantité invalide.');
    }
    $quantite = (float)$quantiteRaw;
    if ($quantite < 1 || $quantite > 100) {
        mp_fail('Ligne ' . $num . ' : la quantité doit être comprise entre 1 et 100.');
    }
    if (!ctype_digit((string)$idServiceRaw) || (int)$idServiceRaw < 1) {
        mp_fail('Ligne ' . $num . ' : service invalide.');
    }
    $idService = (int)$idServiceRaw;
    if ($dateCmde === null) {
        mp_fail('Ligne ' . $num . ' : date de commande invalide.');
    }

    $dateLivraison = null;
    if ($dateLivraisonRaw !== null && trim((string)$dateLivraisonRaw) !== '') {
        $dateLivraison = mp_valid_date($dateLivraisonRaw);
        if ($dateLivraison === null) {
            mp_fail('Ligne ' . $num . ' : date de livraison invalide.');
        }
    }

    if (!is_numeric($avanceRaw) || !is_numeric($remiseRaw)) {
        mp_fail('Ligne ' . $num . ' : avance ou remise invalide.');
    }
    $avance = (float)$avanceRaw;
    $remise = (float)$remiseRaw;
    if ($avance < 0 || $remise < 0) {
        mp_fail('Ligne ' . $num . ' : avance et remise doivent être positives.');
    }
    if (!in_array($etat, ['En cours', 'Terminé'], true)) {
        mp_fail('Ligne ' . $num . ' : statut invalide.');
    }

    $serviceQuery = $pdo->prepare('SELECT prix_service FROM service WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $serviceQuery->execute([$idService]);
    $prixUnitaire = $serviceQuery->fetchColumn();
    if ($prixUnitaire === false) {
        mp_fail('Ligne ' . $num . ' : ce service n’est pas défini.');
    }

    $total = (float)$prixUnitaire * $quantite;
    if ($avance > $total || $remise > $total) {
        mp_fail('Ligne ' . $num . ' : avance ou remise supérieure au montant de la commande.');
    }

    $prepared[] = [
        'nom' => $nom,
        'telephone' => $telephone,
        'quantite' => $quantite,
        'idService' => $idService,
        'prix' => $total,
        'dateCmde' => $dateCmde,
        'dateLivraison' => $dateLivraison,
        'avance' => $avance,
        'remise' => $remise,
        'etat' => $etat,
    ];
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO commande (
            id, nom_client, tel_client, quantite, id_service, prix,
            matricule, avance, remise, date_cmde, date_livraison, etat, updated_at, sync_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, 'pending_local')
    ");

    $ids = [];
    $matricules = [];
    foreach ($prepared as $row) {
        $id = mp_batch_uuid();
        $matricule = mp_batch_matricule($pdo, $row['nom'], $row['dateCmde']);
        $stmt->execute([
            $id,
            $row['nom'],
            $row['telephone'],
            $row['quantite'],
            $row['idService'],
            $row['prix'],
            $matricule,
            $row['avance'],
            $row['remise'],
            $row['dateCmde'],
            $row['dateLivraison'],
            $row['etat'],
        ]);
        $ids[] = $id;
        $matricules[] = $matricule;
    }

    mp_audit($pdo, 'create_batch', 'commande', null, [
        'count' => count($ids),
        'matricules' => $matricules,
        'source' => 'scan_ocr',
    ]);

    $pdo->commit();
    $count = count($ids);
    mp_json([
        'success' => true,
        'message' => $count . ' commande' . ($count > 1 ? 's' : '') . ' ajoutée' . ($count > 1 ? 's' : '') . ' et marquée' . ($count > 1 ? 's' : '') . ' pour synchronisation.',
        'count' => $count,
        'ids' => $ids,
        'matricules' => $matricules,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    mp_fail(mp_safe_exception($e, 'l’ajout groupé de commandes'), 500, $e->getMessage());
}
