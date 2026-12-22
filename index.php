<?php
// index.php — front controller
require_once dirname(__FILE__) . '/db.php';

// ── CORS preflight (mobile app doesn't send OPTIONS, but be safe)
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('HTTP/1.1 200 OK');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    exit;
}

// ── Determine route ──────────────────────────────────────
// Primary: ?route=  (set by .htaccess)
// Fallback: PATH_INFO  (works if .htaccess isn't active)
if (isset($_GET['route'])) {
    $route = trim($_GET['route'], '/');
} elseif (isset($_SERVER['PATH_INFO'])) {
    $route = trim($_SERVER['PATH_INFO'], '/');
} else {
    $route = '';
}

// ── Dispatch ─────────────────────────────────────────────
if ($route === '' || $route === 'health') {
    // Health check — useful to verify Apache + PHP + DB are wired up
    send_json(array(
        'status'      => 'ok',
        'time'        => date('Y-m-d H:i:s'),
        'php_version' => phpversion()
    ));
} elseif ($route === 'employees') {
    require dirname(__FILE__) . '/employees.php';
} elseif ($route === 'dtr') {
    require dirname(__FILE__) . '/dtr.php';
} else {
    send_json(array('error' => 'Not found: ' . $route), 404);
}