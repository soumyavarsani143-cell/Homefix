<?php
require_once __DIR__ . '/session_auth.php';

// 1. Strict Server-Side Admin Role & Inactivity Timeout Check (300 seconds)
$admin_auth = homefix_require_role('admin', 'login.php');

// 2. Ensure CSRF token exists
$csrf_token = homefix_get_csrf_token();

// 3. Include procedural MySQLi database connection safely
ob_start();
require_once 'db.php';
ob_end_clean();

require_once __DIR__ . '/review_helpers.php';

// 4. Validate session user ID (No hardcoded fallback)
$admin_user_id = (int)($admin_auth['user_id'] ?? $_SESSION['admin_user_id'] ?? 0);
if ($admin_user_id <= 0) {
    homefix_session_destroy();
    header("Location: login.php?unauthorized=1");
    exit;
}

// 5. Fetch verified Admin details from database using prepared statement
$admin_db_name = '';
$admin_db_email = '';
$admin_db_phone = '';

if ($conn && !mysqli_connect_errno()) {
    $u_stmt = mysqli_prepare($conn, "SELECT name, email, phone FROM users WHERE user_id = ? AND role = 'admin' LIMIT 1");
    if ($u_stmt) {
        mysqli_stmt_bind_param($u_stmt, "i", $admin_user_id);
        mysqli_stmt_execute($u_stmt);
        $u_res = mysqli_stmt_get_result($u_stmt);
        if ($u_row = mysqli_fetch_assoc($u_res)) {
            $admin_db_name  = $u_row['name'];
            $admin_db_email = $u_row['email'];
            $admin_db_phone = $u_row['phone'];
        } else {
            mysqli_stmt_close($u_stmt);
            homefix_session_destroy();
            header("Location: login.php?unauthorized=1");
            exit;
        }
        mysqli_stmt_close($u_stmt);
    }
}

// 6. Server-confirmed remaining seconds for client countdown synchronization
$activity_status = homefix_check_session_activity(false);
$server_remaining_seconds = $activity_status['remaining'] ?? HOMEFIX_SESSION_TIMEOUT;

$admin_services_result = false;
$has_services_error = false;

if ($conn && !mysqli_connect_errno()) {
    $services_sql = "SELECT service_id, service_name, description, image, status FROM services ORDER BY service_id ASC";
    $admin_services_result = mysqli_query($conn, $services_sql);
    if (!$admin_services_result) {
        $has_services_error = true;
    }
} else {
    $has_services_error = true;
}

// 7. Fetch verified Real Providers from MySQL
$admin_providers_data = [];
$admin_provider_rows = [];
$provider_ids = [];
if ($conn && !mysqli_connect_errno()) {
    $prov_sql = "SELECT provider_id, name, email, phone, address, experience, bio, status FROM providers ORDER BY provider_id DESC";
    $prov_res = mysqli_query($conn, $prov_sql);
    if ($prov_res) {
        while ($row = mysqli_fetch_assoc($prov_res)) {
            $admin_provider_rows[] = $row;
            $provider_ids[] = (int)$row['provider_id'];
        }
        mysqli_free_result($prov_res);
    }
}

$bulk_ratings = (!empty($provider_ids) && $conn) ? homefix_get_providers_ratings_bulk($conn, $provider_ids) : [];

foreach ($admin_provider_rows as $row) {
    $bio_raw = $row['bio'] ?? '';
    $bio_data = json_decode($bio_raw, true);
    if (!is_array($bio_data)) {
        $bio_data = [];
    }

    $services = $bio_data['services'] ?? [];
    if (!is_array($services)) {
        $services = $services ? [$services] : [];
    }

    $dob = $bio_data['dob'] ?? '';
    $age = isset($bio_data['age']) ? (int)$bio_data['age'] : null;
    if (!$age && $dob) {
        $dob_dt = DateTime::createFromFormat('Y-m-d', $dob);
        if ($dob_dt) {
            $age = $dob_dt->diff(new DateTime('today'))->y;
        }
    }

    $photo = $bio_data['photo'] ?? '';
    if (!$photo) {
        $photo = 'https://ui-avatars.com/api/?name=' . urlencode($row['name']) . '&background=random';
    }

    $applied_date = $bio_data['applied_date'] ?? '';
    if ($applied_date) {
        $applied_ts = strtotime($applied_date);
        if ($applied_ts) {
            $applied_date = date('d M Y', $applied_ts);
        }
    } else {
        $applied_date = 'Recent';
    }

    $pid = (int)$row['provider_id'];
    $p_stat = $bulk_ratings[$pid] ?? ['rating' => 0.0, 'review_count' => 0, 'display_rating' => 'Not yet rated'];

    $admin_providers_data[] = [
        'id'           => 'SP-' . str_pad($row['provider_id'], 3, '0', STR_PAD_LEFT),
        'provider_id'  => (int)$row['provider_id'],
        'name'         => (string)$row['name'],
        'email'        => (string)$row['email'],
        'mobile'       => (string)$row['phone'],
        'address'      => (string)$row['address'],
        'experience'   => (int)$row['experience'],
        'services'     => $services,
        'dob'          => $dob ?: 'N/A',
        'age'          => $age ?: 25,
        'photo'        => $photo,
        'status'       => (string)$row['status'],
        'rating'       => $p_stat['rating'],
        'reviewsCount' => $p_stat['review_count'],
        'displayRating'=> $p_stat['display_rating'],
        'appliedDate'  => $applied_date
    ];
}

// 8. Dynamic Ratings & Reviews Data for Admin
$platform_rating_data = homefix_get_platform_rating($conn);
$admin_provider_rankings = homefix_get_provider_rankings($conn, 20);

$admin_reviews = [];
if ($conn && !mysqli_connect_errno()) {
    $rev_sql = "SELECT r.review_id, r.booking_id, r.user_id, r.provider_id, r.rating, r.review_text, r.status, r.created_at,
                       u.name AS customer_name,
                       p.name AS provider_name,
                       COALESCE(s.service_name, sp.problem_name, 'HomeFix Service') AS service_name
                FROM reviews r
                LEFT JOIN users u ON r.user_id = u.user_id
                LEFT JOIN providers p ON r.provider_id = p.provider_id
                LEFT JOIN bookings b ON r.booking_id = b.booking_id
                LEFT JOIN service_problems sp ON b.problem_id = sp.problem_id
                LEFT JOIN services s ON sp.service_id = s.service_id
                ORDER BY r.review_id DESC";
    $rev_res = mysqli_query($conn, $rev_sql);
    if ($rev_res) {
        while ($r = mysqli_fetch_assoc($rev_res)) {
            $admin_reviews[] = $r;
        }
        mysqli_free_result($rev_res);
    }
}

// 9. Fetch Real Bookings and Live Stats for Admin
$admin_bookings = [];
$admin_booking_stats = [
    'total'       => 0,
    'pending'     => 0,
    'accepted'    => 0,
    'in_progress' => 0,
    'completed'   => 0,
    'cancelled'   => 0,
    'rejected'    => 0,
    'revenue'     => 0.0
];
$admin_customers_count = 0;

