<?php
/**
 * Point d'entrée AJAX pour l'import de fichiers (aperçu + enregistrement).
 *
 * Actions :
 *   POST action=preview  -> analyse un ou plusieurs fichiers, retourne un aperçu
 *   POST action=commit   -> enregistre les aperçus validés (tokens) en base
 *   GET  action=history  -> retourne les 20 derniers imports
 */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';
mp_require_login();

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    mp_require_csrf();
}
require __DIR__ . '/includes/import/FileParser.php';
require __DIR__ . '/includes/import/ImportMapper.php';

const IMPORT_MAX_SIZE = 20 * 1024 * 1024;
const IMPORT_PREVIEW_TTL = 3600;
const ALLOWED_EXTENSIONS = ['xlsx', 'xlsm', 'csv', 'tsv', 'xml', 'json', 'pdf', 'docx', 'txt'];
const ALLOWED_TABLES = ['accounting_sales', 'cash_expenses', 'commande', 'service'];

$action = $_POST['action'] ?? $_GET['action'] ?? 'preview';

try {
    if ($action === 'history') {
        mp_json(['success' => true, 'history' => getHistory($pdo)]);
    }

    if ($action === 'preview') {
        mp_json(previewFiles($pdo));
    }

    if ($action === 'commit') {
        mp_json(commitPreviews($pdo));
    }

    mp_fail('Action inconnue.');
} catch (Throwable $e) {
    mp_fail(mp_safe_exception($e, 'l’import de fichiers'), 500, $e->getMessage());
}

/* ---------------------------------------------------------------------- */

