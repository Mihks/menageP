<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/config_sync.php';
mp_require_admin();
mp_require_csrf();

$tables = array_values(array_filter(SYNC_TABLES, static function ($table) {
    return is_string($table) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table);
}));
$remoteDbUrl = SYNC_SERVER_URL;

function getLastSync(PDO $pdo): string
{
    $row = $pdo->query('SELECT last_sync FROM sync_meta WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return $row ? (string)$row['last_sync'] : '2000-01-01 00:00:00';
}

function updateLastSync(PDO $pdo): void
{
    $pdo->prepare('UPDATE sync_meta SET last_sync = ? WHERE id = 1')
        ->execute([date('Y-m-d H:i:s')]);
}

function getModifiedRows(PDO $pdo, string $table, string $lastSync): array
{
    $stmt = $pdo->prepare('SELECT * FROM "' . $table . '" WHERE updated_at > ? AND deleted_at IS NULL');
    $stmt->execute([$lastSync]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function sendToRemote(string $table, array $rows, string $remoteUrl, string $lastSync): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('L’extension cURL est nécessaire pour la synchronisation.');
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $remoteUrl,
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'X-Sync-Token: ' . SYNC_TOKEN,
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => http_build_query([
            'table' => $table,
            'rows' => json_encode($rows, JSON_UNESCAPED_UNICODE),
            'last_sync' => $lastSync,
        ]),
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $error !== '' || $status >= 400) {
        throw new RuntimeException('Échec de la synchronisation distante (' . $status . ') : ' . $error);
    }

    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : [];
}

function mergeRemoteData(PDO $pdo, string $table, array $rows): int
{
    $allowed = mp_table_columns($pdo, $table);
    $merged = 0;

    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['id'])) {
            continue;
        }
        $safe = mp_safe_row($row, $allowed);
        if ($safe === []) {
            continue;
        }

        $check = $pdo->prepare('SELECT updated_at FROM "' . $table . '" WHERE id = ?');
        $check->execute([$safe['id']]);
        $local = $check->fetch(PDO::FETCH_ASSOC);

        if ($local) {
            if (strtotime((string)($safe['updated_at'] ?? '')) <= strtotime((string)($local['updated_at'] ?? ''))) {
                continue;
            }
            $columns = array_values(array_diff(array_keys($safe), ['id']));
            if ($columns === []) {
                continue;
            }
            $sets = [];
            foreach ($columns as $column) {
                $sets[] = '"' . $column . '" = :' . $column;
            }
            $pdo->prepare('UPDATE "' . $table . '" SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($safe);
        } else {
            $columns = array_keys($safe);
            $placeholders = [];
            foreach ($columns as $column) {
                $placeholders[] = ':' . $column;
            }
            $pdo->prepare('INSERT INTO "' . $table . '" (' . mp_quote_cols($columns) . ') VALUES (' . implode(', ', $placeholders) . ')')->execute($safe);
        }
        $merged++;
    }

    return $merged;
}

try {
    $lastSync = getLastSync($pdo);
    $results = [];

    foreach ($tables as $table) {
        $modifiedRows = getModifiedRows($pdo, $table, $lastSync);
        $response = sendToRemote($table, $modifiedRows, $remoteDbUrl, $lastSync);

        $received = $response['rows'] ?? [];
        $merged = is_array($received) ? mergeRemoteData($pdo, $table, $received) : 0;
        $results[$table] = [
            'sent' => count($modifiedRows),
            'received' => $merged,
        ];
    }

    updateLastSync($pdo);
    mp_audit($pdo, 'sync', 'synchronisation', null, ['results' => $results]);

    mp_json([
        'success' => true,
        'message' => 'Synchronisation terminée',
        'results' => $results,
    ]);
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'la synchronisation'), 500, $e->getMessage());
}
