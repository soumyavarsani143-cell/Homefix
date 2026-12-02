<?php
/**
 * HomeFix - Database Connection File
 * 
 * Reusable database configuration using MySQLi and PDO.
 * Compatible with default XAMPP MySQL setup.
 */

// Database configuration settings
$db_host    = 'localhost';
$db_user    = 'root';
$db_pass    = '';
$db_name    = 'homefix_db';
$db_port    = 3306;
$db_charset = 'utf8mb4';

// 1. MySQLi Connection (Object-Oriented)
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    $conn->set_charset($db_charset);
} catch (mysqli_sql_exception $e) {
    $conn_error = $e->getMessage();
    $conn = false;
}

// 2. PDO Connection
$dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (PDOException $e) {
    $pdo_error = $e->getMessage();
    $pdo = false;
}

/**
 * Helper function to check if database is connected
 * 
 * @return bool
 */
function is_db_connected() {
    global $conn, $pdo;
    return ($conn !== false || $pdo !== false);
}

// Direct access connection test:
// Displays connection status ONLY when db.php is accessed directly in the browser.
// When included/required by another PHP file, this block is bypassed to prevent unwanted output.
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'])) {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Connection Test - HomeFix</title>
        <style>
            body {
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                background-color: #f8fafc;
                color: #334155;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                margin: 0;
                padding: 20px;
                box-sizing: border-box;
            }
            .card {
                background: #ffffff;
                border-radius: 12px;
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
                border: 1px solid #e2e8f0;
                max-width: 480px;
                width: 100%;
                padding: 28px;
            }
            .header {
                display: flex;
                align-items: center;
                gap: 12px;
                margin-bottom: 20px;
            }
            .header h1 {
                font-size: 20px;
                font-weight: 700;
                color: #0f172a;
                margin: 0;
            }
            .status-badge {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 12px 16px;
                border-radius: 8px;
                font-weight: 600;
                font-size: 15px;
                margin-bottom: 20px;
            }
            .status-success {
                background-color: #ecfdf5;
                color: #065f46;
                border: 1px solid #a7f3d0;
            }
            .status-error {
                background-color: #fef2f2;
                color: #991b1b;
                border: 1px solid #fecaca;
            }
            .info-table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 15px;
                font-size: 14px;
            }
            .info-table td {
                padding: 8px 0;
                border-bottom: 1px solid #f1f5f9;
            }
            .info-table td:first-child {
                font-weight: 600;
                color: #64748b;
                width: 40%;
            }
            .info-table td:last-child {
                color: #0f172a;
                font-family: monospace;
            }
            .help-note {
                margin-top: 18px;
                font-size: 13px;
                color: #64748b;
                line-height: 1.5;
                background-color: #f8fafc;
                padding: 12px;
                border-radius: 6px;
                border: 1px solid #e2e8f0;
            }
        </style>
    </head>
    <body>
        <div class="card">
            <div class="header">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                    <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                    <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                </svg>
                <h1>HomeFix Database Connection</h1>
            </div>

            <?php if ($conn !== false && $pdo !== false): ?>
                <div class="status-badge status-success">
                    <span>&#10004;</span> Connected Successfully!
                </div>
                <table class="info-table">
                    <tr>
                        <td>Host</td>
                        <td><?php echo htmlspecialchars($db_host); ?></td>
                    </tr>
                    <tr>
                        <td>Database</td>
                        <td><?php echo htmlspecialchars($db_name); ?></td>
                    </tr>
                    <tr>
                        <td>User</td>
                        <td><?php echo htmlspecialchars($db_user); ?></td>
                    </tr>
                    <tr>
                        <td>MySQLi Object</td>
                        <td><span style="color: #059669;">Active (<?php echo $conn->server_info; ?>)</span></td>
                    </tr>
                    <tr>
                        <td>PDO Object</td>
                        <td><span style="color: #059669;">Active</span></td>
                    </tr>
                    <tr>
                        <td>Charset</td>
                        <td><?php echo htmlspecialchars($db_charset); ?></td>
                    </tr>
                </table>
            <?php else: ?>
                <div class="status-badge status-error">
                    <span>&#10008;</span> Connection Failed
                </div>
                <table class="info-table">
                    <tr>
                        <td>Host</td>
                        <td><?php echo htmlspecialchars($db_host); ?></td>
                    </tr>
                    <tr>
                        <td>Database</td>
                        <td><?php echo htmlspecialchars($db_name); ?></td>
                    </tr>
                    <?php if (isset($conn_error)): ?>
                    <tr>
                        <td>MySQLi Error</td>
                        <td style="color: #dc2626;"><?php echo htmlspecialchars($conn_error); ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php if (isset($pdo_error)): ?>
                    <tr>
                        <td>PDO Error</td>
                        <td style="color: #dc2626;"><?php echo htmlspecialchars($pdo_error); ?></td>
                    </tr>
                    <?php endif; ?>
                </table>
                <div class="help-note">
                    <strong>Troubleshooting Tips:</strong><br>
                    1. Ensure MySQL module is started in XAMPP Control Panel.<br>
                    2. Check that the database <code><?php echo htmlspecialchars($db_name); ?></code> exists in phpMyAdmin.<br>
                    3. Verify user permissions for <code><?php echo htmlspecialchars($db_user); ?></code>.
                </div>
            <?php endif; ?>
        </div>
    </body>
    </html>
    <?php
}
