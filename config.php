<?php
// config.php — edit these values for your environment
// Defaults match XAMPP 1.7.1's bundled MySQL 5.1.33

// ── Database credentials ─────────────────────────────────
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_USER', 'root');
define('DB_PASS', '');                 // XAMPP MySQL root usually has no password
define('DB_NAME', 'readreplica');      // ← change to your DB name

// ── Table names ──────────────────────────────────────────
// Adjust if your schema uses different names
define('TBL_EMPLOYEES', 'tbl_employee');
define('TBL_DTR',       'tbl_in_dtr');

// ── Timezone ─────────────────────────────────────────────
// Matches the +08:00 setting from the Node.js backend
date_default_timezone_set('Asia/Manila');