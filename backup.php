<?php
/**
 * Sauvegarde et restauration de la base SQLite.
 * Réservé aux administrateurs : création, téléchargement, suppression et restauration.
 */
require_once __DIR__ . '/includes/app_session.php';
require_once __DIR__ . '/database/database.php';
require_once __DIR__ . '/includes/audit.php';

mp_require_admin();
mp_require_csrf();
mp_audit_ensure($pdo);

const MP_BACKUP_MAX_SIZE = 100 * 1024 * 1024;
const MP_BACKUP_MAX_FILES = 20;

$backupDir = __DIR__ . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    mp_fail('Impossible de créer le dossier de sauvegarde.', 500);
}

function mp_backup_valid_name(string $name): bool
{
    return (bool)preg_match('/^mp_backup_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{6}_[a-f0-9]{8}(?:_[a-z_]+)?\.sqlite$/', $name);
}

function mp_backup_path(string $dir, string $name): ?string
{
    if (!mp_backup_valid_name($name)) {
        return null;
    }
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    $realDir = realpath($dir);
    $realPath = realpath($path);
    if ($realDir === false || $realPath === false || dirname($realPath) !== $realDir) {
        return null;
    }
    return $realPath;
}

function mp_backup_create_file(PDO $pdo, string $target): void
{
    $sqlTarget = str_replace(['\\', "'"], ['/', "''"], $target);
    $pdo->exec("VACUUM INTO '" . $sqlTarget . "'");
}

function mp_backup_new_name(string $suffix = ''): string
{
    return 'mp_backup_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(4)) . $suffix . '.sqlite';
}

function mp_backup_list(string $dir): array
{
    $items = [];
    foreach (glob($dir . DIRECTORY_SEPARATOR . 'mp_backup_*.sqlite') ?: [] as $file) {
        $name = basename($file);
        if (!mp_backup_valid_name($name)) {
            continue;
        }
        $items[] = [
            'name' => $name,
            'size' => (int)filesize($file),
            'created_at' => date('Y-m-d H:i:s', (int)filemtime($file)),
        ];
    }
    usort($items, static function ($a, $b) {
        return strcmp($b['created_at'], $a['created_at']);
    });
    return $items;
}

function mp_backup_prune(PDO $pdo, string $dir, string $keepName): void
{
    $backups = mp_backup_list($dir);
    $removed = [];
    $kept = 0;
    foreach ($backups as $backup) {
        if ($backup['name'] === $keepName || $kept < MP_BACKUP_MAX_FILES) {
            $kept++;
            continue;
        }
        $path = mp_backup_path($dir, $backup['name']);
        if ($path !== null && @unlink($path)) {
            $removed[] = $backup['name'];
        }
    }
    if ($removed !== []) {
        mp_audit($pdo, 'backup_prune', 'database', null, ['count' => count($removed), 'files' => $removed]);
    }
}

function mp_backup_check(string $file): void
{
    $handle = fopen($file, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Impossible d’ouvrir le fichier de sauvegarde.');
    }
    $header = fread($handle, 16);
    fclose($handle);
    if ($header !== "SQLite format 3\x00") {
        throw new RuntimeException('Le fichier n’est pas une base SQLite valide.');
    }

    $check = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $result = trim((string)$check->query('PRAGMA quick_check')->fetchColumn());
    if ($result !== 'ok') {
        throw new RuntimeException('La sauvegarde est corrompue : ' . $result);
    }
    $tables = $check->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['admins', 'service', 'commande'] as $required) {
        if (!in_array($required, $tables, true)) {
            throw new RuntimeException('Cette base ne contient pas les tables de l’application.');
        }
    }
    $check = null;
}

// L'interface envoie du JSON, les formulaires du multipart : on accepte les deux.
$jsonBody = json_decode((string)file_get_contents('php://input'), true);
$input = array_merge($_GET, $_POST, is_array($jsonBody) ? $jsonBody : []);
$action = (string)($input['action'] ?? 'list');

if (in_array($action, ['create', 'delete', 'restore'], true)
    && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    mp_fail('Méthode non autorisée.', 405);
}

