<?php
/**
 * Ancienne copie de index.php : on centralise désormais l'interface sur index.php
 * afin d'éviter deux versions divergentes de la commande, de l'import et du tableau de bord.
 */
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: index.php' . ($query !== '' ? '?' . $query : ''), true, 302);
exit;
