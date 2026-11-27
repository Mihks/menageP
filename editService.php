<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_admin();
mp_require_csrf();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

if (!isset($data['id'], $data['nom_service'], $data['prix_service'])) {
    mp_fail('Données manquantes.');
}

$nom = mp_text($data['nom_service']);
$prix = (float)$data['prix_service'];
if ($nom === '' || $prix <= 0) {
    mp_fail('Vérifiez le nom et le prix du service.');
}

try {
    $check = $pdo->prepare('SELECT COUNT(*) FROM service WHERE LOWER(nom_service) = LOWER(?) AND id <> ? AND deleted_at IS NULL');
    $check->execute([$nom, (string)$data['id']]);
    if ((int)$check->fetchColumn() > 0) {
        mp_fail('Ce service existe déjà.');
    }

    $stmt = $pdo->prepare("
        UPDATE service
        SET nom_service = ?, prix_service = ?, updated_at = CURRENT_TIMESTAMP, sync_status = 'pending_local'
        WHERE id = ? AND deleted_at IS NULL
    ");
    $stmt->execute([$nom, $prix, (string)$data['id']]);

    if ($stmt->rowCount() === 0) {
        mp_fail('Aucune modification effectuée ou service introuvable.', 404);
    }

    mp_audit($pdo, 'update', 'service', (string)$data['id'], ['nom' => $nom, 'prix' => $prix]);

    mp_json(['success' => true, 'message' => 'Service mis à jour et marqué pour synchronisation.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la modification d’un service'), 500, $e->getMessage());
}
