<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_login();

try {
    // Sélection des commandes actives uniquement (deleted_at IS NULL)
    $stmt = $pdo->query("
        SELECT 
            commande.*,
            service.nom_service,
            service.prix_service,
            commande.id AS idCmde
        FROM commande
        JOIN service ON service.id = commande.id_service
        WHERE commande.deleted_at IS NULL
        ORDER BY commande.date_cmde DESC
    ");

    $commandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    mp_json([
        'success' => true,
        'result' => $commandes
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la récupération des commandes'), 500, $e->getMessage());
}
