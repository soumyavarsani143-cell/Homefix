<?php
/**
 * HomeFix - Active Services API Endpoint
 * Fetches active services from `homefix_db` using procedural MySQLi.
 */

// Buffer output to prevent premature echo from db.php
ob_start();
require_once 'db.php';
ob_end_clean();

header('Content-Type: application/json; charset=UTF-8');

if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    echo json_encode([
        'success'  => false,
        'message'  => 'Database connection failed: ' . mysqli_connect_error(),
        'services' => []
    ]);
    exit;
}

$query = "SELECT service_id, service_name, description, image, status, created_at FROM services WHERE status = 'Active' ORDER BY service_id ASC";
$result = mysqli_query($conn, $query);

if (!$result) {
    http_response_code(500);
    echo json_encode([
        'success'  => false,
        'message'  => 'Failed to fetch services: ' . mysqli_error($conn),
        'services' => []
    ]);
    exit;
}

$services = [];
while ($row = mysqli_fetch_assoc($result)) {
    $services[] = [
        'service_id'   => (int)$row['service_id'],
        'service_name' => $row['service_name'],
        'description'  => $row['description'],
        'image'        => $row['image'],
        'status'       => $row['status'],
        'created_at'   => $row['created_at']
    ];
}

mysqli_free_result($result);

echo json_encode([
    'success'  => true,
    'count'    => count($services),
    'services' => $services
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
