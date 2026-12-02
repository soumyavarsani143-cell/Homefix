<?php
/**
 * HomeFix - Provider Problem-Specific Pricing Management API
 * 
 * Allows approved service providers to manage their problem-specific offerings:
 * - List active problems matching provider's configured service categories.
 * - Add or update problem prices in `provider_services`.
 * - Toggle offering status ('Active' / 'Inactive').
 * - Strict server-side validation: approved providers only, positive decimal prices, CSRF protection.
 * - Procedural MySQLi with prepared statements.
 */

ob_start();
require_once __DIR__ . '/session_auth.php';
require_once __DIR__ . '/db.php';
ob_end_clean();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// 1. Enforce Provider Authentication
$user_session = homefix_require_role('provider');
$provider_id = (int)($_SESSION['provider_id'] ?? 0);

// Resilient fallback: If provider_id not in session, lookup by authenticated email / user_id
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
    echo json_encode(['success' => false, 'message' => 'Unauthorized: Invalid provider identifier.']);
    exit;
}

// 2. Enforce Approved Provider Status (Pending, Blocked, or Rejected cannot manage bookable offerings)
$p_stmt = mysqli_prepare($conn, "SELECT provider_id, name, status, bio FROM providers WHERE provider_id = ? LIMIT 1");
mysqli_stmt_bind_param($p_stmt, "i", $provider_id);
mysqli_stmt_execute($p_stmt);
$p_res = mysqli_stmt_get_result($p_stmt);
$provider = $p_res ? mysqli_fetch_assoc($p_res) : null;
mysqli_stmt_close($p_stmt);

if (!$provider) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Provider record not found.']);
    exit;
}

if ($provider['status'] !== 'Approved') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Access Denied: Only approved providers can configure problem pricing. Your account status is: ' . $provider['status']
    ]);
    exit;
}

// Extract provider's configured categories from bio
$bio = json_decode($provider['bio'] ?? '{}', true) ?: [];
$raw_services = $bio['services'] ?? [];
if (!is_array($raw_services)) $raw_services = [$raw_services];
$raw_cats = $bio['service_categories'] ?? [];
if (!is_array($raw_cats)) $raw_cats = [$raw_cats];
$provider_categories = array_values(array_unique(array_filter(array_merge($raw_services, $raw_cats))));

// 3. Handle GET Request: Fetch available problems & current configured prices
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (empty($provider_categories)) {
        echo json_encode([
            'success'   => true,
            'categories'=> [],
            'offerings' => [],
            'message'   => 'No service categories selected yet. Please configure your categories in My Services.'
        ]);
        exit;
    }

    // Build parameter placeholders for categories
    $placeholders = implode(',', array_fill(0, count($provider_categories), '?'));
    $types = str_repeat('s', count($provider_categories));

    // Fetch active problems matching provider's categories (excluding 'test')
    $prob_sql = "SELECT sp.problem_id, sp.problem_name, sp.description, s.service_id, s.service_name,
                        ps.provider_service_id, ps.price, ps.status as offering_status
                 FROM service_problems sp
                 JOIN services s ON sp.service_id = s.service_id
                 LEFT JOIN provider_services ps ON sp.problem_id = ps.problem_id AND ps.provider_id = ?
                 WHERE s.status = 'Active' 
                   AND sp.status = 'Active'
                   AND LOWER(TRIM(s.service_name)) != 'test'
                   AND s.service_name IN ($placeholders)
                 ORDER BY s.service_name ASC, sp.problem_name ASC";

    $stmt = mysqli_prepare($conn, $prob_sql);
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database error preparing problems query.']);
        exit;
    }

    $params = array_merge([$provider_id], $provider_categories);
    $bind_types = 'i' . $types;
    mysqli_stmt_bind_param($stmt, $bind_types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $offerings_by_service = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $sname = $row['service_name'];
        if (!isset($offerings_by_service[$sname])) {
            $offerings_by_service[$sname] = [
                'service_id'   => (int)$row['service_id'],
                'service_name' => $sname,
                'problems'     => []
            ];
        }

        $offerings_by_service[$sname]['problems'][] = [
            'problem_id'         => (int)$row['problem_id'],
            'problem_name'       => $row['problem_name'],
            'description'        => $row['description'],
            'provider_service_id'=> $row['provider_service_id'] ? (int)$row['provider_service_id'] : null,
            'price'              => $row['price'] !== null ? (float)$row['price'] : null,
            'offering_status'    => $row['offering_status'] ?? 'Not Configured',
            'is_configured'      => ($row['provider_service_id'] !== null)
        ];
    }
    mysqli_stmt_close($stmt);

    echo json_encode([
        'success'   => true,
        'categories'=> array_values($offerings_by_service)
    ]);
    exit;
}

