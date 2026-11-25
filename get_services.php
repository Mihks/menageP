<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_login();

try {
    $stmt = $pdo->query("SELECT * FROM service WHERE dispo = '1' AND deleted_at IS NULL");
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
    mp_json(['success' => true, 'result' => $services]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la récupération des services'), 500, $e->getMessage());
}
