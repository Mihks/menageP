<?php
/** Création d'un nouveau compte — réservé aux administrateurs. */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_admin();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

$pseudo = mp_text($data['pseudo'] ?? '');
$password = isset($data['password']) ? (string)$data['password'] : '';
$typeUser = isset($data['typeUser']) ? (string)$data['typeUser'] : 'gerant';
$tel = isset($data['tel']) ? mp_text($data['tel']) : '';

$pseudoLength = preg_match_all('/./us', $pseudo);
$passwordLength = preg_match_all('/./us', $password);
if ($pseudoLength < 5 || $pseudoLength > 25 || preg_match('/[<>]/', $pseudo)) {
    mp_fail('Le pseudo doit contenir entre 5 et 25 caractères et aucun caractère de balisage.');
}
if ($passwordLength < 8 || $passwordLength > 72) {
    mp_fail('Le mot de passe doit contenir entre 8 et 72 caractères.');
}
if (!in_array($typeUser, ['admin', 'gerant'], true)) {
    mp_fail('Type de compte invalide.');
}

try {
    $check = $pdo->prepare('SELECT COUNT(*) FROM admins WHERE LOWER(pseudo) = LOWER(?)');
    $check->execute([$pseudo]);
    if ((int)$check->fetchColumn() > 0) {
        mp_fail('Ce pseudo est déjà utilisé.');
    }

    $stmt = $pdo->prepare('INSERT INTO admins (pseudo, tel, password, typeUser) VALUES (?, ?, ?, ?)');
    $stmt->execute([$pseudo, $tel, password_hash($password, PASSWORD_DEFAULT), $typeUser]);

    mp_audit($pdo, 'create', 'utilisateur', (string)$pdo->lastInsertId(), [
        'pseudo' => $pseudo,
        'typeUser' => $typeUser,
    ]);

    mp_json([
        'success' => true,
        'message' => 'Utilisateur ajouté avec succès.',
        'user' => [
            'id' => $pdo->lastInsertId(),
            'pseudo' => $pseudo,
            'tel' => $tel,
            'typeUser' => $typeUser,
        ],
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'l’ajout d’un utilisateur'), 500, $e->getMessage());
}
