<?php
/**
 * HomeFix - Dynamic Ratings & Reviews Calculation Engine
 * 
 * Procedural MySQLi helper library for calculating provider average ratings,
 * review counts, latest customer feedback, and provider rankings.
 * Strictly queries the MySQL `reviews` table where status = 'Published'.
 * Displays 'Not yet rated' for unreviewed providers. Never substitutes fake ratings.
 */

if (!defined('HOMEFIX_REVIEW_HELPERS_LOADED')) {
    define('HOMEFIX_REVIEW_HELPERS_LOADED', true);
}

/**
 * Calculates real-time average rating and published review count for a single provider.
 *
 * @param mysqli $conn
 * @param int $provider_id
 * @return array ['avg_rating' => float|null, 'review_count' => int, 'display_rating' => string, 'stars' => string, 'is_rated' => bool]
 */
function homefix_get_provider_rating(mysqli $conn, int $provider_id): array {
    if ($provider_id <= 0) {
        return [
            'avg_rating'     => null,
            'rating'         => 0.0,
            'review_count'   => 0,
            'total_reviews'  => 0,
            'display_rating' => 'Not yet rated',
            'stars'          => '',
            'is_rated'       => false
        ];
    }

    $stmt = mysqli_prepare($conn, "SELECT AVG(rating) as avg_rat, COUNT(*) as rev_cnt FROM reviews WHERE provider_id = ? AND status = 'Published'");
    if (!$stmt) {
        return [
            'avg_rating'     => null,
            'rating'         => 0.0,
            'review_count'   => 0,
            'total_reviews'  => 0,
            'display_rating' => 'Not yet rated',
            'stars'          => '',
            'is_rated'       => false
        ];
    }

    mysqli_stmt_bind_param($stmt, "i", $provider_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    $cnt = (int)($row['rev_cnt'] ?? 0);
    if ($cnt > 0 && !empty($row['avg_rat'])) {
        $avg = round((float)$row['avg_rat'], 1);
        return [
            'avg_rating'     => $avg,
            'rating'         => $avg,
            'review_count'   => $cnt,
            'total_reviews'  => $cnt,
            'display_rating' => number_format($avg, 1) . ' / 5',
            'stars'          => str_repeat('⭐', max(1, min(5, (int)round($avg)))),
            'is_rated'       => true
        ];
    }

    return [
        'avg_rating'     => null,
        'rating'         => 0.0,
        'review_count'   => 0,
        'total_reviews'  => 0,
        'display_rating' => 'Not yet rated',
        'stars'          => '',
        'is_rated'       => false
    ];
}

/**
 * Bulk calculates ratings for an array of provider IDs in a single query.
 *
 * @param mysqli $conn
 * @param array $provider_ids
 * @return array Keyed by provider_id => ['avg_rating' => float|null, 'review_count' => int, ...]
 */
function homefix_get_providers_ratings_bulk(mysqli $conn, array $provider_ids = []): array {
    $results = [];
    $clean_ids = [];
    foreach ($provider_ids as $id) {
        $int_id = (int)$id;
        if ($int_id > 0) {
            $clean_ids[$int_id] = $int_id;
        }
    }

    if (!empty($clean_ids)) {
        $id_list = implode(',', $clean_ids);
        $sql = "SELECT provider_id, AVG(rating) as avg_rat, COUNT(*) as rev_cnt 
                FROM reviews 
                WHERE status = 'Published' AND provider_id IN ($id_list) 
                GROUP BY provider_id";
    } else {
        $sql = "SELECT provider_id, AVG(rating) as avg_rat, COUNT(*) as rev_cnt 
                FROM reviews 
                WHERE status = 'Published' 
                GROUP BY provider_id";
    }

    $q_res = mysqli_query($conn, $sql);
    if ($q_res) {
        while ($row = mysqli_fetch_assoc($q_res)) {
            $p_id = (int)$row['provider_id'];
            $cnt = (int)$row['rev_cnt'];
            $avg = ($cnt > 0 && !empty($row['avg_rat'])) ? round((float)$row['avg_rat'], 1) : null;
            $results[$p_id] = [
                'avg_rating'     => $avg,
                'rating'         => ($avg !== null) ? $avg : 0.0,
                'review_count'   => $cnt,
                'total_reviews'  => $cnt,
                'display_rating' => ($avg !== null) ? (number_format($avg, 1) . ' / 5') : 'Not yet rated',
                'stars'          => ($avg !== null) ? str_repeat('⭐', max(1, min(5, (int)round($avg)))) : '',
                'is_rated'       => ($cnt > 0)
            ];
        }
        mysqli_free_result($q_res);
    }

    // Default unrated fallback for all requested IDs
    foreach ($clean_ids as $pid) {
        if (!isset($results[$pid])) {
            $results[$pid] = [
                'avg_rating'     => null,
                'rating'         => 0.0,
                'review_count'   => 0,
                'total_reviews'  => 0,
                'display_rating' => 'Not yet rated',
                'stars'          => '',
                'is_rated'       => false
            ];
        }
    }

    return $results;
}

/**
 * Retrieves the latest Published reviews for the public homepage or reviews feed.
 *
 * @param mysqli $conn
 * @param int $limit
 * @return array
 */
function homefix_get_latest_reviews(mysqli $conn, int $limit = 6): array {
    $limit = max(1, min(50, $limit));
    $reviews = [];

    $sql = "SELECT r.review_id, r.booking_id, r.rating, r.review_text, r.created_at, r.status,
                   u.user_id, u.name as customer_name,
                   p.provider_id, p.name as provider_name, p.bio as provider_bio,
                   COALESCE(s.service_name, sp.problem_name, 'Home Service') AS booked_service_name
            FROM reviews r
            LEFT JOIN users u ON r.user_id = u.user_id
            LEFT JOIN providers p ON r.provider_id = p.provider_id
            LEFT JOIN bookings b ON r.booking_id = b.booking_id
            LEFT JOIN service_problems sp ON b.problem_id = sp.problem_id
            LEFT JOIN services s ON sp.service_id = s.service_id
            WHERE r.status = 'Published'
            ORDER BY r.created_at DESC, r.review_id DESC
            LIMIT ?";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, "i", $limit);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            // Privacy-safe customer name (first name + optional last initial)
            $raw_name = trim($row['customer_name'] ?? 'Customer');
            $name_parts = preg_split('/\s+/', $raw_name);
            $first_name = $name_parts[0] ?? 'Verified';
            $last_initial = (isset($name_parts[1]) && mb_strlen($name_parts[1]) > 0) ? (' ' . mb_substr($name_parts[1], 0, 1) . '.') : '';
            $display_name = htmlspecialchars($first_name . $last_initial, ENT_QUOTES, 'UTF-8');

            // Actual booked service category from joined tables
            $service_category = !empty($row['booked_service_name']) ? (string)$row['booked_service_name'] : 'Home Service';
            if ($service_category === 'Home Service' && !empty($row['provider_bio'])) {
                $bio_arr = json_decode($row['provider_bio'], true);
                if (is_array($bio_arr) && !empty($bio_arr['services'][0])) {
                    $service_category = (string)$bio_arr['services'][0];
                }
            }

            $date_str = !empty($row['created_at']) ? date('M j, Y', strtotime($row['created_at'])) : 'Recent';
            $rating_val = max(1, min(5, (int)$row['rating']));

            $reviews[] = [
                'review_id'        => (int)$row['review_id'],
                'booking_id'       => (int)$row['booking_id'],
                'rating'           => $rating_val,
                'stars'            => str_repeat('⭐', $rating_val),
                'review_text'      => (string)$row['review_text'],
                'customer_display' => $display_name,
                'customer_name'    => $raw_name,
                'first_name'       => $first_name,
                'provider_id'      => (int)$row['provider_id'],
                'provider_name'    => (string)($row['provider_name'] ?? 'HomeFix Provider'),
                'service_category' => $service_category,
                'date'             => $date_str,
                'created_at'       => $row['created_at']
            ];
        }
        mysqli_free_result($res);
    }
    mysqli_stmt_close($stmt);

    return $reviews;
}

