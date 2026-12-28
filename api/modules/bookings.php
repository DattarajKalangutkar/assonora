<?php
declare(strict_types=1);

function bookings_handle(string $method, ?string $segment, ?string $action): never
{
    $user = api_authenticate();
    $bookingId = api_positive_id($segment);

    if ($method === 'POST' && $segment === null) {
        api_require_role($user, ['customer']);
        $input = api_json_input();
        $providerId = filter_var($input['provider_id'] ?? null, FILTER_VALIDATE_INT);
        $requestedServiceIds = $input['provider_service_ids'] ?? (isset($input['provider_service_id']) ? [$input['provider_service_id']] : []);
        $description = api_text($input, 'problem_description', 4000, true);
        $address = api_text($input, 'service_address', 255, true);
        $preferredAt = api_text($input, 'preferred_at', 32, true);
        $customerPhotoPath = null;
        $requestedDate = date_create($preferredAt, new DateTimeZone('Asia/Kolkata'));
        if (!$providerId || !is_array($requestedServiceIds) || count($requestedServiceIds) < 1 || count($requestedServiceIds) > 20 || !$requestedDate || $requestedDate->getTimestamp() < time() - 60) {
            api_error(422, 'Choose a valid provider, at least one service and a future appointment time.');
        }
        $serviceIds = [];
        foreach ($requestedServiceIds as $requestedServiceId) {
            $serviceId = filter_var($requestedServiceId, FILTER_VALIDATE_INT);
            if (!$serviceId || in_array((int)$serviceId, $serviceIds, true)) {
                api_error(422, 'Choose each provider service only once.');
            }
            $serviceIds[] = (int)$serviceId;
        }
        $servicePlaceholders = implode(',', array_fill(0, count($serviceIds), '?'));
        $serviceRows = api_rows(
            "SELECT ps.id, ps.provider_id, ps.rate, ps.rate_type, s.name AS service_name
             FROM provider_services ps JOIN services s ON s.id = ps.service_id AND s.is_active = 1
             JOIN users u ON u.id = ps.provider_id
             JOIN provider_profiles p ON p.user_id = u.id
             WHERE ps.provider_id = ? AND ps.id IN ({$servicePlaceholders}) AND ps.is_active = 1
               AND u.status = 'active' AND p.verification_status = 'verified' AND p.availability_status <> 'unavailable'",
            'i' . str_repeat('i', count($serviceIds)),
            array_merge([(int)$providerId], $serviceIds)
        );
        if (count($serviceRows) !== count($serviceIds)) {
            api_error(404, 'That provider or service is not currently available.');
        }
        $servicesById = [];
        foreach ($serviceRows as $serviceRow) {
            $servicesById[(int)$serviceRow['id']] = $serviceRow;
        }
        $services = array_map(static fn (int $serviceId): array => $servicesById[$serviceId], $serviceIds);
        $quotedTotal = 0.0;
        $hasStartingPrice = false;
        $hasInspectionPrice = false;
        foreach ($services as $service) {
            $quotedTotal += (float)$service['rate'];
            $hasStartingPrice = $hasStartingPrice || $service['rate_type'] === 'starting_from';
            $hasInspectionPrice = $hasInspectionPrice || $service['rate_type'] === 'inspection_required';
        }
        $quotedTotal = $hasInspectionPrice ? null : round($quotedTotal, 2);
        $agreedRate = !$hasInspectionPrice && !$hasStartingPrice ? $quotedTotal : null;
        if (isset($input['customer_photo_upload_id'])) {
            $uploadId = filter_var($input['customer_photo_upload_id'], FILTER_VALIDATE_INT);
            $upload = $uploadId ? api_row("SELECT id FROM uploads WHERE id = ? AND owner_id = ? AND purpose = 'service_request'", 'ii', [(int)$uploadId, (int)$user['id']]) : null;
            if (!$upload) {
                api_error(422, 'Choose a service photo that you uploaded to this account.');
            }
            $customerPhotoPath = api_upload_url((int)$uploadId);
        }
        $code = 'ASO-' . strtoupper(bin2hex(random_bytes(5)));
        api_db()->begin_transaction();
        try {
            api_query(
                'INSERT INTO bookings (booking_code, customer_id, provider_id, provider_service_id, problem_description, service_address, preferred_at, agreed_rate, customer_photo_path, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                'siiisssds', [$code, (int)$user['id'], (int)$providerId, $serviceIds[0], $description, $address, $requestedDate->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $agreedRate, $customerPhotoPath]
            );
            $newId = (int)api_db()->insert_id;
            foreach ($services as $service) {
                api_query(
                    'INSERT INTO booking_services (booking_id, provider_service_id, service_name, rate, rate_type) VALUES (?, ?, ?, ?, ?)',
                    'iisds', [$newId, (int)$service['id'], $service['service_name'], (float)$service['rate'], $service['rate_type']]
                );
            }
            api_db()->commit();
        } catch (Throwable $exception) {
            api_db()->rollback();
            throw $exception;
        }
        api_create_notification((int)$providerId, 'New service request', $user['full_name'] . ' requested a service. Open your bookings to respond.', 'booking_requested', $newId);
        api_success(['id' => $newId, 'booking_code' => $code, 'status' => 'requested', 'agreed_rate' => $agreedRate, 'service_total' => $quotedTotal, 'service_total_type' => $hasInspectionPrice ? 'to_be_confirmed' : ($hasStartingPrice ? 'starting_from' : 'fixed')], 201);
    }

    if ($method === 'GET' && $segment === null) {
        if ($user['role'] === 'admin') {
            $bookings = api_rows(
                'SELECT b.id, b.booking_code, b.customer_id, cu.full_name AS customer_name, b.provider_id, pu.full_name AS provider_name, '
                . bookings_service_names_sql() . ' AS service_name, b.preferred_at, b.agreed_rate, '
                . bookings_service_total_sql() . ' AS service_total, ' . bookings_service_total_type_sql() . ' AS service_total_type, b.status, b.created_at
                 FROM bookings b JOIN users cu ON cu.id = b.customer_id JOIN users pu ON pu.id = b.provider_id
                 ORDER BY b.created_at DESC LIMIT 200'
            );
        } elseif ($user['role'] === 'provider') {
            $bookings = api_rows(
                'SELECT b.id, b.booking_code, b.customer_id, cu.full_name AS customer_name, cu.phone AS customer_phone, '
                . bookings_service_names_sql() . ' AS service_name, b.problem_description, b.service_address, b.preferred_at, b.agreed_rate, '
                . bookings_service_total_sql() . ' AS service_total, ' . bookings_service_total_type_sql() . ' AS service_total_type, b.status, b.created_at
                 FROM bookings b JOIN users cu ON cu.id = b.customer_id WHERE b.provider_id = ? ORDER BY b.created_at DESC LIMIT 200',
                'i', [(int)$user['id']]
            );
        } else {
            $bookings = api_rows(
                'SELECT b.id, b.booking_code, b.provider_id, pu.full_name AS provider_name, pu.phone AS provider_phone, '
                . bookings_service_names_sql() . ' AS service_name, b.problem_description, b.service_address, b.preferred_at, b.agreed_rate, '
                . bookings_service_total_sql() . ' AS service_total, ' . bookings_service_total_type_sql() . ' AS service_total_type, b.status, b.created_at
                 FROM bookings b JOIN users pu ON pu.id = b.provider_id WHERE b.customer_id = ? ORDER BY b.created_at DESC LIMIT 200',
                'i', [(int)$user['id']]
            );
        }
        api_success($bookings);
    }

    if ($bookingId === null) {
        api_error(404, 'That booking could not be found.');
    }
    $booking = api_row('SELECT * FROM bookings WHERE id = ?', 'i', [$bookingId]);
    if (!$booking) {
        api_error(404, 'That booking could not be found.');
    }
    $isCustomer = (int)$booking['customer_id'] === (int)$user['id'];
    $isProvider = (int)$booking['provider_id'] === (int)$user['id'];
    $isAdmin = $user['role'] === 'admin';

    if ($method === 'GET' && $action === null) {
        if (!$isCustomer && !$isProvider && !$isAdmin) {
            api_error(404, 'That booking could not be found.');
        }
        $detail = api_row(
            'SELECT b.id, b.booking_code, b.customer_id, cu.full_name AS customer_name, cu.phone AS customer_phone, '
            . 'b.provider_id, pu.full_name AS provider_name, ' . bookings_service_names_sql() . ' AS service_name, '
            . bookings_service_total_sql() . ' AS service_total, ' . bookings_service_total_type_sql() . ' AS service_total_type, '
            . 'b.problem_description, b.service_address, b.preferred_at, b.agreed_rate, b.customer_photo_path, b.status, b.provider_note, b.created_at
             FROM bookings b JOIN users cu ON cu.id = b.customer_id JOIN users pu ON pu.id = b.provider_id
             WHERE b.id = ?', 'i', [$bookingId]
        );
        $detail['services'] = api_rows(
            'SELECT provider_service_id, service_name, rate, rate_type FROM booking_services WHERE booking_id = ? ORDER BY id',
            'i', [$bookingId]
        );
        api_success($detail);
    }

    if ($method === 'PATCH' && $action === null) {
        $input = api_json_input();
        $newStatus = (string)($input['status'] ?? '');
        $allowed = false;
        if ($isProvider) {
            $allowed = match ($booking['status']) {
                'requested' => in_array($newStatus, ['accepted', 'declined'], true),
                'accepted' => in_array($newStatus, ['on_the_way', 'in_progress', 'cancelled'], true),
                'on_the_way' => in_array($newStatus, ['in_progress', 'cancelled'], true),
                'in_progress' => $newStatus === 'completed',
                default => false,
            };
        } elseif ($isCustomer) {
            $allowed = in_array($booking['status'], ['requested', 'accepted'], true) && $newStatus === 'cancelled';
        } elseif ($isAdmin) {
            $allowed = in_array($newStatus, ['accepted', 'declined', 'on_the_way', 'in_progress', 'completed', 'cancelled'], true);
        }
        if (!$allowed) {
            api_error(409, 'This booking cannot be moved to that status from its current status.', 'invalid_booking_transition');
        }
        $note = $isProvider || $isAdmin ? api_text($input, 'provider_note', 500) : null;
        api_db()->begin_transaction();
        try {
            api_execute('UPDATE bookings SET status = ?, provider_note = COALESCE(?, provider_note) WHERE id = ?', 'ssi', [$newStatus, $note, $bookingId]);
            if ($newStatus !== 'cancelled') {
                $recipientId = $isProvider ? (int)$booking['customer_id'] : (int)$booking['provider_id'];
                $readableStatus = str_replace('_', ' ', $newStatus);
                api_create_notification($recipientId, 'Booking update', 'Your booking ' . $booking['booking_code'] . ' is now ' . $readableStatus . '.', 'booking_' . $newStatus, $bookingId);
            } else {
                $recipientId = $isProvider || $isAdmin ? (int)$booking['customer_id'] : (int)$booking['provider_id'];
                api_create_notification($recipientId, 'Booking cancelled', 'Booking ' . $booking['booking_code'] . ' has been cancelled.', 'booking_cancelled', $bookingId);
            }
            api_db()->commit();
        } catch (Throwable $exception) {
            api_db()->rollback();
            throw $exception;
        }
        api_success(['id' => $bookingId, 'status' => $newStatus]);
    }
    api_error(405, 'This booking action is not available.');
}

function bookings_service_names_sql(): string
{
    return "(SELECT GROUP_CONCAT(bs.service_name ORDER BY bs.id SEPARATOR ', ') FROM booking_services bs WHERE bs.booking_id = b.id)";
}

function bookings_service_total_sql(): string
{
    return "(SELECT CASE WHEN SUM(bs.rate_type = 'inspection_required') > 0 THEN NULL ELSE SUM(bs.rate) END FROM booking_services bs WHERE bs.booking_id = b.id)";
}

function bookings_service_total_type_sql(): string
{
    return "(SELECT CASE WHEN SUM(bs.rate_type = 'inspection_required') > 0 THEN 'to_be_confirmed' WHEN SUM(bs.rate_type = 'starting_from') > 0 THEN 'starting_from' ELSE 'fixed' END FROM booking_services bs WHERE bs.booking_id = b.id)";
}
