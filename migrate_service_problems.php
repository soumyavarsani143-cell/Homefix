<?php
/**
 * HomeFix - Safe Idempotent Service Problems Migration Script
 * 
 * Safety & Security Rules:
 * 1. CLI Execution Only: Direct browser access via HTTP/web server is blocked with HTTP 403.
 * 2. Default Dry-Run Mode: Running without arguments is strictly read-only preview.
 * 3. Explicit Activation: Requires explicit `--execute` CLI argument to perform database writes.
 * 4. Zero Writes in Dry-Run: No INSERT, UPDATE, DELETE, or ALTER statements are executed in dry-run mode.
 * 5. Duplicate Prevention: Queries existing records using prepared statements prior to any insertion.
 * 6. Preserves All Existing Records: Does not drop, truncate, or overwrite existing services or records.
 * 7. Service "test" Preserved: "test" service is NOT made bookable (no service_problems inserted for it).
 * 8. No Unapproved Prices: Does NOT insert unapproved or invented prices into provider_services.
 * 9. Approved Providers Only: Only approved providers can configure problem pricing via their dashboard.
 * 10. Pure Procedural MySQLi: Prepared statements only, zero PDO, transactional rollback on any failure.
 */

// 1. Block Direct Browser Access (CLI Only Enforcement)
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success' => false,
        'error'   => 'Forbidden: Direct browser access to this migration script is blocked. Execute via CLI only.'
    ]);
    exit;
}

// 2. Buffer output to safely load db.php
ob_start();
require_once __DIR__ . '/db.php';
ob_end_clean();

if (!$conn || mysqli_connect_errno()) {
    fwrite(STDERR, "Database connection failed: " . mysqli_connect_error() . "\n");
    exit(1);
}

mysqli_set_charset($conn, "utf8mb4");

// 3. Determine Execution Mode (Default is strictly DRY-RUN)
global $argv;
$is_execute = (isset($argv) && in_array('--execute', $argv, true));
$is_dry_run = !$is_execute;

