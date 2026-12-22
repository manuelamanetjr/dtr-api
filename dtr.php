<?php
// dtr.php — GET /dtr
// Modes: week | month | range
// Weekly starts Monday (matches the Node.js backend after the recent change)

require_once dirname(__FILE__) . '/db.php';

try {
    $conn = db_connect();

    $mode            = isset($_GET['mode']) ? $_GET['mode'] : '';
    $employee_number = isset($_GET['employee_number']) ? $_GET['employee_number'] : '';

    if ($employee_number === '') {
        send_json(array('error' => 'employee_number is required'), 400);
    }

    $startYmd = '';
    $endYmd   = '';

    // ── WEEK mode (Mon–Sun) ─────────────────────────────
    if ($mode === 'week') {
        $date = (isset($_GET['date']) && $_GET['date'] !== '') ? $_GET['date'] : date('Y-m-d');
        $ts = strtotime($date);
        if ($ts === false) {
            send_json(array('error' => 'Invalid date'), 400);
        }
        // date('w') returns 0=Sun, 1=Mon, ..., 6=Sat
        $dow = (int)date('w', $ts);
        // Days to subtract to reach Monday
        $daysToMonday = ($dow + 6) % 7;

        $startTs = strtotime('-' . $daysToMonday . ' days', $ts);
        $endTs   = strtotime('+6 days', $startTs);   // Sunday

        $startYmd = date('Y-m-d', $startTs);
        $endYmd   = date('Y-m-d', $endTs);

    // ── MONTH mode ──────────────────────────────────────
    } elseif ($mode === 'month') {
        $year  = isset($_GET['year'])  ? (int)$_GET['year']  : 0;
        $month = isset($_GET['month']) ? (int)$_GET['month'] : 0;
        if ($year <= 0 || $month <= 0) {
            send_json(array('error' => 'year and month required for mode=month'), 400);
        }
        $startYmd = sprintf('%04d-%02d-01', $year, $month);
        // Last day of $month — day 0 of next month
        $endTs    = mktime(0, 0, 0, $month + 1, 0, $year);
        $endYmd   = date('Y-m-d', $endTs);

    // ── RANGE mode ──────────────────────────────────────
    } elseif ($mode === 'range') {
        $start = isset($_GET['start']) ? $_GET['start'] : '';
        $end   = isset($_GET['end'])   ? $_GET['end']   : '';

        if ($start === '' || $end === '') {
            send_json(array('error' => 'start and end required for mode=range'), 400);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            send_json(array('error' => 'start and end must be YYYY-MM-DD'), 400);
        }
        if ($start > $end) {
            send_json(array('error' => 'start must be before or equal to end'), 400);
        }
        $startTs = strtotime($start);
        $endTs   = strtotime($end);
        $diff    = (int)(($endTs - $startTs) / 86400) + 1;
        if ($diff > 731) {
            send_json(array('error' => 'range too large (max 731 days)'), 400);
        }
        $startYmd = $start;
        $endYmd   = $end;

    } else {
        send_json(array('error' => 'mode must be week, month, or range'), 400);
    }

    // ── Fetch punches ───────────────────────────────────
    // Escape employee_number to prevent injection
    $empno_esc = $conn->real_escape_string($employee_number);

    $sql = "SELECT date_dtr, time_dtr, in_out_remarks
            FROM " . TBL_DTR . "
            WHERE employee_number = '" . $empno_esc . "'
              AND date_dtr BETWEEN '" . $startYmd . "' AND '" . $endYmd . "'
            ORDER BY date_dtr ASC, time_dtr ASC";

    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception('Query failed: ' . $conn->error);
    }

    // Group by date
    $byDate = array();
    while ($row = $result->fetch_assoc()) {
        // date_dtr is a DATE column → returns 'YYYY-MM-DD' string
        $d = substr($row['date_dtr'], 0, 10);
        if (!isset($byDate[$d])) {
            $byDate[$d] = array();
        }
        $byDate[$d][] = $row;
    }
    $result->free();

    // ── Build days array for every day in range ─────────
    $days     = array();
    $total    = 0;
    $startTs2 = strtotime($startYmd);
    $endTs2   = strtotime($endYmd);
    $cursor   = $startTs2;

    while ($cursor <= $endTs2) {
        $d = date('Y-m-d', $cursor);
        $punches = isset($byDate[$d]) ? $byDate[$d] : array();

        if (count($punches) === 0) {
            $days[] = array(
                'date'  => $d,
                'in'    => null,
                'out'   => null,
                'hours' => 0
            );
        } else {
            $paired = pair_day($punches);
            $days[] = array(
                'date'  => $d,
                'in'    => $paired['in'],
                'out'   => $paired['out'],
                'hours' => $paired['hours']
            );
            $total += $paired['hours'];
        }

        $cursor = strtotime('+1 day', $cursor);
    }

    // ── Send response (matches the Node.js shape) ───────
    send_json(array(
        'employee_number' => $employee_number,
        'range' => array(
            'start' => $startYmd,
            'end'   => $endYmd
        ),
        'days'        => $days,
        'total_hours' => round($total * 100) / 100
    ));

} catch (Exception $e) {
    send_json(array('error' => $e->getMessage()), 500);
}