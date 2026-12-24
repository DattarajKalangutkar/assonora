<?php
declare(strict_types=1);

function providers_handle(string $method, ?string $segment, ?string $action): never
{
    $currentUser = null;
    $providerId = api_positive_id($segment);
    if ($segment === 'me') {
        $currentUser = api_authenticate();
        api_require_role($currentUser, ['provider']);
        $providerId = (int)$currentUser['id'];
    }

    if ($method === 'GET' && $segment === null) {
        $requestedStatus = (string)($_GET['status'] ?? 'verified');
        if ($requestedStatus !== 'verified') {
            $currentUser = api_authenticate();
            api_require_role($currentUser, ['admin']);
            if (!in_array($requestedStatus, ['all', 'pending', 'rejected'], true)) {
                api_error(422, 'Choose a valid provider review status.');
            }
        }
        $serviceId = api_positive_id(isset($_GET['service_id']) ? (string)$_GET['service_id'] : null);
        $categoryId = api_positive_id(isset($_GET['category_id']) ? (string)$_GET['category_id'] : null);
        $search = trim((string)($_GET['q'] ?? ''));
        $sort = (string)($_GET['sort'] ?? 'rating');
        if (!in_array($sort, ['rating', 'experience', 'price', 'name'], true)) {
            api_error(422, 'Choose a valid provider sort order.');
        }
        $startingPriceExpression = "MIN(CASE WHEN ps.rate_type <> 'inspection_required' THEN ps.rate ELSE NULL END)";
        $sql = "SELECT u.id, u.full_name, u.phone, p.business_name, p.bio, p.experience_years, p.service_area,
                       p.profile_image_path, p.availability_status, p.verification_status,
                       COALESCE(ROUND(AVG(r.rating), 1), 0) AS rating, COUNT(DISTINCT r.id) AS review_count,
                       {$startingPriceExpression} AS starting_price,
                       GROUP_CONCAT(DISTINCT c.name ORDER BY c.sort_order SEPARATOR ', ') AS categories
                FROM users u JOIN provider_profiles p ON p.user_id = u.id
                LEFT JOIN provider_services ps ON ps.provider_id = u.id AND ps.is_active = 1
                LEFT JOIN services s ON s.id = ps.service_id AND s.is_active = 1
                LEFT JOIN service_categories c ON c.id = s.category_id AND c.is_active = 1
                LEFT JOIN reviews r ON r.provider_id = u.id
                WHERE u.status = 'active'";
        $types = '';
        $values = [];
        if ($requestedStatus !== 'all') {
            $sql .= ' AND p.verification_status = ?';
            $types .= 's';
            $values[] = $requestedStatus;
        }
        if ($serviceId !== null) {
            $sql .= ' AND ps.service_id = ?';
            $types .= 'i';
            $values[] = $serviceId;
        }
        if ($categoryId !== null) {
            $sql .= ' AND s.category_id = ?';
            $types .= 'i';
            $values[] = $categoryId;
        }
        if ($search !== '') {
            $sql .= ' AND (u.full_name LIKE ? OR p.business_name LIKE ? OR p.service_area LIKE ?)';
            $term = '%' . substr($search, 0, 100) . '%';
            $types .= 'sss';
            array_push($values, $term, $term, $term);
        }
        $sql .= ' GROUP BY u.id ORDER BY ' . match ($sort) {
            'experience' => 'p.experience_years DESC, rating DESC, u.full_name',
            'price' => $startingPriceExpression . ' IS NULL, ' . $startingPriceExpression . ' ASC, rating DESC, u.full_name',
            'name' => 'u.full_name ASC',
            default => 'rating DESC, review_count DESC, u.full_name',
        } . ' LIMIT 100';
        api_success(api_rows($sql, $types, $values));
    }

    if ($method === 'POST' && $segment === null) {
        $currentUser = api_authenticate();
        api_require_role($currentUser, ['admin']);
        $input = api_json_input();
        $name = api_text($input, 'full_name', 120, true);
        $email = api_email($input);
        $phone = api_text($input, 'phone', 30, true);
        $password = (string)($input['password'] ?? '');
        $area = api_text($input, 'service_area', 180, true);
        if (strlen($password) < 12 || strlen($password) > 200) {
            api_error(422, 'Set an initial password with at least 12 characters.');
        }
        $business = api_text($input, 'business_name', 160);
        $bio = api_text($input, 'bio', 4000);
        $address = api_text($input, 'address', 255);
        $categoryId = filter_var($input['provider_category_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$categoryId || !api_row('SELECT id FROM service_categories WHERE id = ? AND is_active = 1', 'i', [(int)$categoryId])) {
            api_error(422, 'Choose an active provider service category.');
        }
        $experience = filter_var($input['experience_years'] ?? 0, FILTER_VALIDATE_INT);
        if ($experience === false || $experience < 0 || $experience > 60) {
            api_error(422, 'Enter a valid number of years of experience.');
        }
        $services = $input['services'] ?? [];
        if (!is_array($services) || count($services) < 1 || count($services) > 100) {
            api_error(422, 'Add at least one provider service.');
        }
        $validatedServices = [];
        $selectedServiceIds = [];
        foreach ($services as $service) {
            if (!is_array($service)) {
                api_error(422, 'Each provider service must include a service and rate.');
            }
            $serviceId = filter_var($service['service_id'] ?? null, FILTER_VALIDATE_INT);
            $rateType = (string)($service['rate_type'] ?? 'fixed');
            $rateValue = $service['rate'] ?? ($rateType === 'inspection_required' ? 0 : null);
            $rate = filter_var($rateValue, FILTER_VALIDATE_FLOAT);
            if (!$serviceId || $rate === false || $rate < 0 || $rate > 99999999 || !in_array($rateType, ['fixed', 'starting_from', 'inspection_required'], true)) {
                api_error(422, 'Enter a valid service and rate.');
            }
            if (isset($selectedServiceIds[(int)$serviceId])) {
                api_error(422, 'Choose each service only once.');
            }
            if (!api_row('SELECT id FROM services WHERE id = ? AND category_id = ? AND is_active = 1', 'ii', [(int)$serviceId, (int)$categoryId])) {
                api_error(422, 'Choose services from the selected provider category.');
            }
            $selectedServiceIds[(int)$serviceId] = true;
            $validatedServices[] = [
                'service_id' => (int)$serviceId,
                'rate' => (float)$rate,
                'rate_type' => $rateType,
                'notes' => is_string($service['notes'] ?? null) ? substr(trim($service['notes']), 0, 255) : null,
            ];
        }
        $profileImageUploadId = null;
        if (isset($input['profile_image_upload_id']) && $input['profile_image_upload_id'] !== '') {
            $profileImageUploadId = filter_var($input['profile_image_upload_id'], FILTER_VALIDATE_INT);
            $profileImageUpload = $profileImageUploadId
                ? api_row("SELECT id FROM uploads WHERE id = ? AND owner_id = ? AND purpose = 'provider_profile'", 'ii', [(int)$profileImageUploadId, (int)$currentUser['id']])
                : null;
            if (!$profileImageUpload) {
                api_error(422, 'Choose a provider photo uploaded by this administrator.');
            }
        }
        api_db()->begin_transaction();
        try {
            api_query("INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, 'provider', 'active')", 'ssss', [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            $providerId = (int)api_db()->insert_id;
            $profileImagePath = $profileImageUploadId ? api_upload_url((int)$profileImageUploadId) : null;
            api_query('INSERT INTO provider_profiles (user_id, business_name, bio, experience_years, service_area, address, profile_image_path) VALUES (?, ?, ?, ?, ?, ?, ?)', 'ississs', [$providerId, $business, $bio, $experience, $area, $address, $profileImagePath]);
            if ($profileImageUploadId) {
                api_execute('UPDATE uploads SET owner_id = ? WHERE id = ? AND owner_id = ?', 'iii', [$providerId, (int)$profileImageUploadId, (int)$currentUser['id']]);
            }
            foreach ($validatedServices as $service) {
                api_query(
                    'INSERT INTO provider_services (provider_id, service_id, rate, rate_type, notes, is_active) VALUES (?, ?, ?, ?, ?, 1)',
                    'iidss', [$providerId, $service['service_id'], $service['rate'], $service['rate_type'], $service['notes']]
                );
            }
            api_db()->commit();
        } catch (Throwable $exception) {
            api_db()->rollback();
            if ($exception instanceof mysqli_sql_exception && (int)$exception->getCode() === 1062) {
                api_error(409, 'An account already uses this email address.', 'email_in_use');
            }
            throw $exception;
        }
        api_success(['id' => $providerId, 'verification_status' => 'pending'], 201);
    }

    if ($providerId === null) {
        api_error(404, 'That provider could not be found.');
    }

    if ($action === 'services' && $method === 'GET') {
        $provider = api_row("SELECT user_id FROM provider_profiles WHERE user_id = ? AND verification_status = 'verified'", 'i', [$providerId]);
        if (!$provider) {
            $currentUser = $currentUser ?? api_authenticate();
            if ((int)$currentUser['id'] !== $providerId && $currentUser['role'] !== 'admin') {
                api_error(404, 'That provider could not be found.');
            }
        }
        api_success(api_rows(
            'SELECT ps.id, ps.service_id, s.category_id,
                    (SELECT original_service.category_id
                     FROM provider_services original_provider_service
                     JOIN services original_service ON original_service.id = original_provider_service.service_id
                     WHERE original_provider_service.provider_id = ps.provider_id
                     ORDER BY original_provider_service.id LIMIT 1) AS provider_category_id,
                    s.name AS service_name, c.name AS category_name, ps.rate, ps.rate_type, ps.notes
             FROM provider_services ps JOIN services s ON s.id = ps.service_id JOIN service_categories c ON c.id = s.category_id
             WHERE ps.provider_id = ? AND ps.is_active = 1 AND s.is_active = 1 AND c.is_active = 1 ORDER BY ps.id',
            'i', [$providerId]
        ));
    }

    if ($action === 'services' && $method === 'PUT') {
        $currentUser = $currentUser ?? api_authenticate();
        api_require_role($currentUser, ['admin', 'provider']);
        if ($currentUser['role'] === 'provider' && (int)$currentUser['id'] !== $providerId) {
            api_error(403, 'You can only manage services on your own provider profile.');
        }
        if (!api_row('SELECT user_id FROM provider_profiles WHERE user_id = ?', 'i', [$providerId])) {
            api_error(404, 'That provider could not be found.');
        }
        $input = api_json_input();
        $services = $input['services'] ?? null;
        if (!is_array($services) || count($services) < 1 || count($services) > 100) {
            api_error(422, 'Keep at least one service in your price list.');
        }
        $providerCategory = api_row(
            'SELECT s.category_id
             FROM provider_services ps JOIN services s ON s.id = ps.service_id
             WHERE ps.provider_id = ? ORDER BY ps.id LIMIT 1',
            'i', [$providerId]
        );
        if (!$providerCategory) {
            api_error(409, 'Your service category could not be found. Ask the administrator to set up your services.');
        }
        $providerCategoryId = (int)$providerCategory['category_id'];
        api_db()->begin_transaction();
        try {
            api_execute('UPDATE provider_services SET is_active = 0 WHERE provider_id = ?', 'i', [$providerId]);
            foreach ($services as $service) {
                if (!is_array($service)) {
                    api_error(422, 'Each service entry must include a service and rate.');
                }
                $serviceId = filter_var($service['service_id'] ?? null, FILTER_VALIDATE_INT);
                $rate = filter_var($service['rate'] ?? null, FILTER_VALIDATE_FLOAT);
                $rateType = (string)($service['rate_type'] ?? 'fixed');
                if (!$serviceId || $rate === false || $rate < 0 || $rate > 99999999 || !in_array($rateType, ['fixed', 'starting_from', 'inspection_required'], true)) {
                    api_error(422, 'Enter a valid service and rate.');
                }
                if (!api_row('SELECT id FROM services WHERE id = ? AND category_id = ? AND is_active = 1', 'ii', [(int)$serviceId, $providerCategoryId])) {
                    api_error(422, 'Choose services from your provider category only.');
                }
                $notes = is_string($service['notes'] ?? null) ? substr(trim($service['notes']), 0, 255) : null;
                api_query(
                    'INSERT INTO provider_services (provider_id, service_id, rate, rate_type, notes, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE rate = VALUES(rate), rate_type = VALUES(rate_type), notes = VALUES(notes), is_active = 1',
                    'iidss', [$providerId, (int)$serviceId, (float)$rate, $rateType, $notes]
                );
            }
            api_db()->commit();
        } catch (Throwable $exception) {
            api_db()->rollback();
            throw $exception;
        }
        api_success(['message' => 'Provider services and rates saved.']);
    }

    if ($method === 'GET' && $action === null) {
        $isOwner = false;
        if ($currentUser === null && api_bearer_token() !== '') {
            $currentUser = api_authenticate();
        }
        $isOwner = $currentUser !== null && (int)$currentUser['id'] === $providerId;
        $isAdmin = $currentUser !== null && $currentUser['role'] === 'admin';
        $wherePublic = (!$isOwner && !$isAdmin) ? " AND u.status = 'active' AND p.verification_status = 'verified'" : '';
        $profile = api_row(
            'SELECT u.id, u.full_name, u.phone, p.business_name, p.bio, p.experience_years, p.service_area,
                    p.address, p.profile_image_path, p.verification_status, p.availability_status,
                    COALESCE(ROUND(AVG(r.rating), 1), 0) AS rating, COUNT(DISTINCT r.id) AS review_count
             FROM users u JOIN provider_profiles p ON p.user_id = u.id
             LEFT JOIN reviews r ON r.provider_id = u.id WHERE u.id = ?' . $wherePublic . ' GROUP BY u.id',
            'i', [$providerId]
        );
        if (!$profile) {
            api_error(404, 'That provider could not be found.');
        }
        if (!$isOwner && !$isAdmin) {
            $viewerId = $currentUser === null ? null : (int)$currentUser['id'];
            api_query('INSERT INTO provider_profile_views (provider_id, viewer_user_id) VALUES (?, ?)', 'ii', [$providerId, $viewerId]);
        }
        $profile['services'] = api_rows(
            'SELECT ps.id, ps.service_id, s.name AS service_name, c.name AS category_name, ps.rate, ps.rate_type, ps.notes
             FROM provider_services ps JOIN services s ON s.id = ps.service_id JOIN service_categories c ON c.id = s.category_id
             WHERE ps.provider_id = ? AND ps.is_active = 1 AND s.is_active = 1 AND c.is_active = 1 ORDER BY c.sort_order, s.name',
            'i', [$providerId]
        );
        api_success($profile);
    }

    if ($method === 'PATCH' && $action === null) {
        $currentUser = $currentUser ?? api_authenticate();
        api_require_role($currentUser, ['admin', 'provider']);
        if ($currentUser['role'] === 'provider' && (int)$currentUser['id'] !== $providerId) {
            api_error(403, 'You can only update your own provider profile.');
        }
        $input = api_json_input();
        $existingProfile = api_row('SELECT verification_status, business_name, bio, service_area, address, availability_status FROM provider_profiles WHERE user_id = ?', 'i', [$providerId]);
        if (!$existingProfile) {
            api_error(404, 'That provider could not be found.');
        }
        $name = api_text($input, 'full_name', 120, true);
        $phone = api_text($input, 'phone', 30, true);
        $business = api_text($input, 'business_name', 160) ?? $existingProfile['business_name'];
        $bio = api_text($input, 'bio', 4000) ?? $existingProfile['bio'];
        $area = api_text($input, 'service_area', 180) ?? $existingProfile['service_area'];
        $address = api_text($input, 'address', 255) ?? $existingProfile['address'];
        $availability = (string)($input['availability_status'] ?? $existingProfile['availability_status']);
        if (!in_array($availability, ['available', 'busy', 'unavailable'], true)) {
            api_error(422, 'Choose a valid availability status.');
        }
        $profileImagePath = null;
        if (array_key_exists('profile_image_upload_id', $input) && $input['profile_image_upload_id'] !== null) {
            $uploadId = filter_var($input['profile_image_upload_id'], FILTER_VALIDATE_INT);
            $upload = $uploadId ? api_row("SELECT id FROM uploads WHERE id = ? AND owner_id = ? AND purpose = 'provider_profile'", 'ii', [(int)$uploadId, $providerId]) : null;
            if (!$upload) {
                api_error(422, 'Choose a provider photo that you uploaded to this profile.');
            }
            $profileImagePath = api_upload_url((int)$uploadId);
        }
        api_db()->begin_transaction();
        try {
            api_execute('UPDATE users SET full_name = ?, phone = ? WHERE id = ? AND role = \'provider\'', 'ssi', [$name, $phone, $providerId]);
            if ($currentUser['role'] === 'admin' && isset($input['verification_status'])) {
                $verification = (string)$input['verification_status'];
                if (!in_array($verification, ['pending', 'verified', 'rejected'], true)) {
                    api_error(422, 'Choose a valid verification status.');
                }
                api_execute('UPDATE provider_profiles SET business_name = ?, bio = ?, service_area = ?, address = ?, availability_status = ?, verification_status = ?, profile_image_path = COALESCE(?, profile_image_path) WHERE user_id = ?', 'sssssssi', [$business, $bio, $area, $address, $availability, $verification, $profileImagePath, $providerId]);
                if ($verification !== $existingProfile['verification_status']) {
                    api_create_notification($providerId, 'Provider profile review', 'Your provider profile review status is now ' . $verification . '.', 'provider_verification_updated', $providerId);
                }
            } else {
                api_execute('UPDATE provider_profiles SET business_name = ?, bio = ?, service_area = ?, address = ?, availability_status = ?, profile_image_path = COALESCE(?, profile_image_path) WHERE user_id = ?', 'ssssssi', [$business, $bio, $area, $address, $availability, $profileImagePath, $providerId]);
            }
            api_db()->commit();
        } catch (Throwable $exception) {
            api_db()->rollback();
            throw $exception;
        }
        api_success(['message' => 'Provider profile updated.']);
    }

    api_error(405, 'This provider action is not available.');
}
