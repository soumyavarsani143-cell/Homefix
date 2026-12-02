<?php
/**
 * HomeFix - Smart Service Search Backend API
 * File: search_services.php
 *
 * Endpoints:
 *   GET /search_services.php?q=<search_query>
 *
 * Features & Architecture:
 *   - Procedural MySQLi with prepared statements (no PDO).
 *   - Clean isolation of db.php output via dedicated output buffering.
 *   - Robust exception and database error handling with safe logging.
 *   - Dynamic service search by name and description (status = 'Active').
 *   - Hybrid problem search: authoritative database problems with fallback for unconfigured categories.
 *   - Approved service provider matching (status = 'Approved', decoded from providers.bio).
 *   - Safe public provider allowlist (provider_id, name, experience, matched_service).
 *   - Strict input validation, SQL injection prevention, and explicit wildcard escaping.
 *   - Consistent category normalization and performance-optimized bulk queries (zero in-loop queries).
 *   - HTTP cache prevention headers and clean JSON responses.
 */

// 1. Environment & Header Configuration
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

// Standard JSON response headers
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// 2. HTTP Method Validation (GET only, with Allow: GET for 405)
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Method Not Allowed: Only GET requests are permitted.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// 3. Query Parameter Validation & Sanitization
if (isset($_GET['q']) && is_array($_GET['q'])) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Invalid query parameter: string expected.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$raw_q = isset($_GET['q']) ? (string)$_GET['q'] : '';

// Validate and clean UTF-8 encoding safely
if (function_exists('mb_check_encoding') && !mb_check_encoding($raw_q, 'UTF-8')) {
    $raw_q = function_exists('mb_convert_encoding') 
        ? mb_convert_encoding($raw_q, 'UTF-8', 'UTF-8') 
        : utf8_encode($raw_q);
}

$q = trim($raw_q);

// Enforce max length of 100 characters
if (function_exists('mb_strlen')) {
    if (mb_strlen($q, 'UTF-8') > 100) {
        $q = mb_substr($q, 0, 100, 'UTF-8');
    }
} elseif (strlen($q) > 100) {
    $q = substr($q, 0, 100);
}

