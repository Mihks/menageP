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

if (!isset($data['id'], $data['statut']) || !in_array($data['statut'], ['En cours', 'Terminé'], true)) {
    mp_fail('Données invalides.');
}

$date = null;
if ($data['statut'] === 'Terminé') {
    $raw = $data['formattedDate'] ?? date('Y-m-d');
    $date = mp_valid_date($raw);
    if ($date === null) {
        mp_fail('Date de livraison invalide.');
    }
}

try {
    $stmt = $pdo->prepare("
        UPDATE commande
        SET etat = ?, date_livraison = ?, updated_at = CURRENT_TIMESTAMP, sync_status = 'pending_local'
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$data['statut'], $date, (string)$data['id']]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Aucune modification effectuée ou commande introuvable.', 404);
    }

    mp_audit($pdo, 'status_change', 'commande', (string)$data['id'], [
        'statut' => $data['statut'],
        'date_livraison' => $date,
    ]);

    mp_json(['success' => true, 'message' => 'Statut de la commande mis à jour avec succès.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la modification du statut'), 500, $e->getMessage());
}