// 4. Exact Canonical Problems Definition (Preserves Smart Service Search compatibility)
$canonical_definitions = [
    'Electrical' => [
        ['problem_name' => 'Fan / Light Repair',        'desc' => 'Inspection and repair of ceiling/exhaust fans and lighting fixtures.'],
        ['problem_name' => 'Switch / Socket Issue',     'desc' => 'Repair and replacement of faulty switches, sockets, and plug points.'],
        ['problem_name' => 'Wiring Problem',            'desc' => 'Troubleshooting, circuit diagnostics, and short-circuit wire repair.'],
        ['problem_name' => 'MCB / Fuse Problem',        'desc' => 'Main circuit breaker replacement and fuse box maintenance.'],
        ['problem_name' => 'Other Problem',             'desc' => 'General electrical inspection and custom electrical troubleshooting.']
    ],
    'Plumbing' => [
        ['problem_name' => 'Tap / Pipe Leakage',        'desc' => 'Fixing dripping taps, leaking pipes, and valve replacements.'],
        ['problem_name' => 'Shower / Toilet Repair',    'desc' => 'Repair of flush tanks, shower heads, jet sprays, and toilet fittings.'],
        ['problem_name' => 'Drain Blockage',            'desc' => 'Clearing blocked drains, gullies, and clogged waste pipes.'],
        ['problem_name' => 'Sink Repair',               'desc' => 'Kitchen/bathroom basin installation, repair, and trap unblocking.'],
        ['problem_name' => 'Other Problem',             'desc' => 'General plumbing diagnosis and minor sanitary fittings.']
    ],
    'Carpenter' => [
        ['problem_name' => 'Door / Window Repair',      'desc' => 'Door alignment, hinge adjustment, window latch, and frame repairs.'],
        ['problem_name' => 'Furniture Assembly / Repair','desc' => 'Assembly and repair of beds, tables, wardrobes, and chairs.'],
        ['problem_name' => 'Shelf / Lock Installation', 'desc' => 'Installation of wall shelves, door locks, handles, and tower bolts.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Custom woodwork, polishing touch-ups, and general carpentry work.']
    ],
    'Cleaning' => [
        ['problem_name' => 'Full Home Cleaning',        'desc' => 'Complete deep sanitization of all rooms, floor scrubbing, and dusting.'],
        ['problem_name' => 'Bathroom / Kitchen Cleaning','desc' => 'Intensive degreasing and tile stain removal for kitchens or bathrooms.'],
        ['problem_name' => 'Sofa / Carpet Cleaning',    'desc' => 'Shampooing and vacuum extraction cleaning for upholstery and carpets.'],
        ['problem_name' => 'Deep Cleaning',             'desc' => 'Intensive targeted cleaning for balconies, windows, and utility spaces.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Custom spot cleaning and specialized surface cleaning requests.']
    ],
    'AC Repair' => [
        ['problem_name' => 'AC General Service',        'desc' => 'Filter cleaning, cooling coil wash, and overall unit checkup.'],
        ['problem_name' => 'AC Repair / Gas Refill',    'desc' => 'Refrigerant gas top-up, leak testing, and compressor diagnostics.'],
        ['problem_name' => 'Water Leakage',             'desc' => 'Indoor unit drain pipe unclogging and leakage containment.'],
        ['problem_name' => 'AC Installation',           'desc' => 'Mounting, copper piping connection, and uninstallation/re-installation.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Noise diagnosis, remote sensor fixes, and electrical PCB checkup.']
    ],
    'Appliance Repair' => [
        ['problem_name' => 'Washing Machine / Fridge',  'desc' => 'Diagnostics and repair of cooling, motor spinning, and drainage faults.'],
        ['problem_name' => 'TV / Microwave Repair',      'desc' => 'Display issue troubleshooting, power supply, and magnetron repairs.'],
        ['problem_name' => 'Water Purifier Service',    'desc' => 'Filter replacement, membrane check, and RO purifier sanitization.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Diagnostic inspection and minor repairs for other household appliances.']
    ],
    'Painting' => [
        ['problem_name' => 'Full Home / Room Painting', 'desc' => 'Complete primer, putty, and dual-coat paint application.'],
        ['problem_name' => 'Wall / Texture Painting',   'desc' => 'Decorative wall design, stencil art, and texture finish application.'],
        ['problem_name' => 'Touch-up Work',             'desc' => 'Patch painting, crack filling, and water seepage spot touch-ups.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Color consultation and customized paint inspection.']
    ],
    'Packers & Movers' => [
        ['problem_name' => 'Home / Office Shifting',    'desc' => 'End-to-end relocation service including loading, moving, and unloading.'],
        ['problem_name' => 'Local Shifting',            'desc' => 'Within-city transportation of household goods and furniture.'],
        ['problem_name' => 'Packing & Unpacking',       'desc' => 'Professional bubble wrap, corrugated sheets, and box packing assistance.'],
        ['problem_name' => 'Vehicle Transport',         'desc' => 'Safe carrier transport for two-wheelers and personal vehicles.'],
        ['problem_name' => 'Other Problem',             'desc' => 'Custom logistics, heavy item moving, and temporary storage assistance.']
    ]
];

// Additional active services default problem definitions (excluding 'test')
$additional_service_specific = [
    'pest control' => [
        ['problem_name' => 'General Inspection & Service', 'desc' => 'Inspection for termites, cockroaches, rodents, and bed bugs with treatment plan.'],
        ['problem_name' => 'Other Problem',                'desc' => 'Targeted pest control treatment and preventive chemical spray.']
    ],
    'cooking' => [
        ['problem_name' => 'General Inspection & Service', 'desc' => 'Meal planning consultation and daily cooking service trial.'],
        ['problem_name' => 'Other Problem',                'desc' => 'Party catering and customized culinary preparation.']
    ],
    'gardering' => [
        ['problem_name' => 'General Inspection & Service', 'desc' => 'Lawn mowing, plant pruning, fertilizing, and garden bed inspection.'],
        ['problem_name' => 'Other Problem',                'desc' => 'Landscape redesign, pot replanting, and pest treatment for plants.']
    ]
];

