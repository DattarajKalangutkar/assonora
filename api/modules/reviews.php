<?php
declare(strict_types=1);

function reviews_handle(string $method, ?string $segment): never
{
    if ($method === 'GET' && $segment === null) {
        $providerId = api_positive_id(isset($_GET['provider_id']) ? (string)$_GET['provider_id'] : null);
        if ($providerId === null) {
            api_error(422, 'Choose a provider to see their reviews.');
        }
        api_success(api_rows(
            'SELECT r.id, r.rating, r.review_text, r.created_at, u.full_name AS customer_name
             FROM reviews r JOIN users u ON u.id = r.customer_id
             WHERE r.provider_id = ? ORDER BY r.created_at DESC LIMIT 100', 'i', [$providerId]
        ));
    }
    if ($method === 'POST' && $segment === null) {
        $user = api_authenticate();
        api_require_role($user, ['customer']);
        $input = api_json_input();
        $bookingId = filter_var($input['booking_id'] ?? null, FILTER_VALIDATE_INT);
        $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT);
        $reviewText = api_text($input, 'review_text', 1000);
        if (!$bookingId || !$rating || $rating < 1 || $rating > 5) {
            api_error(422, 'Choose a completed booking and a rating from 1 to 5.');
        }
        $booking = api_row("SELECT id, provider_id FROM bookings WHERE id = ? AND customer_id = ? AND status = 'completed'", 'ii', [(int)$bookingId, (int)$user['id']]);
        if (!$booking) {
            api_error(409, 'Reviews are available after your booking is completed.');
        }
        try {
            api_query('INSERT INTO reviews (booking_id, customer_id, provider_id, rating, review_text) VALUES (?, ?, ?, ?, ?)', 'iiiis', [(int)$bookingId, (int)$user['id'], (int)$booking['provider_id'], (int)$rating, $reviewText]);
        } catch (mysqli_sql_exception $exception) {
            if ((int)$exception->getCode() === 1062) {
                api_error(409, 'You have already reviewed this booking.');
            }
            throw $exception;
        }
        api_create_notification((int)$booking['provider_id'], 'New customer review', $user['full_name'] . ' left a review for a completed booking.', 'review_created', (int)$bookingId);
        api_success(['id' => api_db()->insert_id], 201);
    }
    api_error(405, 'This review action is not available.');
}
