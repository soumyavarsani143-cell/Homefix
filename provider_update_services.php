<?php
/**
 * HomeFix - Service Provider Services Update Endpoint
 * 
 * Safely manages service assignments for the authenticated provider.
 * Validates submitted services against active categories in `services` table.
 * Preserves existing service assignments and specializations.
 * Deduplicates parent category mappings.
 * Procedural MySQLi with prepared statements only. Never uses PDO.
 */

// 1. Enforce POST Request Only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed: Only POST requests are accepted.'
    ]);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');

// 2. Buffer output to safely load session and database connection
ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

// 3. Enforce Provider Authentication & Identity Resolution
$user_session = homefix_require_role('provider');
$provider_id = (int)($_SESSION['provider_id'] ?? 0);

// Resilient fallback: If provider_id not in session, lookup by authenticated email / user_id from server session ONLY
if ($provider_id <= 0) {
    $auth_email = $user_session['email'] ?? ($_SESSION['user_email'] ?? '');
    $auth_uid = (int)($user_session['user_id'] ?? ($_SESSION['user_id'] ?? 0));
    if ($auth_email !== '' || $auth_uid > 0) {
        $p_lookup = mysqli_prepare($conn, "
            SELECT p.provider_id, p.status 
            FROM providers p 
            JOIN users u ON LOWER(TRIM(u.email)) = LOWER(TRIM(p.email)) 
            WHERE (LOWER(TRIM(u.email)) = LOWER(TRIM(?)) OR u.user_id = ?) AND u.role = 'provider'
            LIMIT 1
        ");
        if ($p_lookup) {
            mysqli_stmt_bind_param($p_lookup, "si", $auth_email, $auth_uid);
            mysqli_stmt_execute($p_lookup);
            $l_res = mysqli_stmt_get_result($p_lookup);
            if ($l_row = mysqli_fetch_assoc($l_res)) {
                $provider_id = (int)$l_row['provider_id'];
                $_SESSION['provider_id'] = $provider_id;
                $_SESSION['provider_status'] = $l_row['status'];
            }
            mysqli_stmt_close($p_lookup);
        }
    }
}

if ($provider_id <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Invalid provider identifier or unmapped account.']);
    exit;
}

// 4. Extract Submitted Data (Supports both FormData and JSON)
$raw_input = file_get_contents('php://input');
$json_data = json_decode($raw_input, true);

$csrf_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
$services_input = $_POST['services'] ?? ($json_data['services'] ?? []);

// 5. Verify CSRF Token
if (!homefix_verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed: Invalid or expired CSRF token.']);
    exit;
}

// 6. Fetch Active Services from MySQL
$active_services_res = mysqli_query($conn, "SELECT service_id, service_name FROM services WHERE status = 'Active'");
$valid_active_names = [];
$active_map_lower = [];

while ($srow = mysqli_fetch_assoc($active_services_res)) {
    $canonical = $srow['service_name'];
    $valid_active_names[] = $canonical;
    $active_map_lower[strtolower($canonical)] = $canonical;
}

// 7. Parse and Validate Submitted Services
$submitted_array = is_array($services_input) ? $services_input : explode(',', (string)$services_input);
$selected_parent_categories = [];

foreach ($submitted_array as $srv) {
    $srv_trim = trim((string)$srv);
    $srv_lower = strtolower($srv_trim);
    if (isset($active_map_lower[$srv_lower])) {
        $selected_parent_categories[] = $active_map_lower[$srv_lower];
    }
}

// Deduplicate parent categories
$selected_parent_categories = array_values(array_unique($selected_parent_categories));

if (empty($selected_parent_categories)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select at least one active service category.']);
    exit;
}

// 8. Fetch Current Provider Bio to Preserve Existing Specializations & Validate Account Status
$bio_query = "SELECT provider_id, name, status, bio FROM providers WHERE provider_id = ? LIMIT 1";
$bio_stmt = mysqli_prepare($conn, $bio_query);
if (!$bio_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Query preparation failed.']);
    exit;
}
mysqli_stmt_bind_param($bio_stmt, "i", $provider_id);
mysqli_stmt_execute($bio_stmt);
$bio_res = mysqli_stmt_get_result($bio_stmt);
$prov_row = $bio_res ? mysqli_fetch_assoc($bio_res) : null;
mysqli_stmt_close($bio_stmt);

if (!$prov_row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Provider record not found.']);
    exit;
}

if ($prov_row['status'] === 'Blocked' || $prov_row['status'] === 'Rejected') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Access Denied: Your provider account status is ' . $prov_row['status'] . '.'
    ]);
    exit;
}

$current_bio = json_decode($prov_row['bio'] ?? '{}', true) ?: [];

// Preserve problem specializations
$existing_specializations = $current_bio['problem_specializations'] ?? [];
if (!is_array($existing_specializations)) {
    $existing_specializations = [];
}

// Update bio structures
$current_bio['service_categories'] = $selected_parent_categories;
$current_bio['services'] = array_values(array_unique(array_merge($selected_parent_categories, $existing_specializations)));

$updated_bio_json = json_encode($current_bio, JSON_UNESCAPED_UNICODE);

// 9. Update Database using Prepared Statements
$update_sql = "UPDATE providers SET bio = ? WHERE provider_id = ?";
$update_stmt = mysqli_prepare($conn, $update_sql);
if (!$update_stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: Statement preparation failed.']);
    exit;
}

mysqli_stmt_bind_param($update_stmt, "si", $updated_bio_json, $provider_id);

if (!mysqli_stmt_execute($update_stmt)) {
    $err = mysqli_stmt_error($update_stmt);
    mysqli_stmt_close($update_stmt);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update services: ' . $err]);
    exit;
}

mysqli_stmt_close($update_stmt);

echo json_encode([
    'success'            => true,
    'message'            => 'Service assignments updated successfully!',
    'service_categories' => $selected_parent_categories,
    'services'           => $current_bio['services']
]);
exit;
