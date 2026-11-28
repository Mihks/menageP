<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_admin();

$date = mp_valid_date($_GET['date'] ?? '');
if ($date === null) {
    mp_fail('Date invalide ou manquante (format attendu : aaaa-mm-jj).');
}

try {
    $stmt = $pdo->prepare("
    SELECT
        /* ================= JOUR ================= */
        COALESCE((SELECT SUM(avance) FROM commande WHERE date(date_cmde) = date(?) AND deleted_at IS NULL),0) AS avanceJ,
        COALESCE((SELECT SUM(prix - remise) FROM commande WHERE etat='Terminé' AND date(date_livraison) = date(?) AND deleted_at IS NULL),0) AS totalLivreJ,
        COALESCE((SELECT SUM(avance) FROM commande WHERE etat='Terminé' AND date(date_livraison) = date(?) AND deleted_at IS NULL),0) AS avanceLivreJ,
        COALESCE((SELECT COUNT(*) FROM commande WHERE date(date_cmde) = date(?) AND deleted_at IS NULL),0) AS nbCmdJ,
        COALESCE((SELECT COUNT(*) FROM commande WHERE etat='Terminé' AND date(date_livraison) = date(?) AND deleted_at IS NULL),0) AS nbLivreJ,

        /* ================= SEMAINE ================= */
        COALESCE((SELECT SUM(avance) FROM commande WHERE strftime('%Y-%W', date_cmde) = strftime('%Y-%W', ?) AND deleted_at IS NULL),0) AS avanceW,
        COALESCE((SELECT SUM(prix - remise) FROM commande WHERE etat='Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', ?) AND deleted_at IS NULL),0) AS totalLivreW,
        COALESCE((SELECT SUM(avance) FROM commande WHERE etat='Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', ?) AND deleted_at IS NULL),0) AS avanceLivreW,
        COALESCE((SELECT COUNT(*) FROM commande WHERE strftime('%Y-%W', date_cmde) = strftime('%Y-%W', ?) AND deleted_at IS NULL),0) AS nbCmdW,
        COALESCE((SELECT COUNT(*) FROM commande WHERE etat='Terminé' AND strftime('%Y-%W', date_livraison) = strftime('%Y-%W', ?) AND deleted_at IS NULL),0) AS nbLivreW,

        /* ================= MOIS ================= */
        COALESCE((SELECT SUM(avance) FROM commande WHERE strftime('%Y-%m', date_cmde) = strftime('%Y-%m', ?) AND deleted_at IS NULL),0) AS avanceM,
        COALESCE((SELECT SUM(prix - remise) FROM commande WHERE etat='Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', ?) AND deleted_at IS NULL),0) AS totalLivreM,
        COALESCE((SELECT SUM(avance) FROM commande WHERE etat='Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', ?) AND deleted_at IS NULL),0) AS avanceLivreM,
        COALESCE((SELECT COUNT(*) FROM commande WHERE strftime('%Y-%m', date_cmde) = strftime('%Y-%m', ?) AND deleted_at IS NULL),0) AS nbCmdM,
        COALESCE((SELECT COUNT(*) FROM commande WHERE etat='Terminé' AND strftime('%Y-%m', date_livraison) = strftime('%Y-%m', ?) AND deleted_at IS NULL),0) AS nbLivreM,

        /* ================= ANNÉE ================= */
        COALESCE((SELECT SUM(avance) FROM commande WHERE strftime('%Y', date_cmde) = strftime('%Y', ?) AND deleted_at IS NULL),0) AS avanceA,
        COALESCE((SELECT SUM(prix - remise) FROM commande WHERE etat='Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', ?) AND deleted_at IS NULL),0) AS totalLivreA,
        COALESCE((SELECT SUM(avance) FROM commande WHERE etat='Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', ?) AND deleted_at IS NULL),0) AS avanceLivreA,
        COALESCE((SELECT COUNT(*) FROM commande WHERE strftime('%Y', date_cmde) = strftime('%Y', ?) AND deleted_at IS NULL),0) AS nbCmdA,
        COALESCE((SELECT COUNT(*) FROM commande WHERE etat='Terminé' AND strftime('%Y', date_livraison) = strftime('%Y', ?) AND deleted_at IS NULL),0) AS nbLivreA
    ");

    $stmt->execute(array_fill(0, 20, $date));
    $r = $stmt->fetch(PDO::FETCH_ASSOC);

    $caisseJour   = $r['avanceJ'] + $r['totalLivreJ'] - $r['avanceLivreJ'];
    $caisseSemaine= $r['avanceW'] + $r['totalLivreW'] - $r['avanceLivreW'];
    $caisseMois   = $r['avanceM'] + $r['totalLivreM'] - $r['avanceLivreM'];
    $caisseAnnee  = $r['avanceA'] + $r['totalLivreA'] - $r['avanceLivreA'];

    mp_json([
        'success' => true,
        'jour' => [
            'caisse' => $caisseJour,
            'commandes' => $r['nbCmdJ'],
            'livrees' => $r['nbLivreJ']
        ],
        'semaine' => [
            'caisse' => $caisseSemaine,
            'commandes' => $r['nbCmdW'],
            'livrees' => $r['nbLivreW']
        ],
        'mois' => [
            'caisse' => $caisseMois,
            'commandes' => $r['nbCmdM'],
            'livrees' => $r['nbLivreM']
        ],
        'annee' => [
            'caisse' => $caisseAnnee,
            'commandes' => $r['nbCmdA'],
            'livrees' => $r['nbLivreA']
        ]
    ]);

} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'le calcul mensuel'), 500, $e->getMessage());
}
