<?php
/**
 * HomeFix - Safe Services Migration Script
 * Migrates baseline static services into `services` table in `homefix_db`.
 *
 * Safety features:
 * - Checks for duplicates case-insensitively before insertion.
 * - Does not delete, modify, or overwrite any existing records.
 * - Safe to rerun multiple times (idempotent).
 * - Uses procedural MySQLi with prepared statements.
 * - Does not expose database credentials.
 */

// Buffer db.php to suppress informational echo messages
ob_start();
require_once 'db.php';
ob_end_clean();

// Verify connection
if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    $error_msg = "Database connection failed: " . mysqli_connect_error();
    if (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'error' => $error_msg]);
    } else {
        echo "<div style='font-family:sans-serif; color:#dc2626; padding:2rem;'><h2>Database Error</h2><p>" . htmlspecialchars($error_msg) . "</p></div>";
    }
    exit;
}

// Ensure UTF-8 (utf8mb4) encoding for full emoji and multilingual support
mysqli_set_charset($conn, "utf8mb4");

// 8 Baseline services from services.html
$baseline_services = [
    [
        'service_name' => 'Electrical',
        'description'  => 'All kinds of electrical repair and installation work.',
        'image'        => '⚡',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Plumbing',
        'description'  => 'Expert plumbing repairs, pipe installations, and leakage fixes.',
        'image'        => '🔧',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Carpenter',
        'description'  => 'Professional woodwork, furniture repair, assembly, and locks.',
        'image'        => '🪚',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Cleaning',
        'description'  => 'Deep home cleaning, bathroom, kitchen, and sofa sanitation.',
        'image'        => '🧹',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'AC Repair',
        'description'  => 'Air conditioner service, gas refilling, repair, and installation.',
        'image'        => '❄️',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Appliance Repair',
        'description'  => 'Washing machine, refrigerator, TV, and appliance repair solutions.',
        'image'        => '🖥️',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Painting',
        'description'  => 'Interior, exterior, and texture wall painting by skilled painters.',
        'image'        => '🎨',
        'status'       => 'Active'
    ],
    [
        'service_name' => 'Packers & Movers',
        'description'  => 'Safe residential and office shifting, packing, and relocation services.',
        'image'        => '📦',
        'status'       => 'Active'
    ]
];

$results = [
    'inserted' => [],
    'skipped'  => [],
    'errors'   => []
];

// Prepare duplicate check statement
$check_sql = "SELECT service_id, service_name FROM services WHERE LOWER(TRIM(service_name)) = LOWER(?) LIMIT 1";
$check_stmt = mysqli_prepare($conn, $check_sql);

// Prepare insertion statement
$insert_sql = "INSERT INTO services (service_name, description, image, status) VALUES (?, ?, ?, ?)";
$insert_stmt = mysqli_prepare($conn, $insert_sql);

if (!$check_stmt || !$insert_stmt) {
    http_response_code(500);
    $prep_err = "MySQL statement preparation error: " . mysqli_error($conn);
    echo "<div style='font-family:sans-serif; color:#dc2626; padding:2rem;'><h2>Error</h2><p>" . htmlspecialchars($prep_err) . "</p></div>";
    exit;
}

foreach ($baseline_services as $svc) {
    $trimmed_name = trim($svc['service_name']);
    
    // Check if service already exists
    mysqli_stmt_bind_param($check_stmt, "s", $trimmed_name);
    mysqli_stmt_execute($check_stmt);
    mysqli_stmt_store_result($check_stmt);

    if (mysqli_stmt_num_rows($check_stmt) > 0) {
        $existing_id = null;
        $existing_name = '';
        mysqli_stmt_bind_result($check_stmt, $existing_id, $existing_name);
        mysqli_stmt_fetch($check_stmt);

        $results['skipped'][] = [
            'service_id'   => $existing_id,
            'service_name' => $trimmed_name,
            'image'        => $svc['image'],
            'reason'       => 'Already exists in database'
        ];
    } else {
        // Safe insertion
        mysqli_stmt_bind_param($insert_stmt, "ssss", $trimmed_name, $svc['description'], $svc['image'], $svc['status']);
        if (mysqli_stmt_execute($insert_stmt)) {
            $new_id = mysqli_insert_id($conn);
            $results['inserted'][] = [
                'service_id'   => $new_id,
                'service_name' => $trimmed_name,
                'image'        => $svc['image'],
                'description'  => $svc['description']
            ];
        } else {
            $results['errors'][] = [
                'service_name' => $trimmed_name,
                'error'        => mysqli_stmt_error($insert_stmt)
            ];
        }
    }
}

mysqli_stmt_close($check_stmt);
mysqli_stmt_close($insert_stmt);

// Check total services in database now
$total_count = 0;
$count_res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services");
if ($count_res && $count_row = mysqli_fetch_assoc($count_res)) {
    $total_count = (int)$count_row['total'];
}

