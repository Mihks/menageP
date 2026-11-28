<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';

mp_require_csrf();

/** Petit anti brutal force lié à la session (5 essais / 10 minutes). */
$now = time();
$window = 600;
if (isset($_SESSION['login_locked_until']) && (int)$_SESSION['login_locked_until'] > $now) {
    mp_fail('Trop de tentatives de connexion. Réessayez dans quelques minutes.', 429);
}
if (!isset($_SESSION['login_attempts']) || ($now - (int)($_SESSION['login_last_attempt'] ?? 0)) > $window) {
    $_SESSION['login_attempts'] = 0;
}

$username = isset($_POST['username']) ? mp_text($_POST['username']) : '';
$password = isset($_POST['password']) ? (string)$_POST['password'] : '';

if ($username === '' || $password === '') {
    mp_fail('Veuillez fournir un pseudo et un mot de passe.');
}

/**
 * Note : htmlspecialchars() n'est volontairement pas appliqué au mot de passe,
 * sinon les caractères &, < ou > seraient modifiés avant password_verify().
 */
function login_failed(PDO $pdo, string $username): void
{
    mp_audit($pdo, 'login_failed', 'securite', null, ['pseudo' => $username]);
    $_SESSION['login_attempts'] = (int)($_SESSION['login_attempts'] ?? 0) + 1;
    $_SESSION['login_last_attempt'] = time();
    if ($_SESSION['login_attempts'] >= 5) {
        $_SESSION['login_locked_until'] = time() + 600;
        $_SESSION['login_attempts'] = 0;
        mp_fail('Trop de tentatives de connexion. Réessayez dans 10 minutes.', 429);
    }
    mp_fail('Pseudo ou mot de passe incorrect.', 401);
}

try {
    // En cas de pseudo dupliqué dans la base fournie, le compte admin est prioritaire.
    $stmt = $pdo->prepare("SELECT id, pseudo, password, typeUser FROM admins WHERE pseudo = ? ORDER BY (typeUser = 'admin') DESC, id ASC LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($password, $user['password'])) {
        login_failed($pdo, $username);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['pseudo'] = $user['pseudo'];
    $_SESSION['typeUser'] = $user['typeUser'];
    unset($_SESSION['login_attempts'], $_SESSION['login_last_attempt'], $_SESSION['login_locked_until']);

    mp_audit($pdo, 'login', 'securite', (string)$user['id'], ['pseudo' => $user['pseudo']]);

    mp_json([
        'success' => true,
        'session' => mp_current_user(),
        'csrf' => mp_csrf_token(),
        'message' => 'Connexion réussie.',
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la connexion'), 500, $e->getMessage());
}
