<?php
require_once __DIR__ . '/../../security.php';

security_require_login_json();
security_require_post_json();
security_touch_session_activity();

security_json([
    'success' => true,
    'timeout_seconds' => security_session_idle_timeout_seconds(),
    'touched_at' => date('c'),
]);
