<?php
/**
 * Configuration de la synchronisation.
 * Le secret n'est plus écrit dans le code : variable d'environnement MP_SYNC_TOKEN
 * ou fichier local config_sync.local.php (non versionné).
 */

$localConfig = __DIR__ . '/config_sync.local.php';
$syncToken = getenv('MP_SYNC_TOKEN');

if ((!$syncToken || $syncToken === false) && is_file($localConfig)) {
    $localValues = require $localConfig;
    if (is_array($localValues) && isset($localValues['token'])) {
        $syncToken = (string)$localValues['token'];
    }
}

if (!defined('SYNC_SERVER_URL')) {
    $remote = getenv('MP_SYNC_SERVER_URL');
    define('SYNC_SERVER_URL', ($remote && $remote !== false)
        ? $remote
        : 'https://www.menagepropre.net/mp/receive_db.php');
}

if (!defined('SYNC_TOKEN')) {
    define('SYNC_TOKEN', (string)($syncToken ?: ''));
}

if (!defined('SYNC_TABLES')) {
    define('SYNC_TABLES', ['service', 'commande']);
}