/**
 * Retrieves reviews for a specific provider.
 *
 * @param mysqli $conn
 * @param int $provider_id
 * @param int $limit
 * @param bool $published_only
 * @return array
 */
function homefix_get_provider_reviews(mysqli $conn, int $provider_id, int $limit = 50, bool $published_only = true): array {
    $limit = max(1, min(100, $limit));
    $status_clause = $published_only ? "AND r.status = 'Published'" : "";
    $reviews = [];

    $sql = "SELECT r.review_id, r.booking_id, r.rating, r.review_text, r.created_at, r.status,
                   u.user_id, u.name as customer_name
            FROM reviews r
            LEFT JOIN users u ON r.user_id = u.user_id
            WHERE r.provider_id = ? $status_clause
            ORDER BY r.review_id DESC
            LIMIT ?";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, "ii", $provider_id, $limit);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $raw_name = trim($row['customer_name'] ?? 'Customer');
            $date_str = !empty($row['created_at']) ? date('M j, Y', strtotime($row['created_at'])) : 'Recent';
            $reviews[] = [
                'review_id'     => (int)$row['review_id'],
                'booking_id'    => (int)$row['booking_id'],
                'rating'        => (int)$row['rating'],
                'stars'         => str_repeat('⭐', max(1, min(5, (int)$row['rating']))),
                'review_text'   => (string)$row['review_text'],
                'customer_name' => $raw_name,
                'status'        => $row['status'],
                'date'          => $date_str,
                'created_at'    => $row['created_at']
            ];
        }
        mysqli_free_result($res);
    }
    mysqli_stmt_close($stmt);

    return $reviews;
}

