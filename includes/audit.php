<?php
/**
 * Journal d'audit : trace les actions sensibles avec l'utilisateur connecté.
 * La table est créée à la demande pour rester compatible avec les anciennes bases.
 */

function mp_audit_ensure(PDO $pdo): void
{
    static $prepared = false;
    if ($prepared) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            created_at TEXT NOT NULL,
            user_id INTEGER,
            pseudo TEXT,
            action TEXT NOT NULL,
            entity TEXT NOT NULL,
            entity_id TEXT,
            details TEXT,
            ip TEXT
        )
    ");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_audit_created_at ON audit_log(created_at DESC)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_log(action)');

    $prepared = true;
}

function mp_audit_value($details): ?string
{
    if ($details === null) {
        return null;
    }
    if (is_array($details) || is_object($details)) {
        $value = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $value = (string)$details;
    }
    return $value === false ? null : mb_substr($value, 0, 4000);
}

function mp_audit(PDO $pdo, string $action, string $entity, ?string $entityId = null, $details = null): void
{
    mp_audit_ensure($pdo);

    $user = function_exists('mp_current_user') ? mp_current_user() : null;
    $userId = $user ? (int)$user['id'] : null;
    $pseudo = $user ? (string)$user['pseudo'] : 'systeme';

    if (defined('MP_AUDIT_ACTOR') && MP_AUDIT_ACTOR !== '') {
        $pseudo = (string)MP_AUDIT_ACTOR;
    }

    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';

    $stmt = $pdo->prepare("
        INSERT INTO audit_log (created_at, user_id, pseudo, action, entity, entity_id, details, ip)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        date('Y-m-d H:i:s'),
        $userId,
        mb_substr($pseudo, 0, 60),
        mb_substr($action, 0, 60),
        mb_substr($entity, 0, 60),
        $entityId !== null ? mb_substr($entityId, 0, 120) : null,
        mp_audit_value($details),
        mb_substr($ip, 0, 45),
    ]);
}
