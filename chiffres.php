<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_admin();

// =====================
// VÉRIFICATION DATE
// =====================
$date = mp_valid_date($_GET['date'] ?? '');
if ($date === null) {
    mp_fail('Date invalide ou manquante (format attendu : aaaa-mm-jj).');
}

try {
    // =====================
    // REQUÊTE SQL
    // =====================
    $stmt = $pdo->prepare("
    SELECT
        /* ===================== JOUR ===================== */
        COUNT(CASE WHEN date(date_cmde) = date(?) THEN 1 END) AS totalJour,
        COUNT(CASE WHEN etat = 'Terminé' AND date(date_livraison) = date(?) THEN 1 END) AS livreesJour,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND date(date_livraison) = date(?) THEN (prix - remise) END),0) AS gainJour,
        COALESCE(SUM(CASE WHEN date(date_cmde) = date(?) THEN (prix - remise) END),0) AS gainTotalJour,
        COALESCE(SUM(CASE WHEN date(date_cmde) = date(?) THEN quantite END),0) AS qteJour,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND date(date_livraison) = date(?) THEN quantite END),0) AS qteLivreeJour,

        /* ===================== SEMAINE ===================== */
        COUNT(CASE WHEN strftime('%Y-%W', date_cmde) = strftime('%Y-%W', date(?)) THEN 1 END) AS totalSemaine,
        COUNT(CASE WHEN etat = 'Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', date(?)) THEN 1 END) AS livreesSemaine,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', date(?)) THEN (prix - remise) END),0) AS gainSemaine,
        COALESCE(SUM(CASE WHEN strftime('%Y-%W', date_cmde) = strftime('%Y-%W', date(?)) THEN (prix - remise) END),0) AS gainTotalSemaine,
        COALESCE(SUM(CASE WHEN strftime('%Y-%W', date_cmde) = strftime('%Y-%W', date(?)) THEN quantite END),0) AS qteSemaine,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', date(?)) THEN quantite END),0) AS qteLivreeSemaine,

        /* ===================== MOIS ===================== */
        COUNT(CASE WHEN strftime('%Y-%m', date_cmde) = strftime('%Y-%m', date(?)) THEN 1 END) AS totalMois,
        COUNT(CASE WHEN etat = 'Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', date(?)) THEN 1 END) AS livreesMois,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', date(?)) THEN (prix - remise) END),0) AS gainMois,
        COALESCE(SUM(CASE WHEN strftime('%Y-%m', date_cmde) = strftime('%Y-%m', date(?)) THEN (prix - remise) END),0) AS gainTotalMois,
        COALESCE(SUM(CASE WHEN strftime('%Y-%m', date_cmde) = strftime('%Y-%m', date(?)) THEN quantite END),0) AS qteMois,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', date(?)) THEN quantite END),0) AS qteLivreeMois,

        /* ===================== ANNÉE ===================== */
        COUNT(CASE WHEN strftime('%Y', date_cmde) = strftime('%Y', date(?)) THEN 1 END) AS totalAnnee,
        COUNT(CASE WHEN etat = 'Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', date(?)) THEN 1 END) AS livreesAnnee,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', date(?)) THEN (prix - remise) END),0) AS gainAnnee,
        COALESCE(SUM(CASE WHEN strftime('%Y', date_cmde) = strftime('%Y', date(?)) THEN (prix - remise) END),0) AS gainTotalAnnee,
        COALESCE(SUM(CASE WHEN strftime('%Y', date_cmde) = strftime('%Y', date(?)) THEN quantite END),0) AS qteAnnee,
        COALESCE(SUM(CASE WHEN etat = 'Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', date(?)) THEN quantite END),0) AS qteLivreeAnnee

    FROM commande
    WHERE deleted_at IS NULL
    ");

    // =====================
    // EXECUTION
    // =====================
    $params = array_fill(0, 24, $date); // 24 occurrences de la date pour la requête
    $stmt->execute($params);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    // =====================
    // RÉPONSE JSON
    // =====================
    mp_json([
        'success' => true,

        'jour' => [
            'totalCommandes' => $result['totalJour'],
            'commandesLivrees' => $result['livreesJour'],
            'gain' => $result['gainJour'],
            'qte' => $result['qteJour'],
            'qteLivree' => $result['qteLivreeJour'],
            'gainTotal' => $result['gainTotalJour']
        ],

        'semaine' => [
            'totalCommandes' => $result['totalSemaine'],
            'commandesLivrees' => $result['livreesSemaine'],
            'gain' => $result['gainSemaine'],
            'qte' => $result['qteSemaine'],
            'qteLivree' => $result['qteLivreeSemaine'],
            'gainTotal' => $result['gainTotalSemaine']
        ],

        'mois' => [
            'totalCommandes' => $result['totalMois'],
            'commandesLivrees' => $result['livreesMois'],
            'gain' => $result['gainMois'],
            'qte' => $result['qteMois'],
            'qteLivree' => $result['qteLivreeMois'],
            'gainTotal' => $result['gainTotalMois']
        ],

        'annee' => [
            'totalCommandes' => $result['totalAnnee'],
            'commandesLivrees' => $result['livreesAnnee'],
            'gain' => $result['gainAnnee'],
            'qte' => $result['qteAnnee'],
            'qteLivree' => $result['qteLivreeAnnee'],
            'gainTotal' => $result['gainTotalAnnee']
        ]
    ]);

} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'le calcul des chiffres'), 500, $e->getMessage());
}
