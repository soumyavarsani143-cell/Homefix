<?php
/**
 * HomeFix - Get Matching Providers API
 * 
 * Returns approved providers with genuine, active priced offerings for a selected problem.
 * - Queries MySQL `provider_services`, `providers`, `service_problems`, `services`.
 * - Validates provider approval, active problem offering, and category eligibility.
 * - Integrates dynamic MySQL ratings engine via review_helpers.php.
 * - Displays "Not yet rated" when 0 published reviews exist.
 * - Sanitizes all output: zero password or document exposure.
 * - Procedural MySQLi with prepared statements.
 */

// Start output buffering immediately to prevent any notice/warning from leaking into JSON response
ob_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/review_helpers.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    if (!$conn || mysqli_connect_errno()) {
        throw new Exception("Database connection unavailable.");
    }

    mysqli_set_charset($conn, "utf8mb4");

    $problem_id = (int)($_GET['problem_id'] ?? $_POST['problem_id'] ?? 0);
    $problem_name = trim((string)($_GET['problem_name'] ?? $_POST['problem_name'] ?? ''));
    $service_name = trim((string)($_GET['service_name'] ?? $_POST['service_name'] ?? ''));

    // If problem_id is not provided directly, resolve it from problem_name + service_name
    if ($problem_id <= 0 && $problem_name !== '') {
        if ($service_name !== '') {
            $find_sql = "SELECT sp.problem_id 
                         FROM service_problems sp
                         JOIN services s ON sp.service_id = s.service_id
                         WHERE LOWER(TRIM(sp.problem_name)) = LOWER(TRIM(?))
                           AND LOWER(TRIM(s.service_name)) = LOWER(TRIM(?))
                           AND sp.status = 'Active' AND s.status = 'Active'
                         LIMIT 1";
            $f_stmt = mysqli_prepare($conn, $find_sql);
            if ($f_stmt) {
                mysqli_stmt_bind_param($f_stmt, "ss", $problem_name, $service_name);
            }
        } else {
            $find_sql = "SELECT sp.problem_id 
                         FROM service_problems sp
                         JOIN services s ON sp.service_id = s.service_id
                         WHERE LOWER(TRIM(sp.problem_name)) = LOWER(TRIM(?))
                           AND sp.status = 'Active' AND s.status = 'Active'
                         LIMIT 1";
            $f_stmt = mysqli_prepare($conn, $find_sql);
            if ($f_stmt) {
                mysqli_stmt_bind_param($f_stmt, "s", $problem_name);
            }
        }

        if ($f_stmt) {
            mysqli_stmt_execute($f_stmt);
            $f_res = mysqli_stmt_get_result($f_stmt);
            $f_row = $f_res ? mysqli_fetch_assoc($f_res) : null;
            if ($f_row) {
                $problem_id = (int)$f_row['problem_id'];
            }
            mysqli_stmt_close($f_stmt);
        }
    }

    if ($problem_id <= 0) {
        if (ob_get_length()) ob_clean();
        echo json_encode([
            'success'   => true,
            'count'     => 0,
            'providers' => [],
            'message'   => 'Please select a service problem to view matching providers.'
        ]);
        exit;
    }

    // Fetch active, priced, approved providers for this problem
    $sql = "SELECT p.provider_id, p.name, p.bio, ps.price, sp.problem_name, s.service_name
            FROM provider_services ps
            JOIN providers p ON ps.provider_id = p.provider_id
            JOIN service_problems sp ON ps.problem_id = sp.problem_id
            JOIN services s ON sp.service_id = s.service_id
            WHERE ps.problem_id = ?
              AND ps.status = 'Active'
              AND p.status = 'Approved'
              AND sp.status = 'Active'
              AND s.status = 'Active'
              AND LOWER(TRIM(s.service_name)) != 'test'
            ORDER BY ps.price ASC, p.name ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        throw new Exception("Failed to prepare provider matching query: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmt, "i", $problem_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $providers = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $pid = (int)$row['provider_id'];
        $bio = json_decode($row['bio'] ?? '{}', true) ?: [];

        // Validate provider service category eligibility from bio
        $bio_services = $bio['services'] ?? [];
        if (!is_array($bio_services)) $bio_services = [$bio_services];
        $bio_cats = $bio['service_categories'] ?? [];
        if (!is_array($bio_cats)) $bio_cats = [$bio_cats];
        $all_prov_cats = array_merge($bio_services, $bio_cats);

        $cat_matched = false;
        foreach ($all_prov_cats as $c) {
            if (strcasecmp($c, $row['service_name']) === 0) {
                $cat_matched = true;
                break;
            }
        }
        if (!$cat_matched) {
            continue; // Exclude provider if category not in their verified bio
        }

        // Experience extraction
        $exp = $bio['experience'] ?? null;
        if ($exp === null || $exp === '') {
            $applied = $bio['applied_date'] ?? null;
            if ($applied) {
                $years = max(1, date('Y') - date('Y', strtotime($applied)) + 1);
                $exp = $years . ' Years';
            } else {
                $exp = '3+ Years';
            }
        } else {
            $exp = is_numeric($exp) ? $exp . ' Years' : (string)$exp;
        }

        // Dynamic Rating via review_helpers (safe backwards-compatible key resolution)
        $rating_info = homefix_get_provider_rating($conn, $pid);
        $rating = $rating_info['avg_rating'] ?? ($rating_info['rating'] ?? null);
        $total_reviews = (int)($rating_info['review_count'] ?? ($rating_info['total_reviews'] ?? 0));
        $display_rating = $rating_info['display_rating'] ?? (($total_reviews > 0 && $rating !== null) ? number_format((float)$rating, 1) : 'Not yet rated');

        $price = (float)$row['price'];

        $providers[] = [
            'provider_id'    => $pid,
            'name'           => $row['name'],
            'price'          => $price,
            'price_formatted'=> '₹' . number_format($price, 2),
            'experience'     => $exp,
            'rating'         => $rating !== null ? (float)$rating : null,
            'total_reviews'  => $total_reviews,
            'review_count'   => $total_reviews,
            'display_rating' => $display_rating,
            'problem_name'   => $row['problem_name'],
            'service_name'   => $row['service_name']
        ];
    }
    mysqli_stmt_close($stmt);

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success'   => true,
        'count'     => count($providers),
        'problem_id'=> $problem_id,
        'providers' => $providers,
        'message'   => count($providers) === 0 ? 'No active providers currently available with configured pricing for this service problem.' : null
    ]);
    exit;

} catch (Throwable $e) {
    error_log("HomeFix Provider Matching API Error: " . $e->getMessage());
    http_response_code(500);
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => false,
        'count'   => 0,
        'providers' => [],
        'message' => 'Internal server error matching providers. Please try again later.'
    ]);
    exit;
}
