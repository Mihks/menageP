<?php
/** Suppression d'un compte — réservée aux administrateurs, jamais le compte courant. */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';

$admin = mp_require_admin();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

$userId = isset($data['user_id']) ? (int)$data['user_id'] : 0;
if ($userId <= 0) {
    mp_fail('Identifiant utilisateur invalide.');
}
if ($userId === (int)$admin['id']) {
    mp_fail('Vous ne pouvez pas supprimer votre propre compte.', 403);
}

try {
    $stmt = $pdo->prepare('DELETE FROM admins WHERE id = ?');
    $stmt->execute([$userId]);
    if ($stmt->rowCount() === 0) {
        mp_fail('Utilisateur introuvable.', 404);
    }
    mp_audit($pdo, 'delete', 'utilisateur', (string)$userId, ['protected_self' => false]);
    mp_json([
        'success' => true,
        'message' => 'Utilisateur supprimé avec succès.',
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la suppression d’un utilisateur'), 500, $e->getMessage());
}