if ($conn && !mysqli_connect_errno()) {
    $cust_res = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM users WHERE role = 'customer'");
    if ($cust_res) {
        $c_row = mysqli_fetch_assoc($cust_res);
        $admin_customers_count = (int)($c_row['cnt'] ?? 0);
    }

    $bk_sql = "SELECT b.booking_id, b.booking_date, b.booking_time, b.address, b.price, b.notes, b.status,
                      u.name as customer_name, u.email as customer_email, u.phone as customer_phone,
                      p.provider_id, p.name as provider_name,
                      sp.problem_name, s.service_name,
                      r.rating as review_rating
               FROM bookings b
               JOIN users u ON b.user_id = u.user_id
               JOIN providers p ON b.provider_id = p.provider_id
               JOIN service_problems sp ON b.problem_id = sp.problem_id
               JOIN services s ON sp.service_id = s.service_id
               LEFT JOIN reviews r ON b.booking_id = r.booking_id
               ORDER BY b.booking_id DESC";
    $bk_res = mysqli_query($conn, $bk_sql);
    if ($bk_res) {
        while ($brow = mysqli_fetch_assoc($bk_res)) {
            $admin_bookings[] = $brow;
            $st = $brow['status'];
            $admin_booking_stats['total']++;
            if ($st === 'Pending') $admin_booking_stats['pending']++;
            elseif ($st === 'Accepted') $admin_booking_stats['accepted']++;
            elseif ($st === 'In Progress') $admin_booking_stats['in_progress']++;
            elseif ($st === 'Completed') {
                $admin_booking_stats['completed']++;
                $admin_booking_stats['revenue'] += (float)$brow['price'];
            } elseif ($st === 'Cancelled') $admin_booking_stats['cancelled']++;
            elseif ($st === 'Rejected') $admin_booking_stats['rejected']++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>HomeFix - Admin Dashboard</title>

  <!-- FontAwesome for Icons -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <!-- Google Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <!-- Custom Admin CSS -->
  <link rel="stylesheet" href="css/admin.css">

  <!-- Chart.js for beautiful charts -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>

<body>

  <div class="admin-layout">

    <!-- Sidebar -->
    <aside class="admin-sidebar" id="adminSidebar">
      <div class="sidebar-header">
        <a href="index.php" class="logo">
          <i class="fa-solid fa-house-chimney"></i> Home<span>Fix</span>
        </a>
        <button class="sidebar-close" id="sidebarClose"><i class="fa-solid fa-xmark"></i></button>
      </div>

      <nav class="sidebar-nav">
        <!-- Dashboard -->
        <a href="#" class="sidebar-link active" data-section="dashboard">
          <i class="fa-solid fa-chart-pie"></i><span>Dashboard</span>
        </a>

        <!-- Users -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-user"></i><span>Users</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="users"><i class="fa-solid fa-list"></i><span>View Users</span></a>
            <a href="#" class="sidebar-link" data-section="user-details"><i class="fa-solid fa-circle-info"></i><span>User Details</span></a>
          </div>
        </div>

        <!-- Service Providers -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-helmet-safety"></i><span>Service Providers</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="providers"><i class="fa-solid fa-list"></i><span>View Providers</span></a>
            <a href="#" class="sidebar-link" data-section="add-provider"><i class="fa-solid fa-plus"></i><span>Add Provider</span></a>
            <a href="#" class="sidebar-link" data-section="approve-provider"><i class="fa-solid fa-check-circle"></i><span>Approve Provider</span></a>
            <a href="#" class="sidebar-link" data-section="provider-details"><i class="fa-solid fa-circle-info"></i><span>Provider Details</span></a>
          </div>
        </div>

        <!-- Services -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-screwdriver-wrench"></i><span>Services</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="all-services"><i class="fa-solid fa-list"></i><span>All Services</span></a>
            <a href="#" class="sidebar-link" data-section="add-service"><i class="fa-solid fa-plus"></i><span>Add New Service</span></a>
            <a href="#" class="sidebar-link" data-section="edit-service"><i class="fa-solid fa-pen"></i><span>Edit Service</span></a>
            <a href="#" class="sidebar-link" data-section="delete-service"><i class="fa-solid fa-trash"></i><span>Delete Service</span></a>
          </div>
        </div>

        <!-- Bookings -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-calendar-check"></i><span>Bookings</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="all-bookings"><i class="fa-solid fa-list"></i><span>All Bookings</span></a>
            <a href="#" class="sidebar-link" data-section="pending-bookings"><i class="fa-solid fa-clock"></i><span>Pending</span></a>
            <a href="#" class="sidebar-link" data-section="accepted-bookings"><i class="fa-solid fa-check"></i><span>Accepted</span></a>
            <a href="#" class="sidebar-link" data-section="completed-bookings"><i class="fa-solid fa-circle-check"></i><span>Completed</span></a>
            <a href="#" class="sidebar-link" data-section="cancelled-bookings"><i class="fa-solid fa-ban"></i><span>Cancelled</span></a>
          </div>
        </div>

        <!-- Reviews & Ratings -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-star"></i><span>Reviews & Ratings</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="reviews"><i class="fa-solid fa-comments"></i><span>View Reviews</span></a>
            <a href="#" class="sidebar-link" data-section="provider-ratings"><i class="fa-solid fa-ranking-star"></i><span>Provider Ratings</span></a>
          </div>
        </div>

        <!-- Offers -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-bullhorn"></i><span>Offers</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="add-offer"><i class="fa-solid fa-plus"></i><span>Add Offer</span></a>
            <a href="#" class="sidebar-link" data-section="manage-offers"><i class="fa-solid fa-tags"></i><span>Manage Offers</span></a>
          </div>
        </div>

        <!-- Contact Messages -->
        <a href="#" class="sidebar-link" data-section="contact-messages">
          <i class="fa-solid fa-envelope-open-text"></i><span>Contact Messages</span>
          <span class="badge-count" id="adminNewMessagesBadge" style="margin-left: auto; background: var(--primary-color); color: #fff; font-size: 0.75rem; padding: 2px 8px; border-radius: 10px; font-weight: 600;">8</span>
        </a>

        <!-- Reports -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-chart-bar"></i><span>Reports</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="booking-report"><i class="fa-solid fa-file-lines"></i><span>Booking Report</span></a>
            <a href="#" class="sidebar-link" data-section="provider-report"><i class="fa-solid fa-file-contract"></i><span>Provider Report</span></a>
          </div>
        </div>

        <!-- Settings -->
        <div class="sidebar-group">
          <div class="sidebar-group-title"><i class="fa-solid fa-gear"></i><span>Settings</span><i class="fa-solid fa-chevron-down group-arrow"></i></div>
          <div class="sidebar-submenu">
            <a href="#" class="sidebar-link" data-section="admin-profile"><i class="fa-solid fa-user-gear"></i><span>Admin Profile</span></a>
            <a href="javascript:void(0)" class="sidebar-link" id="adminSidebarLogoutBtn"><i class="fa-solid fa-arrow-right-from-bracket"></i><span>Logout</span></a>
          </div>
        </div>
      </nav>
    </aside>

    <!-- Main Wrapper -->
    <div class="admin-main-wrapper">

      <!-- Top Navigation Bar -->
      <header class="admin-topbar">
        <div class="topbar-container">
          <button class="sidebar-toggle" id="sidebarToggle">
            <i class="fa-solid fa-bars"></i>
          </button>
          <div class="search-bar">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" placeholder="Search...">
          </div>
          <div class="header-right">
            <!-- Inactivity Countdown Timer Badge -->
            <div class="session-timer-badge" id="sessionTimerBadge" title="Session Inactivity Timeout" style="display: inline-flex; align-items: center; gap: 0.45rem; font-size: 0.85rem; font-weight: 600; color: var(--text-muted); background: var(--bg-main, #f8fafc); border: 1px solid var(--border-color, #e2e8f0); padding: 0.35rem 0.75rem; border-radius: 20px; transition: all 0.3s ease;">
              <i class="fa-regular fa-clock" id="sessionTimerIcon" style="color: var(--primary-color);"></i>
              <span id="sessionCountdown">05:00</span>
            </div>

            <!-- Dynamic Admin Profile -->
            <div class="admin-profile" data-section="admin-profile">
              <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin_db_name); ?>&background=cc3a63&color=fff" alt="<?php echo htmlspecialchars($admin_db_name, ENT_QUOTES, 'UTF-8'); ?> Avatar">
              <div class="profile-info">
                <span class="name"><?php echo htmlspecialchars($admin_db_name, ENT_QUOTES, 'UTF-8'); ?></span>
              </div>
            </div>

            <!-- Secure POST Logout Button -->
            <button type="button" class="logout-btn" id="adminHeaderLogoutBtn" title="Logout" style="background: transparent; border: none; cursor: pointer; padding: 0; display: inline-flex; align-items: center;">
              <i class="fa-solid fa-arrow-right-from-bracket"></i>
            </button>
          </div>
        </div>
      </header>

      <!-- Main Content -->
      <main class="main-content">

        <!-- ==================== DASHBOARD ==================== -->
        <div class="content-section active" id="section-dashboard">
          <div class="page-header">
            <h1>🏠 Dashboard Overview</h1>
            <p>Welcome back! Here's what's happening today.</p>
          </div>

          <div class="stats-grid">
            <div class="stat-card">
              <div class="stat-icon magenta"><i class="fa-solid fa-sack-dollar"></i></div>
              <div class="stat-details"><h3 id="adminStatRevenue">₹<?= number_format($admin_booking_stats['revenue'], 2) ?></h3><p>Total Revenue</p></div>
            </div>
            <div class="stat-card">
              <div class="stat-icon green"><i class="fa-solid fa-calendar-check"></i></div>
              <div class="stat-details"><h3 id="adminStatTotal"><?= number_format($admin_booking_stats['total']) ?></h3><p>Total Bookings</p></div>
            </div>
            <div class="stat-card">
              <div class="stat-icon blue"><i class="fa-solid fa-users"></i></div>
              <div class="stat-details"><h3><?= number_format($admin_customers_count) ?></h3><p>Active Customers</p></div>
            </div>
            <div class="stat-card">
              <div class="stat-icon orange"><i class="fa-solid fa-clock-rotate-left"></i></div>
              <div class="stat-details"><h3 id="adminStatPending"><?= number_format($admin_booking_stats['pending']) ?></h3><p>Pending Jobs</p></div>
            </div>
          </div>

          <!-- Recent Bookings Table -->
          <div class="table-card">
            <div class="card-header">
              <h3>Recent Bookings</h3>
              <button class="btn-outline-sm" data-goto="all-bookings">View All</button>
            </div>
            <div class="table-responsive">
              <table class="admin-table">
                <thead>
                  <tr>
                    <th>Booking ID</th><th>Customer</th><th>Service</th><th>Date</th><th>Amount</th><th>Status</th>
                  </tr>
                </thead>
                <tbody id="adminRecentBookingsTbody">
                  <?php if (empty($admin_bookings)): ?>
                    <tr>
                      <td colspan="6" style="text-align:center; padding:2.5rem; color:#94a3b8;">
                        <i class="fa-solid fa-receipt" style="font-size:2rem; margin-bottom:0.5rem; display:block; color:#cbd5e1;"></i>
                        No customer bookings recorded yet.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach (array_slice($admin_bookings, 0, 5) as $rb): ?>
                      <?php
                        $st = $rb['status'];
                        $b_class = 'completed';
                        if ($st === 'Pending') $b_class = 'pending';
                        elseif ($st === 'Accepted') $b_class = 'in-progress';
                        elseif ($st === 'In Progress') $b_class = 'in-progress';
                        elseif ($st === 'Cancelled') $b_class = 'cancelled';
                        elseif ($st === 'Rejected') $b_class = 'cancelled';
                      ?>
                      <tr>
                        <td><strong>#BK-<?= (int)$rb['booking_id'] ?></strong></td>
                        <td>
                          <div class="table-user">
                            <img src="https://ui-avatars.com/api/?name=<?= urlencode($rb['customer_name']) ?>&background=random&size=32" alt="">
                            <span><?= htmlspecialchars($rb['customer_name']) ?></span>
                          </div>
                        </td>
                        <td><?= htmlspecialchars($rb['service_name']) ?> (<?= htmlspecialchars($rb['problem_name']) ?>)</td>
                        <td><?= date('M d, Y', strtotime($rb['booking_date'])) ?></td>
                        <td><strong>₹<?= number_format((float)$rb['price'], 2) ?></strong></td>
                        <td><span class="badge-status <?= $b_class ?>"><?= htmlspecialchars($st) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== USERS ==================== -->
        <div class="content-section" id="section-users">
          <div class="page-header"><h1>👤 View Users</h1><p>Manage all registered users.</p></div>
          <div class="table-card">
            <div class="card-header"><h3>All Users</h3></div>
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Registered</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                  <tr><td>#U-001</td><td><div class="table-user"><img src="https://ui-avatars.com/api/?name=Rahul+Sharma&background=random" alt=""><span>Rahul Sharma</span></div></td><td>rahul@email.com</td><td>+91 98765 43210</td><td>Jan 15, 2026</td><td><span class="badge-status completed">Active</span></td><td><button class="action-btn"><i class="fa-regular fa-eye"></i></button><button class="action-btn"><i class="fa-solid fa-ban"></i></button></td></tr>
                  <tr><td>#U-002</td><td><div class="table-user"><img src="https://ui-avatars.com/api/?name=Priya+Singh&background=random" alt=""><span>Priya Singh</span></div></td><td>priya@email.com</td><td>+91 87654 32109</td><td>Feb 20, 2026</td><td><span class="badge-status completed">Active</span></td><td><button class="action-btn"><i class="fa-regular fa-eye"></i></button><button class="action-btn"><i class="fa-solid fa-ban"></i></button></td></tr>
                  <tr><td>#U-003</td><td><div class="table-user"><img src="https://ui-avatars.com/api/?name=Amit+Verma&background=random" alt=""><span>Amit Verma</span></div></td><td>amit@email.com</td><td>+91 76543 21098</td><td>Mar 10, 2026</td><td><span class="badge-status cancelled">Blocked</span></td><td><button class="action-btn"><i class="fa-regular fa-eye"></i></button><button class="action-btn"><i class="fa-solid fa-check"></i></button></td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-user-details">
          <div class="page-header"><h1>👤 User Details</h1><p>View detailed information about a specific user.</p></div>
          <div class="detail-card">
            <div class="detail-header"><img src="https://ui-avatars.com/api/?name=Rahul+Sharma&background=cc3a63&color=fff&size=80" alt=""><div><h3>Rahul Sharma</h3><p>rahul@email.com | +91 98765 43210</p><span class="badge-status completed">Active</span></div></div>
            <div class="detail-grid">
              <div class="detail-item"><strong>User ID</strong><span>#U-001</span></div>
              <div class="detail-item"><strong>Registered</strong><span>Jan 15, 2026</span></div>
              <div class="detail-item"><strong>Total Bookings</strong><span>12</span></div>
              <div class="detail-item"><strong>Total Spent</strong><span>₹4,500</span></div>
              <div class="detail-item"><strong>Address</strong><span>123 Main St, Mumbai</span></div>
              <div class="detail-item"><strong>Last Active</strong><span>Aug 17, 2026</span></div>
            </div>
          </div>
        </div>

        <!-- ==================== SERVICE PROVIDERS ==================== -->
        <div class="content-section" id="section-providers">
          <div class="page-header"><h1>🛠️ View Providers</h1><p>All registered service providers with dynamic status.</p></div>
          <div class="table-card">
            <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
              <h3>Service Providers List</h3>
              <button class="btn-admin-primary" style="padding:0.4rem 0.9rem; font-size:0.85rem;" data-goto="approve-provider">
                <i class="fa-solid fa-user-check"></i> Pending Approvals
              </button>
            </div>
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Provider</th><th>Age / DOB</th><th>Services</th><th>Rating</th><th>Status</th><th>Action</th></tr></thead>
                <tbody id="adminProvidersTableBody">
                  <!-- Populated dynamically via JS -->
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-add-provider">
          <div class="page-header"><h1>➕ Add Provider</h1><p>Register a new service provider manually.</p></div>
          <div class="form-card">
            <form id="adminAddProviderForm">
              <div class="form-grid">
                <div class="form-group"><label>Provider Full Name *</label><input type="text" id="manProvName" placeholder="Enter provider name" required></div>
                <div class="form-group"><label>Email *</label><input type="email" id="manProvEmail" placeholder="provider@email.com" required></div>
                <div class="form-group"><label>Phone *</label><input type="tel" id="manProvPhone" placeholder="+91 XXXXX XXXXX" required></div>
                <div class="form-group"><label>DOB (Age will be calculated) *</label><input type="date" id="manProvDOB" required></div>
                <div class="form-group"><label>Service Category *</label><select id="manProvService"><option>Electrical</option><option>Plumbing</option><option>Carpenter</option><option>Cleaning</option><option>AC Repair</option><option>Appliance Repair</option><option>Painting</option><option>Packers & Movers</option></select></div>
                <div class="form-group"><label>Experience (Years) *</label><input type="number" id="manProvExp" placeholder="e.g. 5" required></div>
                <div class="form-group full-width"><label>Address *</label><textarea id="manProvAddress" placeholder="Enter full address" required></textarea></div>
              </div>
              <button type="submit" class="btn-admin-primary" style="margin-top:1rem;">Add & Verify Provider</button>
            </form>
          </div>
        </div>

        <div class="content-section" id="section-approve-provider">
          <div class="page-header"><h1>✅ Approve Providers (Verification)</h1><p>Admin verification: review pending provider applications (Age ≥ 18 verified).</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Provider</th><th>Age / DOB</th><th>Services</th><th>Applied On</th><th>Experience</th><th>Decision</th></tr></thead>
                <tbody id="adminApproveTableBody">
                  <!-- Populated dynamically via JS -->
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-provider-details">
          <div class="page-header"><h1>🛠️ Provider Details</h1><p>Detailed verification information about a service provider.</p></div>
          <div id="adminProviderDetailCard">
            <!-- Populated dynamically via JS -->
          </div>
        </div>

        <!-- ==================== SERVICES ==================== -->
        <div class="content-section" id="section-all-services">
          <div class="page-header"><h1>🔧 All Services</h1><p>View and manage all available services.</p></div>
          <div class="services-admin-grid">
            <?php if ($admin_services_result && mysqli_num_rows($admin_services_result) > 0): ?>
              <?php while ($s = mysqli_fetch_assoc($admin_services_result)): ?>
                <div class="service-admin-card">
                  <div class="sa-icon">
                    <?php
                      $icon_val = trim($s['image'] ?? '');
                      if ($icon_val === '') {
                          echo '🛠️';
                      } elseif (preg_match('/\.(jpg|jpeg|png|gif|svg|webp)$/i', $icon_val) || filter_var($icon_val, FILTER_VALIDATE_URL)) {
                          echo '<img src="' . htmlspecialchars($icon_val) . '" alt="' . htmlspecialchars($s['service_name']) . '" style="width: 48px; height: 48px; object-fit: contain; border-radius: 8px;">';
                      } else {
                          echo htmlspecialchars($icon_val);
                      }
                    ?>
                  </div>
                  <h4><?php echo htmlspecialchars($s['service_name']); ?></h4>
                  <p><?php echo htmlspecialchars($s['description']); ?></p>
                  <span class="badge-status <?php echo ($s['status'] === 'Active') ? 'completed' : 'cancelled'; ?>">
                    <?php echo htmlspecialchars($s['status']); ?>
                  </span>
                </div>
              <?php endwhile; ?>
            <?php elseif ($has_services_error): ?>
              <div style="grid-column: 1 / -1; text-align: center; padding: 2rem; color: var(--text-muted);">
                <p>Unable to load services at this time. Please try again later.</p>
              </div>
            <?php else: ?>
              <div style="grid-column: 1 / -1; text-align: center; padding: 2rem; color: var(--text-muted);">
                <p>No services found. You can add a new service using the Add Service tab.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="content-section" id="section-add-service">
          <div class="page-header"><h1>➕ Add New Service</h1><p>Create a new service category.</p></div>
          <div class="form-card">
            <form action="admin_add_service.php" method="POST" id="adminAddServiceForm">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
              <div class="form-grid">
                <div class="form-group"><label>Service Name</label><input type="text" name="service_name" id="serviceName" placeholder="e.g. Pest Control" required></div>
                <div class="form-group"><label>Icon / Emoji</label><input type="text" name="image" id="serviceImage" placeholder="e.g. 🐛" required></div>
                <div class="form-group"><label>Status</label><select name="status" id="serviceStatus" required><option value="Active">Active</option><option value="Inactive">Inactive</option></select></div>
                <div class="form-group full-width"><label>Description</label><textarea name="description" id="serviceDescription" placeholder="Describe the service..." required></textarea></div>
              </div>
              <button type="submit" class="btn-admin-primary" style="margin-top: 1rem;">Add Service</button>
            </form>
          </div>
        </div>

        <div class="content-section" id="section-edit-service">
          <div class="page-header"><h1>✏️ Edit Service</h1><p>Modify an existing service.</p></div>
          <div class="form-card">
            <div class="form-grid">
              <div class="form-group"><label>Select Service</label><select><option>Electrical</option><option>Plumbing</option><option>Carpenter</option><option>Cleaning</option><option>AC Repair</option><option>Appliance Repair</option><option>Painting</option><option>Packers &amp; Movers</option></select></div>
              <div class="form-group"><label>Service Name</label><input type="text" value="Electrical"></div>
              <div class="form-group"><label>Icon / Emoji</label><input type="text" value="⚡"></div>
              <div class="form-group"><label>Status</label><select><option selected>Active</option><option>Inactive</option></select></div>
              <div class="form-group full-width"><label>Description</label><textarea>All kinds of electrical repair and installation work.</textarea></div>
            </div>
            <button class="btn-admin-primary">Save Changes</button>
          </div>
        </div>

        <div class="content-section" id="section-delete-service">
          <div class="page-header"><h1>🗑️ Delete Service</h1><p>Remove a service permanently.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>Icon</th><th>Service Name</th><th>Sub-services</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                  <tr><td>⚡</td><td>Electrical</td><td>5</td><td><span class="badge-status completed">Active</span></td><td><button class="btn-reject">Delete</button></td></tr>
                  <tr><td>🔧</td><td>Plumbing</td><td>4</td><td><span class="badge-status completed">Active</span></td><td><button class="btn-reject">Delete</button></td></tr>
                  <tr><td>🪚</td><td>Carpenter</td><td>3</td><td><span class="badge-status completed">Active</span></td><td><button class="btn-reject">Delete</button></td></tr>
                  <tr><td>🧹</td><td>Cleaning</td><td>4</td><td><span class="badge-status completed">Active</span></td><td><button class="btn-reject">Delete</button></td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== BOOKINGS ==================== -->
        <div class="content-section" id="section-all-bookings">
          <div class="page-header"><h1>📋 All Bookings</h1><p>Complete list of all bookings.</p></div>
          <div class="filter-bar">
            <select><option>All Status</option><option>Pending</option><option>Accepted</option><option>Completed</option><option>Cancelled</option></select>
            <select><option>All Services</option><option>Electrical</option><option>Plumbing</option><option>Cleaning</option><option>AC Repair</option></select>
            <input type="date">
          </div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Problem</th><th>Provider</th><th>Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                  <?php if (empty($admin_bookings)): ?>
                    <tr><td colspan="9" style="text-align:center; padding:2rem; color:#94a3b8;">No customer bookings recorded in MySQL yet.</td></tr>
                  <?php else: ?>
                    <?php foreach ($admin_bookings as $b): ?>
                      <?php
                        $st = $b['status'];
                        $b_class = 'completed';
                        if ($st === 'Pending') $b_class = 'pending';
                        elseif ($st === 'Accepted' || $st === 'In Progress') $b_class = 'in-progress';
                        elseif ($st === 'Cancelled' || $st === 'Rejected') $b_class = 'cancelled';
                      ?>
                      <tr id="admin-bk-row-<?= (int)$b['booking_id'] ?>">
                        <td><strong>#BK-<?= (int)$b['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($b['customer_name']) ?></td>
                        <td><?= htmlspecialchars($b['service_name']) ?></td>
                        <td><?= htmlspecialchars($b['problem_name']) ?></td>
                        <td><?= htmlspecialchars($b['provider_name']) ?></td>
                        <td><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
                        <td>₹<?= number_format((float)$b['price'], 2) ?></td>
                        <td><span class="badge-status <?= $b_class ?>"><?= htmlspecialchars($st) ?></span></td>
                        <td>
                          <?php if ($st === 'Pending'): ?>
                            <button class="btn-reject" onclick="handleAdminBookingAction(<?= (int)$b['booking_id'] ?>, 'update_status', 'Cancelled')">Cancel</button>
                          <?php else: ?>
                            -
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-pending-bookings">
          <div class="page-header"><h1>⏳ Pending Bookings</h1><p>Bookings awaiting provider confirmation.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Problem</th><th>Provider</th><th>Date</th><th>Amount</th><th>Action</th></tr></thead>
                <tbody>
                  <?php
                    $pending_list = array_filter($admin_bookings, fn($b) => $b['status'] === 'Pending');
                  ?>
                  <?php if (empty($pending_list)): ?>
                    <tr><td colspan="8" style="text-align:center; padding:2rem; color:#94a3b8;">No pending bookings.</td></tr>
                  <?php else: ?>
                    <?php foreach ($pending_list as $b): ?>
                      <tr>
                        <td><strong>#BK-<?= (int)$b['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($b['customer_name']) ?></td>
                        <td><?= htmlspecialchars($b['service_name']) ?></td>
                        <td><?= htmlspecialchars($b['problem_name']) ?></td>
                        <td><?= htmlspecialchars($b['provider_name']) ?></td>
                        <td><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
                        <td>₹<?= number_format((float)$b['price'], 2) ?></td>
                        <td>
                          <button class="btn-reject" onclick="handleAdminBookingAction(<?= (int)$b['booking_id'] ?>, 'update_status', 'Cancelled')">Cancel</button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-accepted-bookings">
          <div class="page-header"><h1>✅ Accepted & Ongoing Bookings</h1><p>Bookings accepted by providers or in progress.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Problem</th><th>Provider</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                  <?php
                    $accepted_list = array_filter($admin_bookings, fn($b) => in_array($b['status'], ['Accepted', 'In Progress'], true));
                  ?>
                  <?php if (empty($accepted_list)): ?>
                    <tr><td colspan="8" style="text-align:center; padding:2rem; color:#94a3b8;">No accepted or ongoing bookings.</td></tr>
                  <?php else: ?>
                    <?php foreach ($accepted_list as $b): ?>
                      <tr>
                        <td><strong>#BK-<?= (int)$b['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($b['customer_name']) ?></td>
                        <td><?= htmlspecialchars($b['service_name']) ?></td>
                        <td><?= htmlspecialchars($b['problem_name']) ?></td>
                        <td><?= htmlspecialchars($b['provider_name']) ?></td>
                        <td><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
                        <td>₹<?= number_format((float)$b['price'], 2) ?></td>
                        <td><span class="badge-status in-progress"><?= htmlspecialchars($b['status']) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-completed-bookings">
          <div class="page-header"><h1>🎉 Completed Bookings</h1><p>Successfully completed services.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Problem</th><th>Provider</th><th>Date</th><th>Amount</th><th>Rating</th></tr></thead>
                <tbody>
                  <?php
                    $completed_list = array_filter($admin_bookings, fn($b) => $b['status'] === 'Completed');
                  ?>
                  <?php if (empty($completed_list)): ?>
                    <tr><td colspan="8" style="text-align:center; padding:2rem; color:#94a3b8;">No completed bookings yet.</td></tr>
                  <?php else: ?>
                    <?php foreach ($completed_list as $b): ?>
                      <tr>
                        <td><strong>#BK-<?= (int)$b['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($b['customer_name']) ?></td>
                        <td><?= htmlspecialchars($b['service_name']) ?></td>
                        <td><?= htmlspecialchars($b['problem_name']) ?></td>
                        <td><?= htmlspecialchars($b['provider_name']) ?></td>
                        <td><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
                        <td><strong>₹<?= number_format((float)$b['price'], 2) ?></strong></td>
                        <td><?= !empty($b['review_rating']) ? ('⭐ ' . number_format((float)$b['review_rating'], 1)) : 'Not yet rated' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="content-section" id="section-cancelled-bookings">
          <div class="page-header"><h1>❌ Cancelled & Declined Bookings</h1><p>Bookings that were cancelled or declined.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Problem</th><th>Provider</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                  <?php
                    $cancelled_list = array_filter($admin_bookings, fn($b) => in_array($b['status'], ['Cancelled', 'Rejected'], true));
                  ?>
                  <?php if (empty($cancelled_list)): ?>
                    <tr><td colspan="8" style="text-align:center; padding:2rem; color:#94a3b8;">No cancelled or declined bookings.</td></tr>
                  <?php else: ?>
                    <?php foreach ($cancelled_list as $b): ?>
                      <tr>
                        <td><strong>#BK-<?= (int)$b['booking_id'] ?></strong></td>
                        <td><?= htmlspecialchars($b['customer_name']) ?></td>
                        <td><?= htmlspecialchars($b['service_name']) ?></td>
                        <td><?= htmlspecialchars($b['problem_name']) ?></td>
                        <td><?= htmlspecialchars($b['provider_name']) ?></td>
                        <td><?= date('M d, Y', strtotime($b['booking_date'])) ?></td>
                        <td>₹<?= number_format((float)$b['price'], 2) ?></td>
                        <td><span class="badge-status cancelled"><?= htmlspecialchars($b['status']) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== REVIEWS & RATINGS ==================== -->
        <div class="content-section" id="section-reviews">
          <div class="page-header">
            <h1>⭐ View Reviews</h1>
            <p>All customer reviews and moderation controls.</p>
          </div>
          <div class="reviews-grid">
            <?php if (empty($admin_reviews)): ?>
              <div class="empty-state-card" style="text-align: center; padding: 3rem 1.5rem; background: var(--card-bg, #fff); border-radius: 16px; border: 1px dashed var(--border-color, #e2e8f0); grid-column: 1 / -1;">
                <i class="fa-regular fa-star" style="font-size: 2.5rem; color: #94a3b8; margin-bottom: 0.75rem; display: block;"></i>
                <h4 style="color: var(--text-dark, #1e293b); margin-bottom: 0.5rem; font-size: 1.1rem;">No Reviews Found</h4>
                <p style="color: var(--text-muted, #64748b); font-size: 0.9rem; margin: 0;">Customer reviews will appear here once submitted for completed bookings.</p>
              </div>
            <?php else: ?>
              <?php foreach ($admin_reviews as $rev): 
                $c_name = !empty($rev['customer_name']) ? $rev['customer_name'] : 'Customer';
                $p_name = !empty($rev['provider_name']) ? $rev['provider_name'] : 'Service Provider';
                $svc_name = !empty($rev['service_name']) ? $rev['service_name'] : 'HomeFix Service';
                $stars_count = max(1, min(5, (int)$rev['rating']));
                $rev_date = !empty($rev['created_at']) ? date('M d, Y', strtotime($rev['created_at'])) : 'Recent';
                $is_published = ($rev['status'] === 'Published');
              ?>
                <div class="review-card" id="reviewCard_<?php echo (int)$rev['review_id']; ?>">
                  <div class="review-header">
                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($c_name); ?>&background=random" alt="<?php echo htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8'); ?>">
                    <div>
                      <h4><?php echo htmlspecialchars($c_name, ENT_QUOTES, 'UTF-8'); ?></h4>
                      <span class="review-date"><?php echo htmlspecialchars($rev_date, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="review-stars">
                      <?php echo str_repeat('⭐', $stars_count); ?>
                    </div>
                  </div>
                  <p class="review-text">"<?php echo htmlspecialchars($rev['review_text'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"</p>
                  <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1rem; flex-wrap: wrap; gap: 0.5rem;">
                    <span class="review-service"><?php echo htmlspecialchars($svc_name . ' — ' . $p_name, ENT_QUOTES, 'UTF-8'); ?></span>
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                      <span class="badge-status <?php echo $is_published ? 'completed' : 'cancelled'; ?>" id="reviewBadge_<?php echo (int)$rev['review_id']; ?>">
                        <?php echo htmlspecialchars($rev['status'], ENT_QUOTES, 'UTF-8'); ?>
                      </span>
                      <button type="button" class="action-btn" id="reviewBtn_<?php echo (int)$rev['review_id']; ?>" 
                              style="border: 1px solid var(--border-color, #e2e8f0); border-radius: 6px; padding: 0.35rem 0.75rem; font-size: 0.8rem; cursor: pointer; background: #fff; font-weight: 500;"
                              onclick="adminToggleReviewStatus(<?php echo (int)$rev['review_id']; ?>, '<?php echo $is_published ? 'hide' : 'publish'; ?>')">
                        <?php if ($is_published): ?>
                          <i class="fa-solid fa-eye-slash" style="color: #dc2626;"></i> Hide
                        <?php else: ?>
                          <i class="fa-solid fa-eye" style="color: #16a34a;"></i> Publish
                        <?php endif; ?>
                      </button>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="content-section" id="section-provider-ratings">
          <div class="page-header">
            <h1>🏆 Provider Ratings</h1>
            <p>Providers ranked dynamically by genuine customer ratings.</p>
          </div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>Rank</th><th>Provider</th><th>Category</th><th>Avg Rating</th><th>Total Reviews</th></tr></thead>
                <tbody id="adminProviderRankingsTableBody">
                  <?php if (empty($admin_provider_rankings)): ?>
                    <tr><td colspan="5" style="text-align:center; padding:2.5rem; color:#94a3b8;"><i class="fa-solid fa-star-half-stroke" style="font-size:1.5rem; display:block; margin-bottom:0.5rem;"></i>No rated providers yet. Ratings will be calculated dynamically as genuine customer reviews are submitted.</td></tr>
                  <?php else: ?>
                    <?php foreach ($admin_provider_rankings as $idx => $pr): 
                      $rank_display = ($idx === 0) ? '🥇 1' : (($idx === 1) ? '🥈 2' : (($idx === 2) ? '🥉 3' : ($idx + 1)));
                    ?>
                      <tr>
                        <td><strong><?php echo $rank_display; ?></strong></td>
                        <td>
                          <div class="table-user">
                            <img src="<?php echo htmlspecialchars($pr['photo'] ?? ('https://ui-avatars.com/api/?name=' . urlencode($pr['name']) . '&background=random'), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($pr['name'], ENT_QUOTES, 'UTF-8'); ?>">
                            <span><?php echo htmlspecialchars($pr['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                          </div>
                        </td>
                        <td><?php echo htmlspecialchars($pr['category'] ?? 'General', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>⭐ <?php echo number_format($pr['avg_rating'], 1); ?></td>
                        <td><?php echo (int)$pr['review_count']; ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== OFFERS ==================== -->
        <div class="content-section" id="section-add-offer">
          <div class="page-header"><h1>📢 Add Offer</h1><p>Create a new promotional offer.</p></div>
          <div class="form-card">
            <div class="form-grid">
              <div class="form-group"><label>Offer Title</label><input type="text" placeholder="e.g. 20% Off Deep Cleaning"></div>
              <div class="form-group"><label>Discount (%)</label><input type="number" placeholder="e.g. 20"></div>
              <div class="form-group"><label>Service</label><select><option>All Services</option><option>Electrical</option><option>Plumbing</option><option>Cleaning</option><option>AC Repair</option></select></div>
              <div class="form-group"><label>Valid Till</label><input type="date"></div>
              <div class="form-group full-width"><label>Description</label><textarea placeholder="Describe the offer details..."></textarea></div>
            </div>
            <button class="btn-admin-primary">Create Offer</button>
          </div>
        </div>

        <div class="content-section" id="section-manage-offers">
          <div class="page-header"><h1>🏷️ Manage Offers</h1><p>View and manage all active offers.</p></div>
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead><tr><th>Offer</th><th>Service</th><th>Discount</th><th>Valid Till</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                  <tr><td>20% Off Deep Cleaning</td><td>Cleaning</td><td>20%</td><td>Sep 30, 2026</td><td><span class="badge-status completed">Active</span></td><td><button class="action-btn"><i class="fa-solid fa-pen"></i></button><button class="action-btn"><i class="fa-solid fa-trash"></i></button></td></tr>
                  <tr><td>Flat ₹100 Off First Booking</td><td>All Services</td><td>₹100</td><td>Dec 31, 2026</td><td><span class="badge-status completed">Active</span></td><td><button class="action-btn"><i class="fa-solid fa-pen"></i></button><button class="action-btn"><i class="fa-solid fa-trash"></i></button></td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== CONTACT MESSAGES ==================== -->
        <div class="content-section" id="section-contact-messages">
          <div class="page-header">
            <h1>📩 Contact Messages</h1>
            <p>View and manage all customer &amp; service provider inquiries, issues, and support requests.</p>
          </div>

          <!-- KPI Summary Cards -->
          <div class="stats-grid" style="margin-bottom: 2rem;">
            <!-- Total -->
            <div class="stat-card">
              <div class="stat-icon blue">
                <i class="fa-solid fa-inbox"></i>
              </div>
              <div class="stat-details">
                <h3 id="msgStatTotal">24</h3>
                <p>Total Messages</p>
              </div>
            </div>

            <!-- New -->
            <div class="stat-card">
              <div class="stat-icon green">
                <i class="fa-solid fa-sparkles"></i>
              </div>
              <div class="stat-details">
                <h3 id="msgStatNew">8</h3>
                <p>New Messages</p>
              </div>
            </div>

            <!-- Urgent -->
            <div class="stat-card">
              <div class="stat-icon magenta">
                <i class="fa-solid fa-triangle-exclamation"></i>
              </div>
              <div class="stat-details">
                <h3 id="msgStatUrgent">3</h3>
                <p>Urgent Messages</p>
              </div>
            </div>

            <!-- Resolved -->
            <div class="stat-card">
              <div class="stat-icon orange">
                <i class="fa-solid fa-circle-check"></i>
              </div>
              <div class="stat-details">
                <h3 id="msgStatResolved">13</h3>
                <p>Resolved Messages</p>
              </div>
            </div>
          </div>

          <!-- Search & Filter Bar -->
          <div class="filter-bar-card">
            <div class="filter-search-box">
              <i class="fa-solid fa-magnifying-glass"></i>
              <input type="text" id="adminMsgSearchInput" placeholder="Search by name, email, booking ID, subject...">
            </div>

            <div class="filter-selects-group">
              <!-- Status Filter -->
              <select id="adminMsgStatusFilter">
                <option value="All">All Statuses</option>
                <option value="New">New</option>
                <option value="Read">Read</option>
                <option value="In Progress">In Progress</option>
                <option value="Resolved">Resolved</option>
              </select>

              <!-- Priority Filter -->
              <select id="adminMsgPriorityFilter">
                <option value="All">All Priorities</option>
                <option value="Normal">Normal</option>
                <option value="Urgent">Urgent</option>
              </select>

              <!-- User Type Filter -->
              <select id="adminMsgUserTypeFilter">
                <option value="All">All User Types</option>
                <option value="Customer">Customer</option>
                <option value="Service Provider">Service Provider</option>
              </select>

              <!-- Reset Button -->
              <button id="adminMsgResetFilters" class="btn-filter-reset">
                <i class="fa-solid fa-rotate-left"></i> Reset
              </button>
            </div>
          </div>

          <!-- Messages Table -->
          <div class="table-card">
            <div class="table-responsive">
              <table class="admin-table">
                <thead>
                  <tr>
                    <th>Sender Name</th>
                    <th>Subject / Reason</th>
                    <th>User Type</th>
                    <th>Priority</th>
                    <th>Date Submitted</th>
                    <th>Status</th>
                    <th style="text-align: right;">Action</th>
                  </tr>
                </thead>
                <tbody id="adminMessagesTableBody">
                  <!-- Injected via JavaScript -->
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- ==================== REPORTS ==================== -->
        <div class="content-section" id="section-booking-report">
          <div class="page-header"><h1>📊 Booking Report</h1><p>Booking analytics and statistics.</p></div>
          <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-check-circle"></i></div><div class="stat-details"><h3>850</h3><p>Completed</p></div></div>
            <div class="stat-card"><div class="stat-icon orange"><i class="fa-solid fa-clock"></i></div><div class="stat-details"><h3>42</h3><p>Pending</p></div></div>
            <div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-spinner"></i></div><div class="stat-details"><h3>28</h3><p>In Progress</p></div></div>
            <div class="stat-card"><div class="stat-icon magenta"><i class="fa-solid fa-ban"></i></div><div class="stat-details"><h3>15</h3><p>Cancelled</p></div></div>
          </div>
          <div class="chart-card">
            <div class="card-header"><h3>Monthly Bookings</h3></div>
            <div class="chart-container"><canvas id="bookingChart"></canvas></div>
          </div>
        </div>

        <div class="content-section" id="section-provider-report">
          <div class="page-header"><h1>📈 Provider Report</h1><p>Provider performance analytics.</p></div>
          <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-user-check"></i></div><div class="stat-details"><h3>15</h3><p>Active Providers</p></div></div>
            <div class="stat-card"><div class="stat-icon orange"><i class="fa-solid fa-user-clock"></i></div><div class="stat-details"><h3>3</h3><p>Pending Approval</p></div></div>
            <div class="stat-card">
              <div class="stat-icon blue"><i class="fa-solid fa-star"></i></div>
              <div class="stat-details">
                <h3 id="adminPlatformAvgRating"><?php echo ($platform_rating_data['review_count'] > 0) ? ('⭐ ' . number_format($platform_rating_data['avg_rating'], 1)) : 'Not yet rated'; ?></h3>
                <p id="adminPlatformReviewCount">Avg Rating (<?php echo (int)$platform_rating_data['review_count']; ?> reviews)</p>
              </div>
            </div>
            <div class="stat-card"><div class="stat-icon magenta"><i class="fa-solid fa-indian-rupee-sign"></i></div><div class="stat-details"><h3>₹18,200</h3><p>Provider Payouts</p></div></div>
          </div>
          <div class="chart-card">
            <div class="card-header"><h3>Top Providers by Jobs</h3></div>
            <div class="chart-container"><canvas id="providerChart"></canvas></div>
          </div>
        </div>

        <!-- ==================== SETTINGS ==================== -->
        <div class="content-section" id="section-admin-profile">
          <div class="page-header"><h1>⚙️ Admin Profile</h1><p>Update your admin profile settings.</p></div>

          <?php if (isset($_GET['profile_updated']) && $_GET['profile_updated'] === '1'): ?>
            <div class="alert-box alert-success" style="background:#dcfce7; color:#15803d; border:1px solid #bbf7d0; padding:0.85rem 1.25rem; border-radius:10px; margin-bottom:1.5rem; display:flex; align-items:center; gap:0.6rem; font-weight:500;">
              <i class="fa-solid fa-circle-check"></i> Profile name updated successfully!
            </div>
          <?php elseif (isset($_GET['profile_error'])): ?>
            <div class="alert-box alert-error" style="background:#fee2e2; color:#dc2626; border:1px solid #fca5a5; padding:0.85rem 1.25rem; border-radius:10px; margin-bottom:1.5rem; display:flex; align-items:center; gap:0.6rem; font-weight:500;">
              <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($_GET['profile_error'], ENT_QUOTES, 'UTF-8'); ?>
            </div>
          <?php endif; ?>

          <div class="form-card">
            <!-- Visible Profile Summary: ONLY default avatar and admin name -->
            <div class="detail-header" style="margin-bottom: 2rem;">
              <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin_db_name); ?>&background=cc3a63&color=fff&size=80" alt="<?php echo htmlspecialchars($admin_db_name, ENT_QUOTES, 'UTF-8'); ?>">
              <div>
                <h3 style="margin:0; font-size:1.35rem; color:var(--text-dark);"><?php echo htmlspecialchars($admin_db_name, ENT_QUOTES, 'UTF-8'); ?></h3>
              </div>
            </div>

            <!-- Profile Edit Form (POST with CSRF protection) -->
            <form action="admin_update_profile.php" method="POST">
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

              <div class="form-grid">
                <div class="form-group">
                  <label for="adminNameInput">Full Name *</label>
                  <input type="text" id="adminNameInput" name="admin_name" value="<?php echo htmlspecialchars($admin_db_name, ENT_QUOTES, 'UTF-8'); ?>" required minlength="2" maxlength="100" style="background:#fff; border:1px solid var(--border-color); font-weight:500;">
                </div>
                <div class="form-group">
                  <label>Email</label>
                  <input type="email" value="<?php echo htmlspecialchars($admin_db_email, ENT_QUOTES, 'UTF-8'); ?>" readonly style="background:#f8fafc; cursor:not-allowed;" title="Email cannot be changed">
                </div>
                <div class="form-group">
                  <label>Phone</label>
                  <input type="tel" value="<?php echo htmlspecialchars($admin_db_phone, ENT_QUOTES, 'UTF-8'); ?>" readonly style="background:#f8fafc; cursor:not-allowed;" title="Phone cannot be changed">
                </div>
                <div class="form-group">
                  <label>Role</label>
                  <input type="text" value="Administrator" readonly style="background:#f8fafc; cursor:not-allowed;" title="Role cannot be changed">
                </div>
              </div>

              <div style="margin-top: 1.5rem; display:flex; align-items:center; gap:1rem;">
                <button type="submit" class="btn btn-primary" style="background:var(--primary-color); color:#fff; border:none; padding:0.75rem 1.75rem; border-radius:8px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:0.5rem; font-family:'Poppins',sans-serif; font-size:0.95rem;">
                  <i class="fa-solid fa-floppy-disk"></i> Save Changes
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- Admin Footer -->
        <footer class="admin-footer">
          <p>&copy; 2026 HomeFix Admin. All rights reserved.</p>
          <div class="footer-links">
            <a href="#">Privacy Policy</a>
            <a href="#">Terms of Service</a>
            <a href="#">Support</a>
          </div>
        </footer>
      </main>
    </div>
  </div>

  <!-- Message Detail Modal -->
  <div class="admin-modal-overlay" id="adminMessageDetailModal">
    <div class="admin-modal-box">
      <div class="admin-modal-header">
        <h3><i class="fa-solid fa-envelope-open" style="color: var(--primary-color);"></i> Contact Message Details</h3>
        <button class="admin-modal-close" id="adminMsgModalCloseBtn">&times;</button>
      </div>

      <div class="admin-modal-body" id="adminMsgModalBody">
        <!-- Injected via JavaScript -->
      </div>

      <div class="admin-modal-footer" id="adminMsgModalFooter">
        <!-- Status Action Buttons Injected via JavaScript -->
      </div>
    </div>
  </div>

  <!-- Hidden Secure Logout Form (POST only, CSRF-protected) -->
  <form id="adminLogoutForm" action="logout.php" method="POST" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
  </form>

  <script>
    window.HomeFixConfig = {
      remainingSeconds: <?php echo (int)$server_remaining_seconds; ?>,
      csrfToken: "<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>",
      keepaliveEndpoint: "admin_keepalive.php",
      logoutEndpoint: "logout.php",
      loginUrl: "login.php?timeout=1",
      providers: <?php echo json_encode($admin_providers_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>
    };
  </script>
  <script src="js/admin_timer.js"></script>
  <script src="js/admin.js?v=2.0"></script>
  <script>
    // Restore active section if returned from adding a service or updating profile
    document.addEventListener('DOMContentLoaded', function () {
      const urlParams = new URLSearchParams(window.location.search);
      const sectionParam = urlParams.get('section');
      const savedSection = sectionParam || sessionStorage.getItem('activeAdminSection');
      if (savedSection) {
        sessionStorage.removeItem('activeAdminSection');
        const link = document.querySelector(`.sidebar-link[data-section="${savedSection}"]`);
        if (link) {
          link.click();
          const parentGroup = link.closest('.sidebar-group');
          if (parentGroup) parentGroup.classList.add('open');
        }
      }
    });
  </script>

</body>

</html>