<?php
require_once __DIR__ . '/session_auth.php';

// 1. Verify Request Method (POST only)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    render_response_page(false, ["Method Not Allowed: Only POST requests are permitted to add services."]);
    exit;
}

// 2. Verified Server-Side PHP Admin Authentication & 300-Second Inactivity Check
homefix_session_start();
$activity = homefix_check_session_activity(false); // DO NOT refresh activity timestamp
if ($activity['expired']) {
    homefix_session_destroy();
    http_response_code(401);
    render_response_page(false, ["Session Expired: Your session has expired due to 5 minutes of inactivity. Please log in again."]);
    exit;
}

$is_admin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
    || (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');

if (!$is_admin) {
    http_response_code(403);
    render_response_page(false, ["Access Denied: You must be logged in as an Administrator to add services."]);
    exit;
}

if (empty($_POST['csrf_token']) || !homefix_verify_csrf_token($_POST['csrf_token'])) {
    http_response_code(403);
    render_response_page(false, ["Access Denied: Invalid or expired security token (CSRF). Please refresh and try again."]);
    exit;
}

// 3. Include Procedural MySQLi Database Connection
// Buffer output to prevent "Connected Successfully" echoing in db.php from sending premature output
ob_start();
require_once 'db.php';
ob_end_clean();

if (!$conn || mysqli_connect_errno()) {
    http_response_code(500);
    render_response_page(false, ["Database Connection Failed: " . mysqli_connect_error()]);
    exit;
}

// 4. Read Existing Form Fields (Mapping to table columns)
$service_name = isset($_POST['service_name']) ? trim($_POST['service_name']) : '';
if ($service_name === '' && isset($_POST['name'])) {
    $service_name = trim($_POST['name']);
}

$image = isset($_POST['image']) ? trim($_POST['image']) : '';
if ($image === '' && isset($_POST['icon'])) {
    $image = trim($_POST['icon']);
} elseif ($image === '' && isset($_POST['service_icon'])) {
    $image = trim($_POST['service_icon']);
}

$status = isset($_POST['status']) ? trim($_POST['status']) : '';

$description = isset($_POST['description']) ? trim($_POST['description']) : '';

// 5. Server-Side Validation
$errors = [];

if ($service_name === '') {
    $errors[] = "Service Name is required.";
} elseif (mb_strlen($service_name) > 100) {
    $errors[] = "Service Name must not exceed 100 characters.";
}

if ($image === '') {
    $errors[] = "Icon / Emoji / Image is required.";
} elseif (mb_strlen($image) > 255) {
    $errors[] = "Icon / Image value must not exceed 255 characters.";
}

if ($status === '') {
    $errors[] = "Status is required.";
} elseif ($status !== 'Active' && $status !== 'Inactive') {
    $errors[] = "Status must be either 'Active' or 'Inactive'.";
}

if ($description === '') {
    $errors[] = "Description is required.";
}

if (!empty($errors)) {
    http_response_code(400);
    render_response_page(false, $errors);
    exit;
}

// 6. Safe Insertion using Procedural MySQLi Prepared Statements
// Note: service_id (auto_increment) and created_at (timestamp) are handled by the database schema
$query = "INSERT INTO services (service_name, description, image, status) VALUES (?, ?, ?, ?)";
$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    http_response_code(500);
    render_response_page(false, ["Database prepare error: " . mysqli_error($conn)]);
    exit;
}

mysqli_stmt_bind_param($stmt, "ssss", $service_name, $description, $image, $status);

if (mysqli_stmt_execute($stmt)) {
    $new_service_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    
    // Check if this was an AJAX/JSON request
    $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        
    if ($is_ajax) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => true,
            'message' => 'Service added successfully.',
            'service_id' => $new_service_id,
            'service_name' => $service_name,
            'image' => $image,
            'status' => $status
        ]);
        exit;
    }

    render_response_page(true, ["Service '{$service_name}' was created successfully!"], [
        'service_id' => $new_service_id,
        'service_name' => $service_name,
        'image' => $image,
        'status' => $status,
        'description' => $description
    ]);
} else {
    $error_msg = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);
    http_response_code(500);
    render_response_page(false, ["Database insert error: " . $error_msg]);
}

/**
 * Helper function to render a styled response page matching HomeFix Admin theme
 */
