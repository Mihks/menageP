<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_sync_or_admin();

try {
    $commandes = $pdo->query("SELECT * FROM commande WHERE sync_status = 'pending_local' AND deleted_at IS NULL")
        ->fetchAll(PDO::FETCH_ASSOC);
    $services = $pdo->query("SELECT * FROM service WHERE sync_status = 'pending_local' AND deleted_at IS NULL")
        ->fetchAll(PDO::FETCH_ASSOC);

    mp_json([
        'success' => true,
        'commandes' => $commandes,
        'services' => $services,
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la préparation de la synchronisation'), 500, $e->getMessage());
}
