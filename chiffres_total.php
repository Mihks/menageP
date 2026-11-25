<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_login();

set_exception_handler(function (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'le calcul total'), 500, $e->getMessage());
});

// =====================
// VÉRIFICATION DATE
// =====================
$date = mp_valid_date($_GET['date'] ?? '');
if ($date === null) {
    mp_fail('Date invalide ou manquante (format attendu : aaaa-mm-jj).');
}

// =====================
// REQUÊTE SQL
// =====================
$stmt = $pdo->prepare("
SELECT
    /* ========= JOUR ========= */

    -- Total caisse
    COALESCE((
        SELECT SUM(prix - remise)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE date(date_cmde) = ?
    ), 0) AS totalCaisse,

    -- Avance totale
    COALESCE((
        SELECT SUM(avance)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE date(date_cmde) = ?
    ), 0) AS avance,

    -- Avance des non terminées
    COALESCE((
        SELECT SUM(avance)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE date(date_cmde) = ?
        AND etat != 'Terminé'
    ), 0) AS avanceAdd,

    -- Réel livré
    COALESCE((
        SELECT SUM(prix - remise)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat = 'Terminé'
        AND date(date_livraison) = ?
    ), 0) AS reel,

    -- Commandes enregistrées
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE date(date_cmde) = ?
    ), 0) AS Nbre_cmdeEnregistree,

    -- Commandes livrées
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat = 'Terminé'
        AND date(date_livraison) = ?
    ), 0) AS Nbre_cmdeLivrees,

    -- Commandes non validées
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat != 'Terminé'
        AND date(date_cmde) = ?
    ), 0) AS Nbre_nonValide,


    /* ========= SEMAINE (MÊME LOGIQUE) ========= */

    -- Total caisse semaine
    COALESCE((
        SELECT SUM(prix - remise)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE strftime('%Y', date_cmde) = strftime('%Y', ?)
        AND strftime('%W', date_cmde) = strftime('%W', ?)
    ), 0) AS totalCaisseW,

    -- Avance totale semaine
    COALESCE((
        SELECT SUM(avance)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE strftime('%Y', date_cmde) = strftime('%Y', ?)
        AND strftime('%W', date_cmde) = strftime('%W', ?)
    ), 0) AS avanceW,

    -- Avance non terminée semaine
    COALESCE((
        SELECT SUM(avance)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat != 'Terminé'
        AND strftime('%Y', date_cmde) = strftime('%Y', ?)
        AND strftime('%W', date_cmde) = strftime('%W', ?)
    ), 0) AS avanceAddW,

    -- Réel livré semaine
    COALESCE((
        SELECT SUM(prix - remise)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat = 'Terminé'
        AND strftime('%Y', date_livraison) = strftime('%Y', ?)
        AND strftime('%W', date_livraison) = strftime('%W', ?)
    ), 0) AS reelW,

    -- Commandes enregistrées semaine
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE strftime('%Y', date_cmde) = strftime('%Y', ?)
        AND strftime('%W', date_cmde) = strftime('%W', ?)
    ), 0) AS Nbre_cmdeEnregistreeW,

    -- Commandes livrées semaine
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat = 'Terminé'
        AND strftime('%Y', date_livraison) = strftime('%Y', ?)
        AND strftime('%W', date_livraison) = strftime('%W', ?)
    ), 0) AS Nbre_cmdeLivreesW,

    -- Commandes non validées semaine
    COALESCE((
        SELECT COUNT(*)
        FROM (SELECT * FROM commande WHERE deleted_at IS NULL) AS commande
        WHERE etat != 'Terminé'
        AND strftime('%Y', date_cmde) = strftime('%Y', ?)
        AND strftime('%W', date_cmde) = strftime('%W', ?)
    ), 0) AS Nbre_nonValideW
");

// =====================
// EXECUTION
// =====================
$stmt->execute([
    // JOUR
    $date,
    $date,
    $date,
    $date,
    $date,
    $date,
    $date,

    // SEMAINE
    $date, $date,
    $date, $date,
    $date, $date,
    $date, $date,
    $date, $date,
    $date, $date
]);

$result = $stmt->fetch(PDO::FETCH_ASSOC);

// =====================
// CALCULS (MÊME LOGIQUE)
// =====================

// JOUR
$reelJour = $result['reel'] + $result['avanceAdd'];
$restApaye = $reelJour - $result['avance'];
$Nbre_cmdeTraites =
    $result['Nbre_cmdeLivrees'] + $result['Nbre_nonValide'];

// SEMAINE
$reelSemaine = $result['reelW'] + $result['avanceAddW'];
$restApayeW = $reelSemaine - $result['avanceW'];
$Nbre_cmdeTraitesW =
    $result['Nbre_cmdeLivreesW'] + $result['Nbre_nonValideW'];

// =====================
// RÉPONSE JSON
// =====================
mp_json([
    'success' => true,

    /* ===== JOUR ===== */
    'totalCaisse' => $result['totalCaisse'],
    'avance' => $result['avance'],
    'reel' => $reelJour,
    'restApaye' => $restApaye,
    'Nbre_cmdeEnregistree' => $result['Nbre_cmdeEnregistree'],
    'Nbre_cmdeLivrees' => $result['Nbre_cmdeLivrees'],
    'Nbre_nonValide' => $result['Nbre_nonValide'],
    'Nbre_cmdeTraites' => $Nbre_cmdeTraites,

    /* ===== SEMAINE (MÊME CALCULS) ===== */
    'totalCaisseW' => $result['totalCaisseW'],
    'avanceW' => $result['avanceW'],
    'reelW' => $reelSemaine,
    'restApayeW' => $restApayeW,
    'Nbre_cmdeEnregistreeW' => $result['Nbre_cmdeEnregistreeW'],
    'Nbre_cmdeLivreesW' => $result['Nbre_cmdeLivreesW'],
    'Nbre_nonValideW' => $result['Nbre_nonValideW'],
    'Nbre_cmdeTraitesW' => $Nbre_cmdeTraitesW
]);