try {
    if ($action === 'list') {
        mp_json(['success' => true, 'backups' => mp_backup_list($backupDir)]);
    }

    if ($action === 'create') {
        $name = mp_backup_new_name();
        mp_backup_create_file($pdo, $backupDir . DIRECTORY_SEPARATOR . $name);
        mp_audit($pdo, 'backup_create', 'database', $name, ['size' => filesize($backupDir . DIRECTORY_SEPARATOR . $name)]);
        mp_backup_prune($pdo, $backupDir, $name);
        mp_json(['success' => true, 'message' => 'Sauvegarde créée avec succès.', 'backup' => $name]);
    }

    if ($action === 'download') {
        $name = (string)($input['name'] ?? '');
        $path = mp_backup_path($backupDir, $name);
        if ($path === null) {
            mp_fail('Sauvegarde introuvable.', 404);
        }
        mp_audit($pdo, 'backup_download', 'database', $name);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . (string)filesize($path));
        header('Cache-Control: no-store');
        readfile($path);
        exit;
    }

    if ($action === 'delete') {
        $name = (string)($input['name'] ?? '');
        $path = mp_backup_path($backupDir, $name);
        if ($path === null || !unlink($path)) {
            mp_fail('Sauvegarde introuvable ou impossible à supprimer.', 404);
        }
        mp_audit($pdo, 'backup_delete', 'database', $name);
        mp_json(['success' => true, 'message' => 'Sauvegarde supprimée.']);
    }

    if ($action === 'restore') {
        $source = '';
        $uploaded = false;

        $name = (string)($input['name'] ?? '');
        if ($name !== '') {
            $source = mp_backup_path($backupDir, $name);
            if ($source === null) {
                mp_fail('Sauvegarde introuvable.', 404);
            }
        } elseif (isset($_FILES['backup_file']) && is_array($_FILES['backup_file'])) {
            $file = $_FILES['backup_file'];
            if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                mp_fail('Le téléversement de la sauvegarde a échoué.');
            }
            if ((int)($file['size'] ?? 0) > MP_BACKUP_MAX_SIZE) {
                mp_fail('Le fichier est trop volumineux (100 Mo maximum).');
            }
            $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($extension, ['sqlite', 'sqlite3', 'db', 'bak'], true)) {
                mp_fail('Format accepté : .sqlite, .sqlite3, .db ou .bak.');
            }
            $source = $backupDir . DIRECTORY_SEPARATOR . 'upload_' . bin2hex(random_bytes(8)) . '.sqlite';
            if (!move_uploaded_file((string)$file['tmp_name'], $source)) {
                mp_fail('Impossible de stocker le fichier téléversé.');
            }
            $uploaded = true;
        } else {
            mp_fail('Aucune sauvegarde à restaurer.');
        }

        mp_backup_check($source);

        $databaseFile = __DIR__ . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'lavage_sqlite_fusionnee_completee.db';
        $safetyName = mp_backup_new_name('_avant_restauration');
        mp_backup_create_file($pdo, $backupDir . DIRECTORY_SEPARATOR . $safetyName);

        $pdo = null;
        clearstatcache(true, $databaseFile);
        if (!copy($source, $databaseFile)) {
            if ($uploaded && is_file($source)) {
                @unlink($source);
            }
            mp_fail('Impossible de remplacer la base de données.', 500);
        }
        foreach (['-journal', '-wal', '-shm'] as $suffix) {
            @unlink($databaseFile . $suffix);
        }
        if ($uploaded && is_file($source)) {
            @unlink($source);
        }

        $pdo = new PDO('sqlite:' . $databaseFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        mp_audit($pdo, 'backup_restore', 'database', $name !== '' ? $name : 'fichier téléversé', [
            'safety_backup' => $safetyName,
        ]);

        mp_json([
            'success' => true,
            'message' => 'Base restaurée. Une sauvegarde de sécurité a été conservée avant la restauration.',
            'safety_backup' => $safetyName,
        ]);
    }

    mp_fail('Action inconnue.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    mp_fail(mp_safe_exception($e, 'la gestion des sauvegardes'), 500, $e->getMessage());
}
