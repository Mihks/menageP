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

foreach (['id', 'nom', 'telephone', 'quantite', 'idService'] as $field) {
    if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
        mp_fail('Données manquantes : ' . $field . '.');
    }
}

$quantite = (int)$data['quantite'];
if ($quantite < 1) {
    mp_fail('La quantité doit être supérieure à 0.');
}

try {
    $query = $pdo->prepare('SELECT prix_service FROM service WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $query->execute([(string)$data['idService']]);
    $prix = $query->fetchColumn();

    if ($prix === false) {
        mp_fail('Service non trouvé.');
    }

    $stmt = $pdo->prepare("
        UPDATE commande
        SET nom_client = ?, tel_client = ?, quantite = ?, id_service = ?, prix = ?,
            updated_at = CURRENT_TIMESTAMP, sync_status = 'pending_local'
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([
        mp_text($data['nom']),
        mp_text($data['telephone']),
        $quantite,
        (string)$data['idService'],
        $prix * $quantite,
        (string)$data['id'],
    ]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Aucune modification effectuée ou commande introuvable.', 404);
    }

    mp_audit($pdo, 'update', 'commande', (string)$data['id'], [
        'nom' => mp_text($data['nom']),
        'telephone' => mp_text($data['telephone']),
        'quantite' => $quantite,
        'id_service' => (string)$data['idService'],
    ]);

    mp_json(['success' => true, 'message' => 'Commande mise à jour et marquée pour synchronisation.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la modification d’une commande'), 500, $e->getMessage());
}