function render_response_page($is_success, array $messages, array $details = []) {
    // If AJAX request, output JSON
    $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($is_ajax) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => $is_success,
            'messages' => $messages,
            'details' => $details
        ]);
        exit;
    }

    $title = $is_success ? "Service Created Successfully" : "Error Adding Service";
    $status_color = $is_success ? "#16a34a" : "#dc2626";
    $status_bg = $is_success ? "#f0fdf4" : "#fef2f2";
    $icon = $is_success ? "✅" : "⚠️";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?> - HomeFix Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/admin.css">
    <style>
        .result-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            padding: 2rem;
            font-family: 'Poppins', sans-serif;
        }
        .result-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            max-width: 560px;
            width: 100%;
            padding: 2.5rem;
            text-align: center;
            border-top: 6px solid <?php echo $status_color; ?>;
        }
        .result-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
        .result-title {
            font-size: 1.5rem;
            color: #1e293b;
            margin-bottom: 0.75rem;
            font-weight: 600;
        }
        .result-messages {
            background: <?php echo $status_bg; ?>;
            color: <?php echo $status_color; ?>;
            border: 1px solid <?php echo $status_color; ?>33;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            text-align: left;
            font-size: 0.95rem;
        }
        .result-messages ul {
            margin: 0;
            padding-left: 1.25rem;
        }
        .result-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            margin-bottom: 2rem;
            font-size: 0.9rem;
        }
        .result-table th, .result-table td {
            padding: 0.65rem 0.8rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .result-table th {
            color: #64748b;
            width: 35%;
            font-weight: 500;
        }
        .result-table td {
            color: #1e293b;
            font-weight: 600;
        }
        .btn-group {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.4rem;
            border-radius: 8px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.2s ease;
            font-size: 0.95rem;
        }
        .btn-primary-action {
            background: #cc3a63;
            color: #ffffff;
        }
        .btn-primary-action:hover {
            background: #b52b52;
            color: #ffffff;
        }
        .btn-secondary-action {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
        .btn-secondary-action:hover {
            background: #e2e8f0;
            color: #1e293b;
        }
    </style>
</head>
<body>
    <div class="result-container">
        <div class="result-card">
            <div class="result-icon"><?php echo $icon; ?></div>
            <h1 class="result-title"><?php echo htmlspecialchars($title); ?></h1>
            
            <div class="result-messages">
                <?php if (count($messages) === 1): ?>
                    <p style="margin: 0;"><?php echo htmlspecialchars($messages[0]); ?></p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($messages as $msg): ?>
                            <li><?php echo htmlspecialchars($msg); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <?php if (!empty($details)): ?>
                <table class="result-table">
                    <tr>
                        <th>Service ID</th>
                        <td>#<?php echo htmlspecialchars($details['service_id']); ?></td>
                    </tr>
                    <tr>
                        <th>Service Name</th>
                        <td><?php echo htmlspecialchars($details['service_name']); ?></td>
                    </tr>
                    <tr>
                        <th>Icon / Emoji</th>
                        <td><span style="font-size: 1.3rem;"><?php echo htmlspecialchars($details['image']); ?></span></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><span style="color: <?php echo $details['status'] === 'Active' ? '#16a34a' : '#64748b'; ?>; font-weight: 600;">● <?php echo htmlspecialchars($details['status']); ?></span></td>
                    </tr>
                    <tr>
                        <th>Description</th>
                        <td style="font-weight: normal; color: #475569;"><?php echo htmlspecialchars($details['description']); ?></td>
                    </tr>
                </table>
            <?php endif; ?>

            <div class="btn-group">
                <a href="admin.php" class="btn-action btn-primary-action">
                    <i class="fa-solid fa-gauge"></i> Return to Admin Dashboard
                </a>
                <?php if ($is_success): ?>
                    <a href="admin.php" onclick="sessionStorage.setItem('activeAdminSection', 'add-service');" class="btn-action btn-secondary-action">
                        <i class="fa-solid fa-plus"></i> Add Another Service
                    </a>
                <?php else: ?>
                    <a href="javascript:history.back();" class="btn-action btn-secondary-action">
                        <i class="fa-solid fa-arrow-left"></i> Go Back and Fix
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
<?php
}
?>