// JSON Output if requested
if (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'success'      => count($results['errors']) === 0,
        'inserted'     => count($results['inserted']),
        'skipped'      => count($results['skipped']),
        'total_in_db'  => $total_count,
        'details'      => $results
    ], JSON_PRETTY_PRINT);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Services Migration Report - HomeFix</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Poppins', sans-serif;
            background: #f1f5f9;
            color: #1e293b;
            padding: 2.5rem 1rem;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .report-card {
            background: #ffffff;
            max-width: 720px;
            width: 100%;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            padding: 2.5rem;
            border-top: 6px solid #cc3a63;
        }
        .header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .header h1 {
            font-size: 1.7rem;
            color: #0f172a;
            margin-bottom: 0.4rem;
        }
        .header p {
            color: #64748b;
            font-size: 0.95rem;
        }
        .stats-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-bottom: 2rem;
        }
        .stat-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
        }
        .stat-box.green { border-color: #86efac; background: #f0fdf4; color: #16a34a; }
        .stat-box.blue { border-color: #93c5fd; background: #eff6ff; color: #2563eb; }
        .stat-box.orange { border-color: #fed7aa; background: #fff7ed; color: #ea580c; }
        .stat-num { font-size: 1.8rem; font-weight: 700; line-height: 1.2; }
        .stat-lbl { font-size: 0.85rem; font-weight: 500; }
        .section-title {
            font-size: 1.05rem;
            font-weight: 600;
            margin: 1.5rem 0 0.8rem;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
            margin-bottom: 1.5rem;
        }
        th, td {
            padding: 0.65rem 0.85rem;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        th { background: #f8fafc; color: #475569; font-weight: 600; }
        .badge {
            display: inline-block;
            padding: 0.25rem 0.6rem;
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 600;
        }
        .badge.inserted { background: #dcfce7; color: #15803d; }
        .badge.skipped { background: #e0f2fe; color: #0369a1; }
        .actions {
            margin-top: 2rem;
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.4rem;
            border-radius: 8px;
            font-weight: 500;
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }
        .btn-primary { background: #cc3a63; color: #fff; }
        .btn-primary:hover { background: #b52b52; }
        .btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn-secondary:hover { background: #e2e8f0; }
    </style>
</head>
<body>
    <div class="report-card">
        <div class="header">
            <div style="font-size: 2.8rem; margin-bottom: 0.5rem;">📦</div>
            <h1>Services Migration Report</h1>
            <p>Database: <strong>homefix_db</strong> &bull; Table: <strong>services</strong></p>
        </div>

        <div class="stats-summary">
            <div class="stat-box green">
                <div class="stat-num"><?php echo count($results['inserted']); ?></div>
                <div class="stat-lbl">Newly Inserted</div>
            </div>
            <div class="stat-box blue">
                <div class="stat-num"><?php echo count($results['skipped']); ?></div>
                <div class="stat-lbl">Already Existed</div>
            </div>
            <div class="stat-box orange">
                <div class="stat-num"><?php echo $total_count; ?></div>
                <div class="stat-lbl">Total in Database</div>
            </div>
        </div>

        <?php if (!empty($results['inserted'])): ?>
            <div class="section-title"><i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Services Added to Database:</div>
            <table>
                <thead><tr><th>ID</th><th>Icon</th><th>Service Name</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($results['inserted'] as $item): ?>
                        <tr>
                            <td>#<?php echo htmlspecialchars((string)$item['service_id']); ?></td>
                            <td><span style="font-size: 1.2rem;"><?php echo htmlspecialchars($item['image']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($item['service_name']); ?></strong></td>
                            <td><span class="badge inserted">Inserted</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($results['skipped'])): ?>
            <div class="section-title"><i class="fa-solid fa-circle-info" style="color: #0284c7;"></i> Services Already in Database (Preserved Without Changes):</div>
            <table>
                <thead><tr><th>ID</th><th>Icon</th><th>Service Name</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($results['skipped'] as $item): ?>
                        <tr>
                            <td>#<?php echo htmlspecialchars((string)$item['service_id']); ?></td>
                            <td><span style="font-size: 1.2rem;"><?php echo htmlspecialchars($item['image']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($item['service_name']); ?></strong></td>
                            <td><span class="badge skipped">Preserved (No Duplicate)</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if (!empty($results['errors'])): ?>
            <div class="section-title" style="color: #dc2626;"><i class="fa-solid fa-triangle-exclamation"></i> Errors Encountered:</div>
            <table>
                <thead><tr><th>Service Name</th><th>Error</th></tr></thead>
                <tbody>
                    <?php foreach ($results['errors'] as $item): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($item['service_name']); ?></strong></td>
                            <td style="color: #dc2626;"><?php echo htmlspecialchars($item['error']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <div class="actions">
            <a href="services.php" class="btn btn-primary"><i class="fa-solid fa-arrow-right"></i> View Dynamic Services Page</a>
            <a href="admin.php" class="btn btn-secondary"><i class="fa-solid fa-gauge"></i> Open Admin Dashboard</a>
        </div>
    </div>
</body>
</html>
