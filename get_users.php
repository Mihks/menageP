<?php
/** Liste des comptes (sans mot de passe) — réservé aux administrateurs. */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_admin();

try {
    $stmt = $pdo->query('SELECT id, pseudo, tel, typeUser FROM admins ORDER BY id ASC');
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    mp_json(['success' => true, 'users' => $users]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la lecture des utilisateurs'), 500, $e->getMessage());
}