$summary = [
    'mode'                      => $is_execute ? 'EXECUTE (LIVE COMMIT)' : 'DRY-RUN (STRICT READ-ONLY PREVIEW)',
    'dry_run'                   => $is_dry_run,
    'service_problems_checked'  => 0,
    'service_problems_to_insert'=> 0,
    'service_problems_skipped'  => 0,
    'provider_services_to_insert'=> 0, // Zero unapproved prices inserted; configured via provider dashboard
    'excluded_services'         => ['test'],
    'proposed_mappings'         => [],
    'errors'                    => []
];

// If live execution, start a transaction
if ($is_execute) {
    mysqli_begin_transaction($conn);
}

try {
    // 5. Fetch all active services from MySQL
    $srv_res = mysqli_query($conn, "SELECT service_id, service_name, status FROM services WHERE status = 'Active' ORDER BY service_id ASC");
    if (!$srv_res) {
        throw new Exception("Failed to query services: " . mysqli_error($conn));
    }

    $active_services = [];
    while ($row = mysqli_fetch_assoc($srv_res)) {
        $sname_lower = strtolower(trim($row['service_name']));
        
        // Targeted Correction: Service "test" is preserved in MySQL but NOT made bookable
        if ($sname_lower === 'test') {
            continue;
        }

        $active_services[$sname_lower] = [
            'service_id'   => (int)$row['service_id'],
            'service_name' => $row['service_name']
        ];
    }

    // 6. Check existing service_problems using prepared statements
    $check_sp_stmt = mysqli_prepare($conn, "SELECT problem_id FROM service_problems WHERE service_id = ? AND LOWER(TRIM(problem_name)) = LOWER(TRIM(?)) LIMIT 1");
    if (!$check_sp_stmt) {
        throw new Exception("Failed to prepare service_problems check statement: " . mysqli_error($conn));
    }

    $insert_sp_stmt = null;
    if ($is_execute) {
        $insert_sp_stmt = mysqli_prepare($conn, "INSERT INTO service_problems (service_id, problem_name, description, status) VALUES (?, ?, ?, 'Active')");
        if (!$insert_sp_stmt) {
            throw new Exception("Failed to prepare service_problems insert statement: " . mysqli_error($conn));
        }
    }

    foreach ($active_services as $s_lower => $s_info) {
        $sid = $s_info['service_id'];
        $sname = $s_info['service_name'];

        $problems_to_process = [];
        if (isset($canonical_definitions[$sname])) {
            $problems_to_process = $canonical_definitions[$sname];
        } else {
            foreach ($canonical_definitions as $c_cat => $c_probs) {
                if (strtolower($c_cat) === $s_lower) {
                    $problems_to_process = $c_probs;
                    break;
                }
            }
        }

        // Additional active services mapping
        if (empty($problems_to_process)) {
            if (isset($additional_service_specific[$s_lower])) {
                $problems_to_process = $additional_service_specific[$s_lower];
            } else {
                $problems_to_process = [
                    ['problem_name' => 'General Inspection & Service', 'desc' => 'Comprehensive on-site inspection and preliminary service.']
                ];
            }
        }

        $summary['proposed_mappings'][$sname] = [
            'service_id' => $sid,
            'problems'   => []
        ];

        foreach ($problems_to_process as $prob_item) {
            $summary['service_problems_checked']++;
            $pname = $prob_item['problem_name'];
            $pdesc = $prob_item['desc'];

            mysqli_stmt_bind_param($check_sp_stmt, "is", $sid, $pname);
            mysqli_stmt_execute($check_sp_stmt);
            $check_res = mysqli_stmt_get_result($check_sp_stmt);
            $existing_row = $check_res ? mysqli_fetch_assoc($check_res) : null;

            if ($existing_row) {
                $summary['service_problems_skipped']++;
            } else {
                $summary['service_problems_to_insert']++;
                if ($is_execute && $insert_sp_stmt) {
                    mysqli_stmt_bind_param($insert_sp_stmt, "iss", $sid, $pname, $pdesc);
                    if (!mysqli_stmt_execute($insert_sp_stmt)) {
                        throw new Exception("Insert service_problem failed for '$pname': " . mysqli_stmt_error($insert_sp_stmt));
                    }
                }
            }

            $summary['proposed_mappings'][$sname]['problems'][] = [
                'problem_name' => $pname,
                'description'  => $pdesc,
                'status'       => $existing_row ? 'Already Exists (Skip)' : 'To Insert'
            ];
        }
    }
    mysqli_stmt_close($check_sp_stmt);
    if ($insert_sp_stmt) mysqli_stmt_close($insert_sp_stmt);

    // 7. Targeted Correction: Do NOT insert unapproved or invented prices into provider_services.
    // Provider pricing is configured genuinely by approved providers via their dashboard.
    // Zero rows are inserted into provider_services during this migration.

    // 8. Pre-Commit Verification & Commit/Rollback
    if ($is_execute) {
        // Verification 1: Exactly 43 active service problems inserted
        $verify_res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM service_problems WHERE status = 'Active'");
        $verify_row = $verify_res ? mysqli_fetch_assoc($verify_res) : null;
        $actual_inserted = (int)($verify_row['cnt'] ?? 0);
        if ($actual_inserted !== 43) {
            throw new Exception("Pre-commit verification failed: Expected exactly 43 inserted service_problems, but found $actual_inserted.");
        }

        // Verification 2: Zero provider_services inserted
        $ps_res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM provider_services");
        $ps_row = $ps_res ? mysqli_fetch_assoc($ps_res) : null;
        $ps_cnt = (int)($ps_row['cnt'] ?? 0);
        if ($ps_cnt !== 0) {
            throw new Exception("Pre-commit verification failed: Expected 0 provider_services, but found $ps_cnt.");
        }

        // Verification 3: Service ID 10 (test) must have zero problems
        $test_res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM service_problems sp JOIN services s ON sp.service_id = s.service_id WHERE LOWER(TRIM(s.service_name)) = 'test'");
        $test_row = $test_res ? mysqli_fetch_assoc($test_res) : null;
        $test_cnt = (int)($test_row['cnt'] ?? 0);
        if ($test_cnt !== 0) {
            throw new Exception("Pre-commit verification failed: Found $test_cnt problems linked to 'test' service.");
        }

        mysqli_commit($conn);
        $summary['status'] = 'SUCCESS (Committed to Database)';
        $summary['verified_count'] = $actual_inserted;
    } else {
        $summary['status'] = 'DRY-RUN COMPLETED (Zero Database Changes Made)';
    }

} catch (Exception $e) {
    if ($is_execute) {
        mysqli_rollback($conn);
    }
    $summary['status'] = 'FAILED';
    $summary['errors'][] = $e->getMessage();
}

// 9. Output CLI Report
echo "\n======================================================================\n";
echo "  HomeFix Migration: Service Problems Preview\n";
echo "======================================================================\n";
echo "Execution Mode:               " . $summary['mode'] . "\n";
echo "Status:                       " . $summary['status'] . "\n\n";
echo "Service Problems Checked:     " . $summary['service_problems_checked'] . "\n";
echo "Service Problems To Insert:   " . $summary['service_problems_to_insert'] . "\n";
echo "Service Problems Skipped:     " . $summary['service_problems_skipped'] . "\n\n";
echo "Provider Services To Insert:  0 (Deferred to Approved Provider Dashboard)\n";
echo "Excluded Services (Preserved): test (Not bookable)\n";

if (!empty($summary['errors'])) {
    echo "\nERRORS ENCOUNTERED:\n";
    foreach ($summary['errors'] as $err) {
        echo "  - " . $err . "\n";
    }
}
echo "======================================================================\n";
