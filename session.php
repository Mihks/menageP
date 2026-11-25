<?php
require_once __DIR__ . '/includes/app_session.php';

$user = mp_current_user();
if ($user === null) {
    mp_json([
        'success' => false,
        'message' => 'Vous n\'avez pas accès aux données, veuillez actualiser la page.',
    ], 401);
}

mp_json([
    'success' => true,
    'session' => $user,
]);
