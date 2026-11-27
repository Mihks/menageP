<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mp_fail('Méthode non autorisée.', 405);
}
mp_require_csrf();

mp_audit($pdo, 'logout', 'securite', isset($_SESSION['user_id']) ? (string)$_SESSION['user_id'] : null);

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

mp_json(['success' => true]);
