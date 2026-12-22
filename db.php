<?php
// db.php — connection factory and shared helpers
// Compatible with PHP 5.2.9 (XAMPP 1.7.1)
// Uses procedural mysqli for reliable error reporting

require_once dirname(__FILE__) . '/config.php';

$GLOBALS['_db_conn'] = null;

function db_connect() {
    if ($GLOBALS['_db_conn'] !== null) {
        return $GLOBALS['_db_conn'];
    }

    $conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

    if (!$conn) {
        $errno = mysqli_connect_errno();
        $error = mysqli_connect_error();

        if ($error === null || $error === '') {
            $hints = array(
                2002 => 'MySQL server is not running. Start it in XAMPP Control Panel.',
                2003 => 'Cannot reach MySQL host.',
                1045 => 'Access denied — check DB_USER / DB_PASS in config.php.',
                1049 => 'Database "' . DB_NAME . '" does not exist.',
                1044 => 'User has no permission to use database "' . DB_NAME . '".',
            );
            $error = isset($hints[$errno])
                ? $hints[$errno]
                : 'Unknown DB error (errno ' . $errno . ')';
        }

        throw new Exception('DB connect failed: ' . $error . ' (errno ' . $errno . ')');
    }

    @mysqli_query($conn, "SET time_zone = '+08:00'");

    $GLOBALS['_db_conn'] = $conn;
    return $conn;
}

function send_json($data, $code = 200) {
    $reasons = array(
        200 => 'OK',
        400 => 'Bad Request',
        404 => 'Not Found',
        500 => 'Internal Server Error'
    );
    $reason = isset($reasons[$code]) ? $reasons[$code] : 'Error';

    header('HTTP/1.1 ' . $code . ' ' . $reason);
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    echo json_encode($data);
    exit;
}

function to_sec($hhmmss) {
    $parts = explode(':', $hhmmss);
    $h = (int)$parts[0];
    $m = isset($parts[1]) ? (int)$parts[1] : 0;
    $s = isset($parts[2]) ? (int)$parts[2] : 0;
    return $h * 3600 + $m * 60 + $s;
}

function compare_by_time($a, $b) {
    return strcmp($a['time_dtr'], $b['time_dtr']);
}

function pair_day($punches) {
    usort($punches, 'compare_by_time');

    $first_in = null;
    $last_out = null;

    $n = count($punches);
    for ($i = 0; $i < $n; $i++) {
        if ((int)$punches[$i]['in_out_remarks'] === 1) {
            $first_in = $punches[$i]['time_dtr'];
            break;
        }
    }
    for ($i = $n - 1; $i >= 0; $i--) {
        if ((int)$punches[$i]['in_out_remarks'] === 0) {
            $last_out = $punches[$i]['time_dtr'];
            break;
        }
    }

    $hours = 0;
    if ($first_in !== null && $last_out !== null) {
        $in_sec  = to_sec($first_in);
        $out_sec = to_sec($last_out);
        if ($out_sec > $in_sec) {
            $hours = round(($out_sec - $in_sec) / 3600 * 100) / 100;
        }
    }

    return array(
        'in'    => $first_in,
        'out'   => $last_out,
        'hours' => $hours
    );
}