function previewFiles(PDO $pdo): array
{
    cleanupPreviews();

    $files = normalizeFiles($_FILES['files'] ?? null);
    if ($files === []) {
        return ['success' => false, 'message' => 'Aucun fichier reçu.'];
    }

    $profile = $_POST['profile'] ?? 'auto';
    if (!in_array($profile, ['auto', 'compta', 'commandes', 'services'], true)) {
        $profile = 'auto';
    }

    $parser = new ImportFileParser();
    $mapper = new ImportMapper($pdo);
    $previews = [];
    $errors = [];

    foreach ($files as $file) {
        $temporary = null;
        try {
            validateUpload($file);
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'menagep_import_' . bin2hex(random_bytes(8));
            if (!move_uploaded_file($file['tmp_name'], $temporary)) {
                throw new RuntimeException('Impossible de stocker le fichier téléversé.');
            }

            $parsed = $parser->parse($temporary, $file['name']);
            $mapped = $mapper->map($parsed, $profile);
            $warnings = array_merge($parsed['warnings'] ?? [], $mapped['warnings'] ?? []);
            if ($extension === 'pdf') {
                $rowCount = 0;
                foreach ($mapped['targets'] ?? [] as $mappedTarget) {
                    $rowCount += count($mappedTarget['rows'] ?? []);
                }
                if ($rowCount === 0) {
                    $warnings[] = 'PDF sans texte extractible : une reconnaissance OCR est nécessaire avant import.';
                }
            }
            $targets = publicTargets($mapped['targets']);

            $token = bin2hex(random_bytes(16));
            $_SESSION['import_previews'][$token] = [
                'file_name' => sanitizeFileName($file['name']),
                'file_type' => $extension,
                'profile' => $profile,
                'targets' => $targets,
                'summary' => $mapped['summary'],
                'warnings' => $warnings,
                'sheet_types' => $mapped['sheet_types'],
                'created_at' => time(),
            ];

            $previews[] = [
                'token' => $token,
                'file_name' => sanitizeFileName($file['name']),
                'file_type' => $extension,
                'targets' => array_map(static function ($target) {
                    return [
                        'table' => $target['table'],
                        'columns' => $target['columns'],
                        'count' => count($target['rows']),
                        'skipped' => count($target['skipped']),
                        'rows' => array_slice($target['rows'], 0, 20),
                    ];
                }, $targets),
                'summary' => $mapped['summary'],
                'warnings' => $warnings,
                'sheet_types' => $mapped['sheet_types'],
            ];
        } catch (Throwable $e) {
            $errors[] = basename($file['name']) . ' : ' . $e->getMessage();
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    return [
        'success' => $previews !== [],
        'message' => $previews !== [] ? count($previews) . ' fichier(s) analysé(s).' : 'Aucun fichier n’a pu être analysé.',
        'previews' => $previews,
        'errors' => $errors,
    ];
}

function commitPreviews(PDO $pdo): array
{
    cleanupPreviews();

    $tokens = $_POST['tokens'] ?? [];
    if (is_string($tokens)) {
        $tokens = [$tokens];
    }
    $tokens = array_values(array_unique(array_filter((array)$tokens, 'is_string')));
    if ($tokens === []) {
        return ['success' => false, 'message' => 'Aucun aperçu à enregistrer.'];
    }

    $selectedTables = $_POST['tables'] ?? null;
    $selectedTables = is_array($selectedTables) ? array_values(array_intersect($selectedTables, ALLOWED_TABLES)) : null;

    $results = [];
    $pdo->beginTransaction();

    try {
        foreach ($tokens as $token) {
            if (!isset($_SESSION['import_previews'][$token])) {
                throw new RuntimeException('Aperçu expiré ou introuvable (' . substr($token, 0, 8) . '…).');
            }
            $preview = $_SESSION['import_previews'][$token];
            $batchId = uuid();
            $insertBatch = $pdo->prepare("
                INSERT INTO import_batches
                    (id, file_name, file_type, imported_by, total_rows, status, details)
                VALUES
                    (:id, :file_name, :file_type, :imported_by, 0, 'processing', :details)
            ");
            $insertBatch->execute([
                ':id' => $batchId,
                ':file_name' => $preview['file_name'],
                ':file_type' => $preview['file_type'],
                ':imported_by' => currentUser(),
                ':details' => json_encode([
                    'profile' => $preview['profile'],
                    'sheets' => $preview['sheet_types'],
                    'summary' => $preview['summary'],
                    'warnings' => $preview['warnings'],
                ], JSON_UNESCAPED_UNICODE),
            ]);

            $inserted = 0;
            $skipped = 0;
            $errorsCount = 0;
            $total = 0;

            foreach ($preview['targets'] as $target) {
                $table = $target['table'];
                if (!in_array($table, ALLOWED_TABLES, true)) {
                    continue;
                }
                if ($selectedTables !== null && !in_array($table, $selectedTables, true)) {
                    continue;
                }
                $total += count($target['rows']);
                $skipped += count($target['skipped']);

                [$insertedCount, $failed] = insertRows($pdo, $table, $target['columns'], $target['rows'], $batchId);
                $inserted += $insertedCount;
                $errorsCount += $failed;
            }

            $pdo->prepare("
                UPDATE import_batches
                SET completed_at = datetime('now'), total_rows = :total, inserted_rows = :inserted,
                    skipped_rows = :skipped, error_rows = :errors, status = :status
                WHERE id = :id
            ")->execute([
                ':total' => $total,
                ':inserted' => $inserted,
                ':skipped' => $skipped,
                ':errors' => $errorsCount,
                ':status' => $errorsCount > 0 ? 'completed_with_errors' : 'completed',
                ':id' => $batchId,
            ]);

            unset($_SESSION['import_previews'][$token]);
            $results[] = [
                'file_name' => $preview['file_name'],
                'batch_id' => $batchId,
                'total' => $total,
                'inserted' => $inserted,
                'skipped' => $skipped,
                'errors' => $errorsCount,
            ];
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['success' => false, 'message' => 'Enregistrement annulé : ' . $e->getMessage()];
    }

    mp_audit($pdo, 'import_commit', 'import', null, [
        'files' => count($results),
        'inserted' => array_sum(array_column($results, 'inserted')),
        'batch_ids' => array_column($results, 'batch_id'),
    ]);

    return [
        'success' => true,
        'message' => 'Import terminé : ' . array_sum(array_column($results, 'inserted')) . ' ligne(s) enregistrée(s).',
        'results' => $results,
    ];
}

/**
 * @return array{0:int,1:int} [insérées, erreurs]
 */
function insertRows(PDO $pdo, string $table, array $columns, array $rows, string $batchId): array
{
    $allowedColumns = tableColumns($pdo, $table);
    $columns = array_values(array_intersect($columns, $allowedColumns));
    if ($table === 'accounting_sales' || $table === 'cash_expenses') {
        if (!in_array('batch_id', $columns, true)) {
            $columns[] = 'batch_id';
        }
    }
    if ($columns === [] || $rows === []) {
        return [0, 0];
    }

    $placeholders = array_map(static fn($column) => ':' . $column, $columns);
    $statement = $pdo->prepare(
        'INSERT OR IGNORE INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')'
    );

    $inserted = 0;
    $errors = 0;
    foreach ($rows as $row) {
        $params = [];
        foreach ($columns as $column) {
            $params[':' . $column] = $column === 'batch_id' ? $batchId : ($row[$column] ?? null);
        }
        try {
            $statement->execute($params);
            $inserted += $statement->rowCount();
        } catch (PDOException $e) {
            $errors++;
        }
    }

    return [$inserted, $errors];
}

/** @return string[] */
function tableColumns(PDO $pdo, string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $cache[$table] = [];
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')') as $column) {
            $cache[$table][] = $column['name'];
        }
    }
    return $cache[$table];
}

