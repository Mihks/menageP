<?php
require_once __DIR__ . '/includes/app_session.php';

mp_json([
    'success' => true,
    'csrf' => mp_csrf_token(),
]);
