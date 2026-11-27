<?php
/** Consultation et export du journal d'audit — réservé aux administrateurs. */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';

mp_require_admin();
mp_audit_ensure($pdo);

$action = (string)($_GET['action'] ?? 'list');
$filterAction = trim((string)($_GET['filter_action'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$where = [];
$params = [];
if ($filterAction !== '' && preg_match('/^[a-z_]{1,60}$/', $filterAction)) {
    $where[] = 'action = ?';
    $params[] = $filterAction;
}
if ($search !== '') {
    $like = '%' . mb_substr($search, 0, 100) . '%';
    $where[] = '(pseudo LIKE ? OR entity LIKE ? OR entity_id LIKE ? OR details LIKE ?)';
    $params = array_merge($params, [$like, $like, $like, $like]);
}
$clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

function mp_audit_export(PDO $pdo, string $clause, array $params): void
{
    $stmt = $pdo->prepare('SELECT * FROM audit_log' . $clause . ' ORDER BY id DESC LIMIT 5000');
    $stmt->execute($params);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="journal_audit_' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date', 'Utilisateur', 'Action', 'Module', 'Référence', 'Détails', 'IP'], ';');
    foreach ($stmt->fetchAll() as $row) {
        fputcsv($out, [
            $row['created_at'],
            $row['pseudo'],
            $row['action'],
            $row['entity'],
            $row['entity_id'],
            $row['details'],
            $row['ip'],
        ], ';');
    }
    fclose($out);
    exit;
}

if ($action === 'export') {
    mp_audit_export($pdo, $clause, $params);
}

$limit = (int)($_GET['limit'] ?? 100);
$limit = max(1, min($limit, 500));
$stmt = $pdo->prepare('SELECT * FROM audit_log' . $clause . ' ORDER BY id DESC LIMIT ' . $limit);
$stmt->execute($params);
$logs = $stmt->fetchAll();

mp_json([
    'success' => true,
    'logs' => $logs,
    'count' => count($logs),
]);