// Handle empty query safely
if ($q === '') {
    echo json_encode([
        'status'         => 'success',
        'query'          => '',
        'total_services' => 0,
        'services'       => []
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ==============================================================================
// 4. SHARED NORMALIZATION HELPER
// ==============================================================================
/**
 * Shared category normalization helper.
 * Trims, collapses consecutive whitespaces, and normalizes case.
 *
 * @param mixed $name
 * @return string
 */
function homefix_normalize_category($name) {
    if (!is_string($name)) {
        return '';
    }
    $trimmed = trim($name);
    $single_spaced = preg_replace('/\s+/', ' ', $trimmed);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($single_spaced, 'UTF-8');
    }
    return strtolower($single_spaced);
}

// ==============================================================================
// 5. DATABASE CONNECTION BUFFERING & TOP-LEVEL EXCEPTION HANDLING
// ==============================================================================
try {
    // Isolate db.php using a dedicated output buffer to prevent "Connected Successfully" from corrupting JSON
$db_buffer = '';
ob_start();
try {
    require_once __DIR__ . '/db.php';
} catch (Throwable $t) {
    error_log("HomeFix DB Connection Exception: " . $t->getMessage());
} finally {
    $db_buffer = ob_get_clean();
}

// Verify Database Connection
if (!isset($conn) || !$conn || mysqli_connect_errno()) {
    $err_code = isset($conn) && $conn ? mysqli_connect_errno() : 0;
    error_log("HomeFix Search: Database connection failed (errno: {$err_code})");
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Database connection failed.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Set connection charset to utf8mb4
if (!mysqli_set_charset($conn, 'utf8mb4')) {
    error_log("HomeFix Search DB Error: mysqli_set_charset(utf8mb4) failed");
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to set database character encoding.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ==============================================================================
// 6. LOAD APPROVED SERVICE PROVIDERS (SINGLE BULK QUERY)
// ==============================================================================
// Structure: $providers_by_service[normalized_category_name][] = [ safe_provider_fields ]
$providers_by_service = [];

$provider_sql = "SELECT p.provider_id, p.name, p.experience, p.status, p.bio,
                        AVG(r.rating) as avg_rat,
                        COUNT(r.review_id) as rev_cnt
                 FROM providers p
                 LEFT JOIN reviews r ON p.provider_id = r.provider_id AND r.status = 'Published'
                 WHERE p.status = 'Approved' 
                 GROUP BY p.provider_id
                 ORDER BY p.experience DESC, p.provider_id ASC";

$provider_result = mysqli_query($conn, $provider_sql);
if (!$provider_result) {
    error_log("HomeFix Search DB Error: Failed to execute provider query");
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to retrieve provider records.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

while ($p = mysqli_fetch_assoc($provider_result)) {
    $provider_id   = (int)$p['provider_id'];
    $provider_name = (string)$p['name'];
    $experience    = (int)$p['experience'];
    $bio_raw       = isset($p['bio']) ? (string)$p['bio'] : '';

    $rev_cnt       = (int)($p['rev_cnt'] ?? 0);
    $avg_rat       = ($rev_cnt > 0 && !empty($p['avg_rat'])) ? round((float)$p['avg_rat'], 1) : null;
    $disp_rating   = ($avg_rat !== null) ? ('⭐ ' . number_format($avg_rat, 1) . ' (' . $rev_cnt . ' review' . ($rev_cnt > 1 ? 's' : '') . ')') : 'Not yet rated';

    $services_offered = [];
    if ($bio_raw !== '') {
        $bio_data = json_decode($bio_raw, true);
        if (is_array($bio_data) && isset($bio_data['services']) && is_array($bio_data['services'])) {
            $services_offered = $bio_data['services'];
        }
    }

    foreach ($services_offered as $srv_item) {
        if (!is_string($srv_item)) {
            continue;
        }
        $clean_srv = trim($srv_item);
        $norm_srv = homefix_normalize_category($clean_srv);
        if ($norm_srv === '') {
            continue;
        }

        if (!isset($providers_by_service[$norm_srv])) {
            $providers_by_service[$norm_srv] = [];
        }

        // Deduplicate provider under the same service category
        $already_present = false;
        foreach ($providers_by_service[$norm_srv] as $existing) {
            if ($existing['provider_id'] === $provider_id) {
                $already_present = true;
                break;
            }
        }

        if (!$already_present) {
            // Strictly enforce safe public provider allowlist:
            // provider_id, name, experience, rating, review_count, display_rating, matched_service
            // Never expose passwords, emails, phones, addresses, DOB, or raw bio
            $providers_by_service[$norm_srv][] = [
                'provider_id'     => $provider_id,
                'name'            => $provider_name,
                'experience'      => $experience,
                'rating'          => $avg_rat,
                'review_count'    => $rev_cnt,
                'display_rating'  => $disp_rating,
                'matched_service' => $clean_srv
            ];
        }
    }
}
mysqli_free_result($provider_result);

// ==============================================================================
// 7. DYNAMIC PROBLEM-BASED SEARCH RESOLUTION
// ==============================================================================
/**
 * Fallback mapping for service problems.
 * Derived from existing problemsMap in js/main.js.
 * NOTE: Maintained as fallback for categories not yet configured in service_problems table.
 */
$fallback_problems_map = [
    'Electrical' => [
        'Fan / Light Repair',
        'Switch / Socket Issue',
        'Wiring Problem',
        'MCB / Fuse Problem',
        'Other Problem'
    ],
    'Plumbing' => [
        'Tap / Pipe Leakage',
        'Shower / Toilet Repair',
        'Drain Blockage',
        'Sink Repair',
        'Other Problem'
    ],
    'Carpenter' => [
        'Door / Window Repair',
        'Furniture Assembly / Repair',
        'Shelf / Lock Installation',
        'Other Problem'
    ],
    'Cleaning' => [
        'Full Home Cleaning',
        'Bathroom / Kitchen Cleaning',
        'Sofa / Carpet Cleaning',
        'Deep Cleaning',
        'Other Problem'
    ],
    'AC Repair' => [
        'AC General Service',
        'AC Repair / Gas Refill',
        'Water Leakage',
        'AC Installation',
        'Other Problem'
    ],
    'Appliance Repair' => [
        'Washing Machine / Fridge',
        'TV / Microwave Repair',
        'Water Purifier Service',
        'Other Problem'
    ],
    'Painting' => [
        'Full Home / Room Painting',
        'Wall / Texture Painting',
        'Touch-up Work',
        'Other Problem'
    ],
    'Packers & Movers' => [
        'Home / Office Shifting',
        'Local Shifting',
        'Packing & Unpacking',
        'Vehicle Transport',
        'Other Problem'
    ]
];

/**
 * Text matching helper for problem names against query.
 * Supports token matching, substring matching, and contextual domain terms.
 *
 * @param string $query
 * @param string $problem_name
 * @param string $category_name
 * @return bool
 */
function homefix_match_problem_text($query, $problem_name, $category_name) {
    $q_norm = homefix_normalize_category($query);
    $p_norm = homefix_normalize_category($problem_name);
    $c_norm = homefix_normalize_category($category_name);

    if ($q_norm === '' || $p_norm === '' || $p_norm === 'other problem') {
        return false;
    }

    // 1. Direct Substring Match
    if (mb_strpos($p_norm, $q_norm) !== false || mb_strpos($q_norm, $p_norm) !== false) {
        return true;
    }

    // 2. Tokenized word matching
    $q_tokens = preg_split('/[\s\/\-\,\.]+/', $q_norm, -1, PREG_SPLIT_NO_EMPTY);
    $p_tokens = preg_split('/[\s\/\-\,\.]+/', $p_norm, -1, PREG_SPLIT_NO_EMPTY);

    $meaningful_q_tokens = array_filter($q_tokens, function($t) {
        return mb_strlen($t) >= 2;
    });

    if (!empty($meaningful_q_tokens)) {
        $all_q_found = true;
        foreach ($meaningful_q_tokens as $q_tok) {
            $found_in_problem = false;
            foreach ($p_tokens as $p_tok) {
                if (mb_strpos($p_tok, $q_tok) !== false || mb_strpos($q_tok, $p_tok) !== false) {
                    $found_in_problem = true;
                    break;
                }
            }
            if (!$found_in_problem) {
                $all_q_found = false;
                break;
            }
        }
        if ($all_q_found) {
            return true;
        }
    }

    // 3. Contextual Domain Matching: Water Leakage -> Plumbing
    // Tap/Pipe Leakage under Plumbing deals with household water leakages
    if (in_array('leakage', $q_tokens, true) && in_array('water', $q_tokens, true)) {
        if ($c_norm === 'plumbing' && mb_strpos($p_norm, 'leakage') !== false) {
            return true;
        }
    }

    return false;
}

// 7.1 Inspect database-configured service problems
$db_configured_categories = []; // [ norm_category_name => true ]
$db_active_problems = [];        // [ norm_category_name => [ 'service_id' => int, 'service_name' => str, 'problems' => [str] ] ]
$db_inactive_problems = [];      // [ norm_category_name => [ norm_problem_name => true ] ]

$sp_all_sql = "SELECT sp.problem_id, sp.problem_name, sp.status, sp.service_id, s.service_name 
               FROM service_problems sp 
               JOIN services s ON sp.service_id = s.service_id 
               WHERE s.status = 'Active'";

$sp_result = mysqli_query($conn, $sp_all_sql);
if ($sp_result === false) {
    error_log("HomeFix Search DB Error: Failed to execute service_problems query");
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to query service problem definitions.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

while ($sp_row = mysqli_fetch_assoc($sp_result)) {
    $cat_norm = homefix_normalize_category($sp_row['service_name']);
    $db_configured_categories[$cat_norm] = true;

    $prob_name = trim($sp_row['problem_name']);
    $prob_norm = homefix_normalize_category($prob_name);

    if ($sp_row['status'] === 'Active') {
        if (!isset($db_active_problems[$cat_norm])) {
            $db_active_problems[$cat_norm] = [
                'service_id'   => (int)$sp_row['service_id'],
                'service_name' => trim($sp_row['service_name']),
                'problems'     => []
            ];
        }
        $db_active_problems[$cat_norm]['problems'][] = $prob_name;
    } else {
        // Track explicitly inactive database problems to avoid reintroducing via fallback
        if (!isset($db_inactive_problems[$cat_norm])) {
            $db_inactive_problems[$cat_norm] = [];
        }
        $db_inactive_problems[$cat_norm][$prob_norm] = true;
    }
}
mysqli_free_result($sp_result);

// 7.2 Match active problems per category
// Problem matches: [ norm_category => [ 'service_id' => ?int, 'service_name' => DisplayName, 'problems' => [str] ] ]
$matched_problem_categories = [];

// A. Evaluate database-defined categories (Authoritative for configured categories)
foreach ($db_active_problems as $cat_norm => $cat_info) {
    foreach ($cat_info['problems'] as $prob) {
        if (homefix_match_problem_text($q, $prob, $cat_info['service_name'])) {
            if (!isset($matched_problem_categories[$cat_norm])) {
                $matched_problem_categories[$cat_norm] = [
                    'service_id'   => $cat_info['service_id'],
                    'service_name' => $cat_info['service_name'],
                    'problems'     => []
                ];
            }
            if (!in_array($prob, $matched_problem_categories[$cat_norm]['problems'], true)) {
                $matched_problem_categories[$cat_norm]['problems'][] = $prob;
            }
        }
    }
}

// B. Evaluate fallback categories (ONLY for categories NOT yet configured in the database)
foreach ($fallback_problems_map as $category => $problem_list) {
    $cat_norm = homefix_normalize_category($category);

    // If this category is already configured in the database, DB is authoritative
    if (isset($db_configured_categories[$cat_norm])) {
        continue;
    }

    foreach ($problem_list as $problem) {
        $prob_norm = homefix_normalize_category($problem);

        // Do not reintroduce any problem explicitly marked inactive in DB
        if (isset($db_inactive_problems[$cat_norm][$prob_norm])) {
            continue;
        }

        if (homefix_match_problem_text($q, $problem, $category)) {
            if (!isset($matched_problem_categories[$cat_norm])) {
                $matched_problem_categories[$cat_norm] = [
                    'service_id'   => null, // Will be resolved dynamically
                    'service_name' => $category,
                    'problems'     => []
                ];
            }
            if (!in_array($problem, $matched_problem_categories[$cat_norm]['problems'], true)) {
                $matched_problem_categories[$cat_norm]['problems'][] = $problem;
            }
        }
    }
}

// ==============================================================================
// 8. DYNAMIC SERVICE SEARCH (BULK PREPARED QUERIES - ZERO IN-LOOP QUERIES)
// ==============================================================================
// Results indexed by service_id to guarantee deduplication
$matched_services_map = [];

// Escape LIKE wildcards explicitly: '%' -> '\%', '_' -> '\_', '\' -> '\\'
$escaped_q = addcslashes($q, '%_\\');
$like_param = '%' . $escaped_q . '%';

$services_sql = "SELECT service_id, service_name, description, image, status 
                 FROM services 
                 WHERE status = 'Active' 
                   AND (service_name LIKE ? ESCAPE '\\\\' OR description LIKE ? ESCAPE '\\\\')
                 ORDER BY service_id ASC";

$stmt = mysqli_prepare($conn, $services_sql);
if (!$stmt) {
    error_log("HomeFix Search DB Error: mysqli_prepare failed for services search");
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to execute service search query.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

mysqli_stmt_bind_param($stmt, 'ss', $like_param, $like_param);

if (!mysqli_stmt_execute($stmt)) {
    error_log("HomeFix Search DB Error: mysqli_stmt_execute failed for services search");
    mysqli_stmt_close($stmt);
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to execute service search query.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$result = mysqli_stmt_get_result($stmt);
if ($result === false) {
    error_log("HomeFix Search DB Error: mysqli_stmt_get_result failed for services search");
    mysqli_stmt_close($stmt);
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Failed to retrieve search results.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

while ($row = mysqli_fetch_assoc($result)) {
    $sid = (int)$row['service_id'];
    $matched_services_map[$sid] = [
        'service_id'       => $sid,
        'service_name'     => (string)$row['service_name'],
        'description'      => (string)$row['description'],
        'image'            => (string)$row['image'],
        'matched_problems' => []
    ];
}
mysqli_free_result($result);
mysqli_stmt_close($stmt);

// 8.2 Bulk Fetch Missing Parent Services for Problem Matches (Zero In-Loop Queries)
$needed_service_ids = [];
$needed_category_names = [];

if (!empty($matched_problem_categories)) {
    // Check which problem-matched categories are not yet in $matched_services_map
    $present_norm_names = [];
    foreach ($matched_services_map as $s) {
        $present_norm_names[homefix_normalize_category($s['service_name'])] = true;
    }

    foreach ($matched_problem_categories as $cat_norm => $prob_data) {
        if (!isset($present_norm_names[$cat_norm])) {
            if (!empty($prob_data['service_id'])) {
                $needed_service_ids[] = (int)$prob_data['service_id'];
            } else {
                $needed_category_names[] = $prob_data['service_name'];
            }
        }
    }

    // If missing services exist, fetch them in ONE single bulk query
    if (!empty($needed_service_ids) || !empty($needed_category_names)) {
        $bulk_clauses = [];
        $bind_types = '';
        $bind_values = [];

        if (!empty($needed_service_ids)) {
            $id_placeholders = implode(',', array_fill(0, count($needed_service_ids), '?'));
            $bulk_clauses[] = "service_id IN ({$id_placeholders})";
            $bind_types .= str_repeat('i', count($needed_service_ids));
            foreach ($needed_service_ids as $nid) {
                $bind_values[] = $nid;
            }
        }

        if (!empty($needed_category_names)) {
            $cat_placeholders = implode(',', array_fill(0, count($needed_category_names), '?'));
            $bulk_clauses[] = "LOWER(service_name) IN ({$cat_placeholders})";
            $bind_types .= str_repeat('s', count($needed_category_names));
            foreach ($needed_category_names as $ncat) {
                $bind_values[] = homefix_normalize_category($ncat);
            }
        }

        $bulk_sql = "SELECT service_id, service_name, description, image, status 
                     FROM services 
                     WHERE status = 'Active' AND (" . implode(' OR ', $bulk_clauses) . ")";

        $bulk_stmt = mysqli_prepare($conn, $bulk_sql);
        if (!$bulk_stmt) {
            error_log("HomeFix Search DB Error: Bulk parent service prepare failed");
            http_response_code(500);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Failed to prepare bulk service query.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        mysqli_stmt_bind_param($bulk_stmt, $bind_types, ...$bind_values);

        if (!mysqli_stmt_execute($bulk_stmt)) {
            error_log("HomeFix Search DB Error: Bulk parent service fetch execute failed");
            mysqli_stmt_close($bulk_stmt);
            http_response_code(500);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Failed to execute bulk service query.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $b_res = mysqli_stmt_get_result($bulk_stmt);
        if ($b_res === false) {
            error_log("HomeFix Search DB Error: Bulk parent service get_result failed");
            mysqli_stmt_close($bulk_stmt);
            http_response_code(500);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Failed to retrieve bulk service results.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        while ($b_row = mysqli_fetch_assoc($b_res)) {
            $sid = (int)$b_row['service_id'];
            if (!isset($matched_services_map[$sid])) {
                $matched_services_map[$sid] = [
                    'service_id'       => $sid,
                    'service_name'     => (string)$b_row['service_name'],
                    'description'      => (string)$b_row['description'],
                    'image'            => (string)$b_row['image'],
                    'matched_problems' => []
                ];
            }
        }
        mysqli_free_result($b_res);
        mysqli_stmt_close($bulk_stmt);
    }
}

// ==============================================================================
// 9. ASSEMBLE, SCORE & PRIORITIZE RESULTS
// ==============================================================================
$final_services = [];
$q_norm = homefix_normalize_category($q);

foreach ($matched_services_map as $sid => $svc) {
    $s_name = $svc['service_name'];
    $s_norm = homefix_normalize_category($s_name);
    $s_desc_norm = homefix_normalize_category($svc['description']);

    // Attach matched problems
    $problems_for_service = [];
    if (isset($matched_problem_categories[$s_norm])) {
        // Do not attach problem list if query is an exact match for the service category itself
        if ($q_norm !== $s_norm) {
            $problems_for_service = array_values(array_unique($matched_problem_categories[$s_norm]['problems']));
        }
    }

    // Attach approved providers matching normalized category
    $providers = isset($providers_by_service[$s_norm]) ? $providers_by_service[$s_norm] : [];

    // Calculate match relevance score for prioritization
    $priority = 0;
    if ($s_norm === $q_norm) {
        $priority = 100; // Exact service name match
    } elseif (mb_strpos($s_norm, $q_norm) === 0) {
        $priority = 80;  // Starts with service name
    } elseif (mb_strpos($s_norm, $q_norm) !== false) {
        $priority = 60;  // Contains in service name
    } elseif (!empty($problems_for_service)) {
        $priority = 50;  // Matched by problem
    } elseif (mb_strpos($s_desc_norm, $q_norm) !== false) {
        $priority = 30;  // Contains in description
    }

    $final_services[] = [
        'service_id'       => (int)$svc['service_id'],
        'service_name'     => $s_name,
        'description'      => $svc['description'],
        'image'            => $svc['image'],
        'matched_problems' => $problems_for_service,
        'provider_count'   => count($providers),
        'providers'        => $providers,
        '_priority'        => $priority
    ];
}

// Sort by relevance priority descending, then service_name ascending
usort($final_services, function($a, $b) {
    if ($a['_priority'] !== $b['_priority']) {
        return $b['_priority'] <=> $a['_priority'];
    }
    return strcasecmp($a['service_name'], $b['service_name']);
});

// Strip internal priority marker before sending JSON
foreach ($final_services as &$fs) {
    unset($fs['_priority']);
}
unset($fs);

// Enforce result limit (up to 50 active services)
if (count($final_services) > 50) {
    $final_services = array_slice($final_services, 0, 50);
}

// ==============================================================================
// 10. OUTPUT CLEAN JSON RESPONSE WITH ENCODING SAFETY
// ==============================================================================
$response_data = [
    'status'         => 'success',
    'query'          => $q,
    'total_services' => count($final_services),
    'services'       => $final_services
];

$json_output = json_encode($response_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if ($json_output === false) {
    error_log("HomeFix Search JSON Error: " . json_last_error_msg());
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'An error occurred while preparing the search response.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo $json_output;
exit;

} catch (Throwable $e) {
    error_log("HomeFix Search Fatal Exception: " . $e->getMessage());
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'An internal database or server error occurred.'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
