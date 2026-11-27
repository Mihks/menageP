<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_admin();

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mp_fail('Méthode non autorisée.', 405);
}
mp_require_csrf();

$id = $_GET['id'] ?? $_POST['id'] ?? '';
if (!is_string($id) || $id === '') {
    mp_fail('Données manquantes.');
}

try {
    $stmt = $pdo->prepare("
        UPDATE service
        SET dispo = 0, deleted_at = datetime('now'), updated_at = datetime('now'), sync_status = 'pending_local'
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Service introuvable ou déjà supprimé.', 404);
    }

    mp_audit($pdo, 'delete', 'service', $id, ['mode' => 'suppression logique']);

    mp_json(['success' => true, 'message' => 'Le service a été supprimé avec succès.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la suppression d’un service'), 500, $e->getMessage());
}
