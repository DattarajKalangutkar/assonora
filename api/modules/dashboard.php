<?php
declare(strict_types=1);

function dashboard_handle(string $method, ?string $action): never
{
    if ($method !== 'GET' || $action !== null) {
        api_error(405, 'This dashboard action is not available.');
    }
    $user = api_authenticate();
    if ($user['role'] === 'admin') {
        $counts = api_row(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE status = 'active') AS users,
                (SELECT COUNT(*) FROM provider_profiles p JOIN users u ON u.id = p.user_id WHERE u.status = 'active' AND p.verification_status = 'verified') AS providers,
                (SELECT COUNT(*) FROM bookings) AS bookings,
                (SELECT COALESCE(ROUND(AVG(rating), 1), 0) FROM reviews) AS average_rating,
                (SELECT COUNT(*) FROM provider_profiles WHERE verification_status = 'pending') AS pending_providers,
                (SELECT COUNT(*) FROM community_reports WHERE status IN ('submitted','in_progress')) AS open_reports"
        );
        $activity = [];
        foreach (api_rows("SELECT id, full_name AS title, created_at FROM users WHERE role = 'provider' ORDER BY created_at DESC LIMIT 5") as $row) {
            $activity[] = ['type' => 'provider_registered', 'title' => 'New provider registration', 'detail' => $row['title'], 'created_at' => $row['created_at']];
        }
        foreach (api_rows('SELECT id, booking_code AS title, created_at FROM bookings ORDER BY created_at DESC LIMIT 5') as $row) {
            $activity[] = ['type' => 'booking_created', 'title' => 'New booking request', 'detail' => $row['title'], 'created_at' => $row['created_at']];
        }
        foreach (api_rows('SELECT id, review_text AS title, created_at FROM reviews ORDER BY created_at DESC LIMIT 5') as $row) {
            $activity[] = ['type' => 'review_created', 'title' => 'New customer review', 'detail' => $row['title'] ?: 'A customer left a review.', 'created_at' => $row['created_at']];
        }
        usort($activity, static fn (array $first, array $second): int => strcmp($second['created_at'], $first['created_at']));
        $start = gmdate('Y-m-01 00:00:00', strtotime('first day of -5 months'));
        $growthRows = api_rows(
            'SELECT DATE_FORMAT(created_at, \'%Y-%m\') AS month, COUNT(*) AS total FROM users WHERE created_at >= ? GROUP BY DATE_FORMAT(created_at, \'%Y-%m\') ORDER BY month',
            's', [$start]
        );
        $growth = [];
        $month = new DateTimeImmutable('first day of -5 months', new DateTimeZone('UTC'));
        for ($index = 0; $index < 6; $index++) {
            $key = $month->format('Y-m');
            $growth[$key] = ['month' => $month->format('M'), 'users' => 0];
            $month = $month->modify('+1 month');
        }
        foreach ($growthRows as $row) {
            if (isset($growth[$row['month']])) {
                $growth[$row['month']]['users'] = (int)$row['total'];
            }
        }
        api_success([
            'role' => 'admin',
            'summary' => $counts,
            'growth' => array_values($growth),
            'pending_providers' => api_rows(
                "SELECT u.id, u.full_name, u.email, u.phone, p.business_name, p.service_area, p.created_at
                 FROM provider_profiles p JOIN users u ON u.id = p.user_id WHERE p.verification_status = 'pending'
                 ORDER BY p.created_at ASC LIMIT 10"
            ),
            'recent_activity' => array_slice($activity, 0, 10),
        ]);
    }

    if ($user['role'] === 'provider') {
        $id = (int)$user['id'];
        $summary = api_row(
            'SELECT
                (SELECT COUNT(*) FROM provider_profile_views WHERE provider_id = ? AND viewed_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY) AS profile_views_30_days,
                (SELECT COUNT(*) FROM bookings WHERE provider_id = ?) AS service_requests,
                (SELECT COUNT(*) FROM bookings WHERE provider_id = ? AND status = \'completed\') AS completed_bookings,
                (SELECT COALESCE(ROUND(AVG(rating), 1), 0) FROM reviews WHERE provider_id = ?) AS average_rating,
                (SELECT COUNT(*) FROM bookings WHERE provider_id = ? AND status = \'requested\') AS awaiting_response',
            'iiiii', [$id, $id, $id, $id, $id]
        );
        $requests = api_rows(
            'SELECT b.id, b.booking_code, cu.full_name AS customer_name, cu.phone AS customer_phone,
                    (SELECT GROUP_CONCAT(bs.service_name ORDER BY bs.id SEPARATOR \', \') FROM booking_services bs WHERE bs.booking_id = b.id) AS service_name,
                    (SELECT CASE WHEN SUM(bs.rate_type = \'inspection_required\') > 0 THEN NULL ELSE SUM(bs.rate) END FROM booking_services bs WHERE bs.booking_id = b.id) AS service_total,
                    (SELECT CASE WHEN SUM(bs.rate_type = \'inspection_required\') > 0 THEN \'to_be_confirmed\' WHEN SUM(bs.rate_type = \'starting_from\') > 0 THEN \'starting_from\' ELSE \'fixed\' END FROM booking_services bs WHERE bs.booking_id = b.id) AS service_total_type,
                    b.preferred_at, b.service_address, b.status, b.created_at
             FROM bookings b JOIN users cu ON cu.id = b.customer_id WHERE b.provider_id = ? ORDER BY b.created_at DESC LIMIT 8',
            'i', [$id]
        );
        $profile = api_row('SELECT verification_status, availability_status FROM provider_profiles WHERE user_id = ?', 'i', [$id]);
        api_success(['role' => 'provider', 'summary' => $summary, 'profile' => $profile, 'recent_requests' => $requests]);
    }

    $summary = api_row(
        'SELECT COUNT(*) AS total_bookings,
                SUM(status IN (\'requested\', \'accepted\', \'on_the_way\', \'in_progress\')) AS active_bookings,
                SUM(status = \'completed\') AS completed_bookings
         FROM bookings WHERE customer_id = ?', 'i', [(int)$user['id']]
    );
    $recentBookings = api_rows(
        'SELECT b.id, b.booking_code, u.full_name AS provider_name,
                (SELECT GROUP_CONCAT(bs.service_name ORDER BY bs.id SEPARATOR \', \') FROM booking_services bs WHERE bs.booking_id = b.id) AS service_name,
                (SELECT CASE WHEN SUM(bs.rate_type = \'inspection_required\') > 0 THEN NULL ELSE SUM(bs.rate) END FROM booking_services bs WHERE bs.booking_id = b.id) AS service_total,
                (SELECT CASE WHEN SUM(bs.rate_type = \'inspection_required\') > 0 THEN \'to_be_confirmed\' WHEN SUM(bs.rate_type = \'starting_from\') > 0 THEN \'starting_from\' ELSE \'fixed\' END FROM booking_services bs WHERE bs.booking_id = b.id) AS service_total_type,
                b.preferred_at, b.status, b.agreed_rate
         FROM bookings b JOIN users u ON u.id = b.provider_id WHERE b.customer_id = ? ORDER BY b.created_at DESC LIMIT 8',
        'i', [(int)$user['id']]
    );
    api_success(['role' => 'customer', 'summary' => $summary, 'recent_bookings' => $recentBookings]);
}
