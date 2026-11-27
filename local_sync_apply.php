<?php
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_sync_or_admin();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    mp_fail('Données JSON invalides.');
}

$tables = [
    'commande' => 'commandes',
    'service' => 'services',
];
$allowedColumns = [];
foreach (array_keys($tables) as $table) {
    $allowedColumns[$table] = mp_table_columns($pdo, $table);
}

$counts = ['commande' => 0, 'service' => 0];

try {
    $pdo->beginTransaction();

    foreach ($tables as $table => $payloadKey) {
        $rows = $data[$payloadKey] ?? [];
        if (!is_array($rows)) {
            continue;
        }

        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id'])) {
                continue;
            }

            $safe = mp_safe_row($row, $allowedColumns[$table]);
            if ($safe === []) {
                continue;
            }

            $check = $pdo->prepare('SELECT updated_at FROM "' . $table . '" WHERE id = ?');
            $check->execute([$safe['id']]);
            $existing = $check->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                $columns = array_keys($safe);
                $placeholders = [];
                foreach ($columns as $column) {
                    $placeholders[] = ':' . $column;
                }
                $sql = 'INSERT INTO "' . $table . '" (' . mp_quote_cols($columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
                $pdo->prepare($sql)->execute($safe);
                $counts[$table]++;
                continue;
            }

            $incomingDate = (string)($safe['updated_at'] ?? '');
            $existingDate = (string)($existing['updated_at'] ?? '');
            if ($incomingDate === '' || strtotime($incomingDate) <= strtotime($existingDate)) {
                continue;
            }

            $updateColumns = array_values(array_diff(array_keys($safe), ['id']));
            if ($updateColumns === []) {
                continue;
            }
            $sets = [];
            foreach ($updateColumns as $column) {
                $sets[] = '"' . $column . '" = :' . $column;
            }
            $sql = 'UPDATE "' . $table . '" SET ' . implode(', ', $sets) . ' WHERE id = :id';
            $pdo->prepare($sql)->execute($safe);
            $counts[$table]++;
        }
    }

    $pdo->commit();
    mp_audit($pdo, 'sync_apply', 'synchronisation', null, ['counts' => $counts]);
    mp_json(['success' => true, 'counts' => $counts]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    mp_fail(mp_safe_exception($e, 'l’application de la synchronisation'), 500, $e->getMessage());
}
