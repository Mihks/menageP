<?php
/**
 * Connexion SQLite unique pour l'application.
 * Pas de CORS ouvert : les endpoints sont appelés depuis la même origine.
 */

try {
    $dsn = 'sqlite:' . __DIR__ . '/lavage_sqlite_fusionnee_completee.db';
    $pdo = new PDO($dsn, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
} catch (PDOException $e) {
    error_log('[menageP] Connexion base impossible : ' . $e->getMessage());
    if (function_exists('mp_fail')) {
        mp_fail('Impossible de se connecter à la base de données.', 500, $e->getMessage());
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Impossible de se connecter à la base de données.']);
    exit;
}
