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

$nom = mp_text($data['nom_service'] ?? '');
$prix = isset($data['prix_service']) ? (float)$data['prix_service'] : 0;

if ($nom === '' || $prix <= 0) {
    mp_fail('Vérifiez le nom et le prix du service.');
}

try {
    $check = $pdo->prepare('SELECT COUNT(*) FROM service WHERE LOWER(nom_service) = LOWER(?) AND deleted_at IS NULL');
    $check->execute([$nom]);
    if ((int)$check->fetchColumn() > 0) {
        mp_fail('Ce service existe déjà.');
    }

    $stmt = $pdo->prepare("INSERT INTO service (nom_service, prix_service, sync_status) VALUES (?, ?, 'pending_local')");
    $stmt->execute([$nom, $prix]);

    mp_audit($pdo, 'create', 'service', (string)$pdo->lastInsertId(), ['nom' => $nom, 'prix' => $prix]);

    mp_json(['success' => true, 'message' => 'Le service a été ajouté avec succès.']);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'l’ajout d’un service'), 500, $e->getMessage());
}
