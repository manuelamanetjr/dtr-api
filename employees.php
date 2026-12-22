<?php
// employees.php — GET /employees
require_once dirname(__FILE__) . '/db.php';

try {
    $conn = db_connect();

    $sql = "SELECT employee_number, first, last, mi
            FROM " . TBL_EMPLOYEES . "
            ORDER BY last ASC, first ASC";

    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception('Query failed: ' . $conn->error);
    }

    $employees = array();
    while ($row = $result->fetch_assoc()) {
        $employees[] = array(
            'employee_number' => $row['employee_number'],
            'first'           => $row['first'],
            'last'            => $row['last'],
            'mi'              => $row['mi']
        );
    }
    $result->free();

    send_json($employees);

} catch (Exception $e) {
    send_json(array('error' => $e->getMessage()), 500);
}