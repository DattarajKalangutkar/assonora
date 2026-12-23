<?php
declare(strict_types=1);

function catalog_categories(string $method, ?int $id): never
{
    if ($method === 'GET') {
        if ($id === null) {
            $includeInactive = (string)($_GET['include_inactive'] ?? '') === '1';
            if ($includeInactive) {
                $user = api_authenticate();
                api_require_role($user, ['admin']);
            }
            $where = $includeInactive ? '' : ' WHERE is_active = 1';
            api_success(api_rows('SELECT id, name, slug, description, icon FROM service_categories' . $where . ' ORDER BY sort_order, name'));
        }
        $category = api_row('SELECT id, name, slug, description, icon FROM service_categories WHERE id = ? AND is_active = 1', 'i', [$id]);
        if (!$category) {
            api_error(404, 'That service category could not be found.');
        }
        api_success($category);
    }
    $user = api_authenticate();
    api_require_role($user, ['admin']);
    $input = api_json_input();

    if ($method === 'POST' && $id === null) {
        $name = api_text($input, 'name', 100, true);
        $slug = strtolower(trim((string)($input['slug'] ?? preg_replace('/[^a-z0-9]+/i', '-', $name)), '-'));
        if (!preg_match('/^[a-z0-9-]{2,110}$/', $slug)) {
            api_error(422, 'Enter a simple category URL name using letters, numbers and hyphens.');
        }
        $description = api_text($input, 'description', 255);
        $icon = api_text($input, 'icon', 40);
        $sortOrder = max(0, (int)($input['sort_order'] ?? 0));
        try {
            api_query('INSERT INTO service_categories (name, slug, description, icon, sort_order) VALUES (?, ?, ?, ?, ?)', 'ssssi', [$name, $slug, $description, $icon, $sortOrder]);
        } catch (mysqli_sql_exception $exception) {
            if ((int)$exception->getCode() === 1062) {
                api_error(409, 'That category name is already in use.');
            }
            throw $exception;
        }
        api_success(['id' => api_db()->insert_id], 201);
    }
    if ($method === 'PATCH' && $id !== null) {
        $existing = api_row('SELECT id FROM service_categories WHERE id = ?', 'i', [$id]);
        if (!$existing) {
            api_error(404, 'That service category could not be found.');
        }
        $name = api_text($input, 'name', 100, true);
        $description = api_text($input, 'description', 255);
        $icon = api_text($input, 'icon', 40);
        $active = !empty($input['is_active']) ? 1 : 0;
        api_execute('UPDATE service_categories SET name = ?, description = ?, icon = ?, is_active = ? WHERE id = ?', 'sssii', [$name, $description, $icon, $active, $id]);
        api_success(['message' => 'Category updated.']);
    }
    api_error(405, 'This category action is not available.');
}

function catalog_services(string $method, ?int $id): never
{
    if ($method === 'GET') {
        if ($id === null) {
            $includeInactive = (string)($_GET['include_inactive'] ?? '') === '1';
            if ($includeInactive) {
                $user = api_authenticate();
                api_require_role($user, ['admin']);
            }
            $categoryId = api_positive_id(isset($_GET['category_id']) ? (string)$_GET['category_id'] : null);
            $sql = 'SELECT s.id, s.category_id, c.name AS category_name, s.name, s.description
                    FROM services s JOIN service_categories c ON c.id = s.category_id
                    WHERE ' . ($includeInactive ? '1 = 1' : 's.is_active = 1 AND c.is_active = 1');
            $types = '';
            $values = [];
            if ($categoryId !== null) {
                $sql .= ' AND s.category_id = ?';
                $types = 'i';
                $values[] = $categoryId;
            }
            api_success(api_rows($sql . ' ORDER BY c.sort_order, s.name', $types, $values));
        }
        $service = api_row(
            'SELECT s.id, s.category_id, c.name AS category_name, s.name, s.description
             FROM services s JOIN service_categories c ON c.id = s.category_id
             WHERE s.id = ? AND s.is_active = 1 AND c.is_active = 1', 'i', [$id]
        );
        if (!$service) {
            api_error(404, 'That service could not be found.');
        }
        api_success($service);
    }

    $user = api_authenticate();
    api_require_role($user, ['admin']);
    $input = api_json_input();
    if ($method === 'POST' && $id === null) {
        $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT);
        $name = api_text($input, 'name', 120, true);
        $description = api_text($input, 'description', 255);
        if (!$categoryId || !api_row('SELECT id FROM service_categories WHERE id = ? AND is_active = 1', 'i', [(int)$categoryId])) {
            api_error(422, 'Choose an active category for this service.');
        }
        try {
            api_query('INSERT INTO services (category_id, name, description) VALUES (?, ?, ?)', 'iss', [(int)$categoryId, $name, $description]);
        } catch (mysqli_sql_exception $exception) {
            if ((int)$exception->getCode() === 1062) {
                api_error(409, 'That service is already listed in this category.');
            }
            throw $exception;
        }
        api_success(['id' => api_db()->insert_id], 201);
    }
    if ($method === 'PATCH' && $id !== null) {
        if (!api_row('SELECT id FROM services WHERE id = ?', 'i', [$id])) {
            api_error(404, 'That service could not be found.');
        }
        $name = api_text($input, 'name', 120, true);
        $description = api_text($input, 'description', 255);
        $active = !empty($input['is_active']) ? 1 : 0;
        api_execute('UPDATE services SET name = ?, description = ?, is_active = ? WHERE id = ?', 'ssii', [$name, $description, $active, $id]);
        api_success(['message' => 'Service updated.']);
    }
    api_error(405, 'This service action is not available.');
}