/**
 * Calculates platform-wide overall average rating and total published review count.
 *
 * @param mysqli $conn
 * @return array ['avg_rating' => float|null, 'total_reviews' => int, 'display' => string]
 */
function homefix_get_platform_rating(mysqli $conn): array {
    $res = mysqli_query($conn, "SELECT AVG(rating) as avg_rat, COUNT(*) as cnt FROM reviews WHERE status = 'Published'");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        $cnt = (int)$row['cnt'];
        if ($cnt > 0 && !empty($row['avg_rat'])) {
            $avg = round((float)$row['avg_rat'], 1);
            return [
                'avg_rating'    => $avg,
                'total_reviews' => $cnt,
                'review_count'  => $cnt,
                'display'       => number_format($avg, 1) . ' / 5'
            ];
        }
    }

    return [
        'avg_rating'    => null,
        'total_reviews' => 0,
        'review_count'  => 0,
        'display'       => 'Not yet rated'
    ];
}

/**
 * Retrieves provider ranking based on real database ratings and published review volume.
 *
 * @param mysqli $conn
 * @param int $limit
 * @return array
 */
function homefix_get_provider_rankings(mysqli $conn, int $limit = 20): array {
    $limit = max(1, min(100, $limit));
    $rankings = [];

    $sql = "SELECT p.provider_id, p.name, p.experience, p.bio, p.status,
                   AVG(r.rating) as avg_rat,
                   COUNT(r.review_id) as total_reviews
            FROM providers p
            LEFT JOIN reviews r ON p.provider_id = r.provider_id AND r.status = 'Published'
            WHERE p.status = 'Approved'
            GROUP BY p.provider_id
            ORDER BY total_reviews DESC, avg_rat DESC, p.experience DESC
            LIMIT ?";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, "i", $limit);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    if ($res) {
        $rank = 1;
        while ($row = mysqli_fetch_assoc($res)) {
            $medals = [1 => '🥇 1', 2 => '🥈 2', 3 => '🥉 3'];
            $rank_display = $medals[$rank] ?? ("# " . $rank);

            $primary_service = 'General Service';
            if (!empty($row['bio'])) {
                $bio_data = json_decode($row['bio'], true);
                if (is_array($bio_data) && !empty($bio_data['services'][0])) {
                    $primary_service = (string)$bio_data['services'][0];
                }
            }

            $total_rev = (int)$row['total_reviews'];
            $avg_rat = ($total_rev > 0 && !empty($row['avg_rat'])) ? round((float)$row['avg_rat'], 1) : null;

            $rankings[] = [
                'rank'            => $rank,
                'rank_display'    => $rank_display,
                'provider_id'     => (int)$row['provider_id'],
                'name'            => (string)$row['name'],
                'service'         => $primary_service,
                'avg_rating'      => $avg_rat,
                'display_rating'  => ($avg_rat !== null) ? ('⭐ ' . number_format($avg_rat, 1)) : 'Not yet rated',
                'total_reviews'   => $total_rev,
                'experience'      => (int)$row['experience']
            ];
            $rank++;
        }
        mysqli_free_result($res);
    }
    mysqli_stmt_close($stmt);

    return $rankings;
}
