<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_login();

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mp_fail('Méthode non autorisée.', 405);
}
mp_require_csrf();

$id = $_GET['id'] ?? $_POST['id'] ?? '';
if (!is_string($id) || !preg_match('/^[a-f0-9\-]{36}$/i', $id)) {
    mp_fail('ID invalide.');
}

try {
    $stmt = $pdo->prepare("
        UPDATE commande
        SET deleted_at = datetime('now'), updated_at = datetime('now'), sync_status = 'pending_local'
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Commande introuvable ou déjà supprimée.', 404);
    }

    mp_audit($pdo, 'delete', 'commande', $id, ['mode' => 'suppression logique']);

    mp_json(['success' => true, 'message' => 'Commande supprimée (suppression logique).']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la suppression d’une commande'), 500, $e->getMessage());
}