// 4. Handle POST Request: Add, update or toggle problem pricing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw_input = file_get_contents('php://input');
    $json_data = json_decode($raw_input, true) ?: [];

    $csrf_token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($json_data['csrf_token'] ?? null);
    if (!homefix_verify_csrf_token($csrf_token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired CSRF security token.']);
        exit;
    }

    $action = $_POST['action'] ?? ($json_data['action'] ?? 'save');
    $problem_id = (int)($_POST['problem_id'] ?? ($json_data['problem_id'] ?? 0));

    if ($problem_id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid service problem identifier.']);
        exit;
    }

    // Verify problem exists, is active, belongs to active service not 'test', and matches provider's categories
    $check_prob_sql = "SELECT sp.problem_id, sp.problem_name, s.service_name 
                       FROM service_problems sp
                       JOIN services s ON sp.service_id = s.service_id
                       WHERE sp.problem_id = ? AND sp.status = 'Active' AND s.status = 'Active' AND LOWER(TRIM(s.service_name)) != 'test'
                       LIMIT 1";
    $c_stmt = mysqli_prepare($conn, $check_prob_sql);
    mysqli_stmt_bind_param($c_stmt, "i", $problem_id);
    mysqli_stmt_execute($c_stmt);
    $c_res = mysqli_stmt_get_result($c_stmt);
    $prob_info = $c_res ? mysqli_fetch_assoc($c_res) : null;
    mysqli_stmt_close($c_stmt);

    if (!$prob_info) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Service problem not found or not active.']);
        exit;
    }

    // Ensure problem's service category is offered by this provider
    $service_category = $prob_info['service_name'];
    $category_match = false;
    foreach ($provider_categories as $pc) {
        if (strcasecmp($pc, $service_category) === 0) {
            $category_match = true;
            break;
        }
    }

    if (!$category_match) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => "You do not offer '$service_category'. Enable this service in My Services first."
        ]);
        exit;
    }

    if ($action === 'save') {
        $price_input = $_POST['price'] ?? ($json_data['price'] ?? null);
        $status_input = $_POST['status'] ?? ($json_data['status'] ?? 'Active');

        if (!is_numeric($price_input) || (float)$price_input <= 0 || (float)$price_input > 100000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Please enter a valid price greater than ₹0 (max ₹1,00,000).']);
            exit;
        }

        $price = round((float)$price_input, 2);
        $status = in_array($status_input, ['Active', 'Inactive'], true) ? $status_input : 'Active';

        // Proper Transaction Management: Begin, check FOR UPDATE, commit, rollback on exception
        mysqli_begin_transaction($conn);
        try {
            // Check if provider already has this offering configured (FOR UPDATE to prevent race conditions)
            $existing_stmt = mysqli_prepare($conn, "SELECT provider_service_id FROM provider_services WHERE provider_id = ? AND problem_id = ? FOR UPDATE");
            if (!$existing_stmt) {
                throw new Exception("Prepare existing check failed: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($existing_stmt, "ii", $provider_id, $problem_id);
            mysqli_stmt_execute($existing_stmt);
            $ex_res = mysqli_stmt_get_result($existing_stmt);
            $existing_row = $ex_res ? mysqli_fetch_assoc($ex_res) : null;
            mysqli_stmt_close($existing_stmt);

            if ($existing_row) {
                // Update existing offering
                $up_stmt = mysqli_prepare($conn, "UPDATE provider_services SET price = ?, status = ? WHERE provider_id = ? AND problem_id = ?");
                if (!$up_stmt) {
                    throw new Exception("Prepare update statement failed: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($up_stmt, "dsii", $price, $status, $provider_id, $problem_id);
                if (!mysqli_stmt_execute($up_stmt)) {
                    $err = mysqli_stmt_error($up_stmt);
                    mysqli_stmt_close($up_stmt);
                    throw new Exception("Failed to execute update: " . $err);
                }
                mysqli_stmt_close($up_stmt);
                mysqli_commit($conn);

                if (ob_get_length()) ob_clean();
                echo json_encode([
                    'success' => true,
                    'message' => "Updated price for '{$prob_info['problem_name']}' to ₹" . number_format($price, 2),
                    'price'   => $price,
                    'status'  => $status
                ]);
                exit;
            } else {
                // Insert new offering
                $ins_stmt = mysqli_prepare($conn, "INSERT INTO provider_services (provider_id, problem_id, price, status) VALUES (?, ?, ?, ?)");
                if (!$ins_stmt) {
                    throw new Exception("Prepare insert statement failed: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($ins_stmt, "iids", $provider_id, $problem_id, $price, $status);
                if (!mysqli_stmt_execute($ins_stmt)) {
                    $err = mysqli_stmt_error($ins_stmt);
                    mysqli_stmt_close($ins_stmt);
                    throw new Exception("Failed to execute insert: " . $err);
                }
                $new_id = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($ins_stmt);
                mysqli_commit($conn);

                if (ob_get_length()) ob_clean();
                echo json_encode([
                    'success'            => true,
                    'message'            => "Configured price for '{$prob_info['problem_name']}' at ₹" . number_format($price, 2),
                    'provider_service_id'=> $new_id,
                    'price'              => $price,
                    'status'             => $status
                ]);
                exit;
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            error_log("HomeFix Pricing Save Error: " . $e->getMessage());
            http_response_code(500);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database error while saving offering price.']);
            exit;
        }
    } elseif ($action === 'toggle_status') {
        $status_input = $_POST['status'] ?? ($json_data['status'] ?? null);
        $new_status = ($status_input === 'Active') ? 'Active' : 'Inactive';

        mysqli_begin_transaction($conn);
        try {
            $tog_stmt = mysqli_prepare($conn, "UPDATE provider_services SET status = ? WHERE provider_id = ? AND problem_id = ?");
            if (!$tog_stmt) {
                throw new Exception("Prepare status update failed: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($tog_stmt, "sii", $new_status, $provider_id, $problem_id);
            if (!mysqli_stmt_execute($tog_stmt)) {
                $err = mysqli_stmt_error($tog_stmt);
                mysqli_stmt_close($tog_stmt);
                throw new Exception("Failed to change offering status: " . $err);
            }
            mysqli_stmt_close($tog_stmt);
            mysqli_commit($conn);

            if (ob_get_length()) ob_clean();
            echo json_encode([
                'success' => true,
                'message' => "Offering status changed to $new_status",
                'status'  => $new_status
            ]);
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            error_log("HomeFix Pricing Toggle Error: " . $e->getMessage());
            http_response_code(500);
            if (ob_get_length()) ob_clean();
            echo json_encode(['success' => false, 'message' => 'Database error while changing offering status.']);
            exit;
        }
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unsupported action requested.']);
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Method Not Allowed.']);
exit;
