<?php
require_once __DIR__ . '/bi_auth.php';
require_once __DIR__ . '/BIEngine.php';

$conn = bi_require_access();

security_json([
    'success' => true,
    'datasets' => BIEngine::datasets($conn)
]);