function getHistory(PDO $pdo): array
{
    $rows = $pdo->query('SELECT * FROM import_batches ORDER BY started_at DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['details_decoded'] = json_decode((string)$row['details'], true);
        unset($row['details']);
    }
    return $rows;
}

/** @return array<int,array> */
function normalizeFiles($files): array
{
    if (!is_array($files)) {
        return [];
    }
    if (!is_array($files['name'] ?? null)) {
        return [$files];
    }

    $result = [];
    foreach ($files['name'] as $index => $name) {
        $result[] = [
            'name' => $name,
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$index] ?? 0,
        ];
    }
    return $result;
}

function validateUpload(array $file): void
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Erreur de téléversement (code ' . $file['error'] . ').');
    }
    if (($file['size'] ?? 0) > IMPORT_MAX_SIZE) {
        throw new RuntimeException('Fichier trop volumineux (maximum 20 Mo).');
    }
    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS, true)) {
        throw new RuntimeException('Extension .' . $extension . ' non autorisée. Formats : ' . implode(', ', ALLOWED_EXTENSIONS));
    }
    if (!is_uploaded_file((string)$file['tmp_name'])) {
        throw new RuntimeException('Fichier téléversé invalide.');
    }

    // Le type déclaré par le navigateur n'est pas fiable : on vérifie les octets.
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, (string)$file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowedByExtension = [
            'xlsx' => ['application/zip', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'xlsm' => ['application/zip', 'application/octet-stream', 'application/vnd.ms-excel.sheet.macroEnabled.12'],
            'docx' => ['application/zip', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'pdf' => ['application/pdf', 'application/octet-stream'],
            'csv' => ['text/plain', 'text/csv', 'application/csv', 'application/octet-stream'],
            'tsv' => ['text/plain', 'text/tab-separated-values', 'application/octet-stream'],
            'xml' => ['text/xml', 'application/xml', 'text/plain', 'application/octet-stream'],
            'json' => ['application/json', 'text/plain', 'application/octet-stream'],
            'txt' => ['text/plain', 'application/octet-stream'],
        ];
        if ($mime !== '' && !in_array($mime, $allowedByExtension[$extension] ?? [], true)) {
            throw new RuntimeException('Le contenu du fichier ne correspond pas à l’extension .' . $extension . ' (type détecté : ' . $mime . ').');
        }
    }
}

function sanitizeFileName(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    return preg_replace('/[^\p{L}\p{N} ._\-()]/u', '_', $name) ?? 'fichier';
}

function cleanupPreviews(): void
{
    if (!isset($_SESSION['import_previews']) || !is_array($_SESSION['import_previews'])) {
        $_SESSION['import_previews'] = [];
        return;
    }
    foreach ($_SESSION['import_previews'] as $token => $preview) {
        if (($preview['created_at'] ?? 0) < time() - IMPORT_PREVIEW_TTL) {
            unset($_SESSION['import_previews'][$token]);
        }
    }
}

/** @return array<int,array> */
function publicTargets(array $targets): array
{
    $result = [];
    foreach ($targets as $table => $target) {
        unset($target['seen'], $target['seen_natural']);
        $target['table'] = $table;
        $result[] = $target;
    }
    return $result;
}

function currentUser(): string
{
    if (!empty($_SESSION['pseudo'])) {
        return (string)$_SESSION['pseudo'];
    }
    if (!empty($_SESSION['user_id'])) {
        return 'utilisateur ' . $_SESSION['user_id'];
    }
    return 'inconnu';
}

function uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}
