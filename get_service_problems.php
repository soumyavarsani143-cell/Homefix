<?php
/**
 * HomeFix - Public/Authenticated Service Problems API
 * 
 * Fetches active problems belonging to active services from MySQL.
 * - Filters by service_name or service_id.
 * - Excludes inactive services and the 'test' service.
 * - Character encoding UTF-8, JSON response with HTTP cache prevention.
 * - Procedural MySQLi with prepared statements.
 */

ob_start();
require_once __DIR__ . '/db.php';
ob_end_clean();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection unavailable.']);
    exit;
}

mysqli_set_charset($conn, "utf8mb4");

$service_name = trim((string)($_GET['service_name'] ?? $_POST['service_name'] ?? ''));
$service_id = (int)($_GET['service_id'] ?? $_POST['service_id'] ?? 0);

if ($service_id > 0) {
    $sql = "SELECT sp.problem_id, sp.problem_name, sp.description, s.service_id, s.service_name
            FROM service_problems sp
            JOIN services s ON sp.service_id = s.service_id
            WHERE s.status = 'Active' 
              AND sp.status = 'Active'
              AND LOWER(TRIM(s.service_name)) != 'test'
              AND s.service_id = ?
            ORDER BY sp.problem_id ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $service_id);
} elseif ($service_name !== '') {
    $sql = "SELECT sp.problem_id, sp.problem_name, sp.description, s.service_id, s.service_name
            FROM service_problems sp
            JOIN services s ON sp.service_id = s.service_id
            WHERE s.status = 'Active' 
              AND sp.status = 'Active'
              AND LOWER(TRIM(s.service_name)) != 'test'
              AND LOWER(TRIM(s.service_name)) = LOWER(TRIM(?))
            ORDER BY sp.problem_id ASC";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "s", $service_name);
} else {
    // Return all active problems
    $sql = "SELECT sp.problem_id, sp.problem_name, sp.description, s.service_id, s.service_name
            FROM service_problems sp
            JOIN services s ON sp.service_id = s.service_id
            WHERE s.status = 'Active' 
              AND sp.status = 'Active'
              AND LOWER(TRIM(s.service_name)) != 'test'
            ORDER BY s.service_name ASC, sp.problem_id ASC";
    $stmt = mysqli_prepare($conn, $sql);
}

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to prepare query.']);
    exit;
}

mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$problems = [];
while ($row = mysqli_fetch_assoc($res)) {
    $problems[] = [
        'problem_id'   => (int)$row['problem_id'],
        'problem_name' => $row['problem_name'],
        'description'  => $row['description'],
        'service_id'   => (int)$row['service_id'],
        'service_name' => $row['service_name']
    ];
}
mysqli_stmt_close($stmt);

echo json_encode([
    'success' => true,
    'count'   => count($problems),
    'problems'=> $problems
]);
exit;
