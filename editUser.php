<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
$currentUser = mp_require_login();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

if (!isset($data['id'], $data['pseudo'], $data['password'], $data['password_confirmation'])) {
    mp_fail('Données manquantes.');
}

$targetId = (string)$data['id'];
$pseudo = mp_text($data['pseudo']);
$password = (string)$data['password'];
$passwordConfirm = (string)$data['password_confirmation'];

// Un utilisateur peut modifier son propre compte ; un admin peut modifier n'importe quel compte.
if ($targetId !== (string)$currentUser['id'] && $currentUser['typeUser'] !== 'admin') {
    mp_fail('Vous ne pouvez modifier que votre propre compte.', 403);
}

if (mb_strlen($pseudo) < 5 || mb_strlen($pseudo) > 25) {
    mp_fail('Le pseudo doit contenir entre 5 et 25 caractères.');
}
if (mb_strlen($password) < 8 || mb_strlen($password) > 72) {
    mp_fail('Le mot de passe doit contenir entre 8 et 72 caractères.');
}
if (!hash_equals($password, $passwordConfirm)) {
    mp_fail('Les mots de passe ne correspondent pas.');
}

try {
    $stmt = $pdo->prepare('UPDATE admins SET pseudo = ?, password = ? WHERE id = ?');
    $stmt->execute([
        $pseudo,
        password_hash($password, PASSWORD_DEFAULT),
        $targetId,
    ]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Aucune modification effectuée ou utilisateur introuvable.', 404);
    }

    // Le pseudo affiché côté client est mis à jour sans renvoyer le mot de passe.
    if ($targetId === (string)$_SESSION['user_id']) {
        $_SESSION['pseudo'] = $pseudo;
    }

    mp_audit($pdo, 'update', 'utilisateur', $targetId, [
        'pseudo' => $pseudo,
        'password_changed' => true,
    ]);

    mp_json(['success' => true, 'session' => mp_current_user(), 'message' => 'Utilisateur mis à jour avec succès.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la modification d’un utilisateur'), 500, $e->getMessage());
}
