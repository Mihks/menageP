<?php
/**
 * Données du tableau de bord « Comptabilité importée ».
 * Source : accounting_sales, cash_expenses, import_batches.
 */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
mp_require_login();

$date = $_GET['date'] ?? date('Y-m-d');
if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}
$period = $_GET['period'] ?? 'tout';
if (!in_array($period, ['jour', 'semaine', 'mois', 'annee', 'tout'], true)) {
    $period = 'tout';
}
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 30;
$limit = max(1, min(1000, $limit));

[$from, $to] = resolveRange($date, $period);
[$previousFrom, $previousTo] = previousRange($from, $to);

try {
    $sales = aggregateSales($pdo, $from, $to);
    $previousSales = aggregateSales($pdo, $previousFrom, $previousTo);
    $expenses = aggregateExpenses($pdo, $from, $to);
    $byStatus = grouped($pdo, 'status', $from, $to);
    $byActivity = grouped($pdo, 'activity', $from, $to);
    $byClient = grouped($pdo, 'client_name', $from, $to, 6);
    $timeline = timeline($pdo, $from, $to);
    $recentSales = recentSales($pdo, $from, $to, $limit);
    $recentExpenses = recentExpenses($pdo, $from, $to, 15);
    $lastImport = lastImport($pdo);

    mp_json([
        'success' => true,
        'filters' => [
            'date' => $date,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'label' => rangeLabel($period, $from, $to),
            'limit' => $limit,
        ],
        'kpis' => [
            'sales_total' => (int)$sales['total'],
            'sales_count' => (int)$sales['count'],
            'paid_total' => (int)$sales['paid'],
            'pending_total' => (int)$sales['pending'],
            'expenses_total' => (int)$expenses['total'],
            'net' => (int)$sales['paid'] - (int)$expenses['total'],
            'average_sale' => $sales['count'] > 0 ? (int)round($sales['total'] / $sales['count']) : 0,
            'last_import' => $lastImport,
        ],
        'previous' => [
            'from' => $previousFrom,
            'to' => $previousTo,
            'sales_total' => (int)$previousSales['total'],
            'paid_total' => (int)$previousSales['paid'],
            'pending_total' => (int)$previousSales['pending'],
        ],
        'by_status' => $byStatus,
        'by_activity' => $byActivity,
        'top_clients' => $byClient,
        'timeline' => $timeline,
        'recent_sales' => $recentSales,
        'recent_expenses' => $recentExpenses,
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la récupération du tableau de bord'), 500, $e->getMessage());
}

/** @return array{0:?string,1:?string} */
function resolveRange(string $date, string $period): array
{
    if ($period === 'tout') {
        return [null, null];
    }
    try {
        $day = new DateTimeImmutable($date);
    } catch (Exception $e) {
        return [null, null];
    }

    return match ($period) {
        'jour' => [$day->format('Y-m-d'), $day->format('Y-m-d')],
        'semaine' => [
            $day->modify('-' . ((int)$day->format('N') - 1) . ' days')->format('Y-m-d'),
            $day->modify('+' . (7 - (int)$day->format('N')) . ' days')->format('Y-m-d'),
        ],
        'mois' => [
            $day->modify('first day of this month')->format('Y-m-d'),
            $day->modify('last day of this month')->format('Y-m-d'),
        ],
        'annee' => [
            $day->modify('first day of January this year')->format('Y-m-d'),
            $day->modify('last day of December this year')->format('Y-m-d'),
        ],
        default => [null, null],
    };
}

/** @return array{0:?string,1:?string} */
function previousRange(?string $from, ?string $to): array
{
    if ($from === null || $to === null) {
        return [null, null];
    }
    try {
        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        $length = (int)$start->diff($end)->days + 1;
        $previousEnd = $start->modify('-1 day');
        $previousStart = $previousEnd->modify('-' . ($length - 1) . ' days');
        return [$previousStart->format('Y-m-d'), $previousEnd->format('Y-m-d')];
    } catch (Exception $e) {
        return [null, null];
    }
}

function rangeLabel(string $period, ?string $from, ?string $to): string
{
    if ($from === null || $to === null) {
        return 'Toutes les périodes';
    }
    $labels = [
        'jour' => 'Jour du ' . $from,
        'semaine' => 'Semaine du ' . $from . ' au ' . $to,
        'mois' => 'Mois de ' . DateTimeImmutable::createFromFormat('Y-m-d', $from)->format('m/Y'),
        'annee' => 'Année ' . substr($from, 0, 4),
    ];
    return $labels[$period] ?? ($from . ' → ' . $to);
}

/** @return array{total:float,count:int,paid:float,pending:float} */
function aggregateSales(PDO $pdo, ?string $from, ?string $to): array
{
    [$where, $params] = dateFilter($from, $to);
    $statement = $pdo->prepare("
        SELECT
            COUNT(*) AS count,
            COALESCE(SUM(amount), 0) AS total,
            COALESCE(SUM(CASE WHEN lower(COALESCE(status, '')) LIKE '%pay%' THEN amount ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN lower(COALESCE(status, '')) LIKE '%attente%' THEN amount ELSE 0 END), 0) AS pending
        FROM accounting_sales
        WHERE 1 = 1 $where
    ");
    $statement->execute($params);
    $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'total' => (float)($row['total'] ?? 0),
        'count' => (int)($row['count'] ?? 0),
        'paid' => (float)($row['paid'] ?? 0),
        'pending' => (float)($row['pending'] ?? 0),
    ];
}

/** @return array{total:float,count:int} */
function aggregateExpenses(PDO $pdo, ?string $from, ?string $to): array
{
    [$where, $params] = dateFilter($from, $to, 'expense_date');
    $statement = $pdo->prepare("
        SELECT COUNT(*) AS count, COALESCE(SUM(amount), 0) AS total
        FROM cash_expenses
        WHERE 1 = 1 $where
    ");
    $statement->execute($params);
    $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    return ['total' => (float)($row['total'] ?? 0), 'count' => (int)($row['count'] ?? 0)];
}

/** @return array<int,array{label:string,total:int,count:int}> */
function grouped(PDO $pdo, string $column, ?string $from, ?string $to, int $limit = 8): array
{
    $allowed = ['status' => 'status', 'activity' => 'activity', 'client_name' => 'client_name'];
    $field = $allowed[$column] ?? 'status';
    [$where, $params] = dateFilter($from, $to);
    $statement = $pdo->prepare("
        SELECT COALESCE($field, 'Non renseigné') AS label,
               SUM(amount) AS total,
               COUNT(*) AS count
        FROM accounting_sales
        WHERE 1 = 1 $where
        GROUP BY COALESCE($field, 'Non renseigné')
        ORDER BY total DESC
        LIMIT $limit
    ");
    $statement->execute($params);
    $rows = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'label' => (string)$row['label'],
            'total' => (int)$row['total'],
            'count' => (int)$row['count'],
        ];
    }
    return $rows;
}

/** @return array<int,array{date:string,total:int,paid:int,pending:int}> */
function timeline(PDO $pdo, ?string $from, ?string $to): array
{
    [$where, $params] = dateFilter($from, $to);
    $byMonth = false;
    if ($from !== null && $to !== null) {
        try {
            $byMonth = (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 45;
        } catch (Exception $e) {
            $byMonth = false;
        }
    }

    $group = $byMonth ? "strftime('%Y-%m', date(sale_date))" : 'date(sale_date)';
    $statement = $pdo->prepare("
        SELECT $group AS bucket,
               SUM(amount) AS total,
               SUM(CASE WHEN lower(COALESCE(status, '')) LIKE '%pay%' THEN amount ELSE 0 END) AS paid,
               SUM(CASE WHEN lower(COALESCE(status, '')) LIKE '%attente%' THEN amount ELSE 0 END) AS pending
        FROM accounting_sales
        WHERE 1 = 1 $where
        GROUP BY bucket
        ORDER BY bucket ASC
    ");
    $statement->execute($params);

    $rows = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'date' => (string)$row['bucket'],
            'total' => (int)$row['total'],
            'paid' => (int)$row['paid'],
            'pending' => (int)$row['pending'],
        ];
    }
    return $rows;
}

/** @return array<int,array<string,mixed>> */
function recentSales(PDO $pdo, ?string $from, ?string $to, int $limit): array
{
    [$where, $params] = dateFilter($from, $to);
    $statement = $pdo->prepare("
        SELECT sale_date, source_ref, client_name, activity, details, customer_phone, amount, status
        FROM accounting_sales
        WHERE 1 = 1 $where
        ORDER BY date(sale_date) DESC, id DESC
        LIMIT $limit
    ");
    $statement->execute($params);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<int,array<string,mixed>> */
function recentExpenses(PDO $pdo, ?string $from, ?string $to, int $limit): array
{
    [$where, $params] = dateFilter($from, $to, 'expense_date');
    $statement = $pdo->prepare("
        SELECT expense_date, laundry, category, employee, details, amount, payment_method
        FROM cash_expenses
        WHERE 1 = 1 $where
        ORDER BY date(expense_date) DESC, id DESC
        LIMIT $limit
    ");
    $statement->execute($params);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<string,mixed>|null */
function lastImport(PDO $pdo): ?array
{
    $row = $pdo->query("
        SELECT file_name, inserted_rows, total_rows, completed_at, status
        FROM import_batches
        ORDER BY COALESCE(completed_at, started_at) DESC
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** @return array{0:string,1:array<int,string>} */
function dateFilter(?string $from, ?string $to, string $column = 'sale_date'): array
{
    $where = '';
    $params = [];
    if ($from !== null) {
        $where .= ' AND date(' . $column . ') >= ?';
        $params[] = $from;
    }
    if ($to !== null) {
        $where .= ' AND date(' . $column . ') <= ?';
        $params[] = $to;
    }
    return [$where, $params];
}
