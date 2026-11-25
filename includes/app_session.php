<?php
/**
 * Socle commun : session sécurisée, réponses JSON, authentification et CSRF.
 * À inclure en tout début de chaque point d'entrée PHP.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('interface');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

function mp_json_header(): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

/** Répond en JSON et termine la requête. */
function mp_json($data, int $status = 200): void
{
    mp_json_header();
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Erreur contrôlée : le détail technique reste dans les logs serveur. */
function mp_fail(string $message, int $status = 400, ?string $detail = null): void
{
    if ($detail !== null && $detail !== '') {
        error_log('[menageP] ' . $message . ' : ' . $detail);
    }
    mp_json(['success' => false, 'message' => $message], $status);
}

/** Utilisateur connecté, sans jamais exposer le mot de passe. */
function mp_current_user(): ?array
{
    if (!isset($_SESSION['user_id'], $_SESSION['pseudo'], $_SESSION['typeUser'])) {
        return null;
    }

    return [
        'id' => $_SESSION['user_id'],
        'pseudo' => $_SESSION['pseudo'],
        'typeUser' => $_SESSION['typeUser'],
    ];
}

function mp_require_login(): array
{
    $user = mp_current_user();
    if ($user === null) {
        mp_fail('Vous devez vous connecter pour continuer.', 401);
    }
    return $user;
}

function mp_require_admin(): array
{
    $user = mp_require_login();
    if ($user['typeUser'] !== 'admin') {
        mp_fail('Cette action est réservée aux administrateurs.', 403);
    }
    return $user;
}

/** Jeton CSRF lié à la session, généré une seule fois. */
function mp_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Vérifie le jeton CSRF sur toutes les méthodes qui modifient l'état. */
function mp_require_csrf(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!is_string($token) || $token === '') {
        $token = $_POST['csrf_token'] ?? null;
    }

    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($token) || !is_string($expected) || $expected === '' || !hash_equals($expected, $token)) {
        mp_fail('Jeton de sécurité invalide ou expiré. Rechargez la page.', 403);
    }
}

/** Accepte soit un jeton de synchronisation serveur, soit une session admin. */
function mp_require_sync_or_admin(): void
{
    require_once __DIR__ . '/../config_sync.php';

    $provided = $_SERVER['HTTP_X_SYNC_TOKEN'] ?? '';
    if (defined('SYNC_TOKEN') && SYNC_TOKEN !== '' && is_string($provided) && hash_equals(SYNC_TOKEN, $provided)) {
        return;
    }

    mp_require_admin();
    mp_require_csrf();
}

/** Nettoie une chaîne sans altérer le mot de passe (contrairement à htmlspecialchars). */
function mp_text($value): string
{
    return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)$value) ?? '');
}

/** Valide et normalise une date au format yyyy-mm-dd. */
function mp_valid_date($value): ?string
{
    $value = trim((string)$value);
    if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $value, $m)) {
        $value = $m[3] . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return null;
    }
    $year = (int)$m[1];
    $month = (int)$m[2];
    $day = (int)$m[3];
    if ($month < 1 || $month > 12 || $day < 1 || $day > 31 || !checkdate($month, $day, $year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/** Journalise une exception et renvoie un message générique au client. */
function mp_safe_exception(Throwable $e, string $context = 'requête'): string
{
    error_log('[menageP] Erreur lors de ' . $context . ' : ' . $e->getMessage());
    return 'Une erreur interne est survenue. Veuillez réessayer.';
}

/** Colonnes réellement présentes dans une table (whitelist SQL). */
function mp_table_columns(PDO $pdo, string $table): array
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
        return [];
    }
    $columns = [];
    foreach ($pdo->query('PRAGMA table_info("' . $table . '")')->fetchAll(PDO::FETCH_ASSOC) as $col) {
        $columns[$col['name']] = true;
    }
    return $columns;
}

/** Garde uniquement les clés autorisées d'une ligne, et cite les identifiants. */
function mp_safe_row(array $row, array $allowedColumns): array
{
    $safe = [];
    foreach ($row as $key => $value) {
        if (isset($allowedColumns[$key]) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string)$key)) {
            $safe[$key] = $value;
        }
    }
    return $safe;
}

function mp_quote_cols(array $columns): string
{
    $quoted = [];
    foreach ($columns as $column) {
        $quoted[] = '"' . str_replace('"', '""', (string)$column) . '"';
    }
    return implode(', ', $quoted);
}
