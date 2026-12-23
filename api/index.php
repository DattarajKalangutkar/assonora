<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/response.php';
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/security.php';

api_configure_headers();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $route = trim((string)($_GET['route'] ?? ''), '/');
    if ($route === '') {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $scriptDirectory = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')), '/');
        if ($scriptDirectory !== '' && str_starts_with($path, $scriptDirectory)) {
            $path = substr($path, strlen($scriptDirectory));
        }
        $route = trim($path, '/');
        if (str_starts_with($route, 'index.php/')) {
            $route = substr($route, strlen('index.php/'));
        } elseif ($route === 'index.php') {
            $route = '';
        }
    }
    $segments = $route === '' ? [] : explode('/', $route);
    $segments = array_map(static fn (string $segment): string => rawurldecode($segment), $segments);
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($segments === ['health'] && $method === 'GET') {
        api_success(['service' => 'Assonora API', 'status' => 'ready']);
    }

    $resource = $segments[0] ?? '';
    if ($resource === 'auth') {
        require_once __DIR__ . '/modules/auth.php';
        auth_handle($segments[1] ?? '', $method);
    }
    if ($resource === 'categories') {
        require_once __DIR__ . '/modules/catalog.php';
        catalog_categories($method, api_positive_id($segments[1] ?? null));
    }
    if ($resource === 'services') {
        require_once __DIR__ . '/modules/catalog.php';
        catalog_services($method, api_positive_id($segments[1] ?? null));
    }
    if ($resource === 'providers') {
        require_once __DIR__ . '/modules/providers.php';
        providers_handle($method, $segments[1] ?? null, $segments[2] ?? null);
    }
    if ($resource === 'bookings') {
        require_once __DIR__ . '/modules/bookings.php';
        bookings_handle($method, $segments[1] ?? null, $segments[2] ?? null);
    }
    if ($resource === 'reviews') {
        require_once __DIR__ . '/modules/reviews.php';
        reviews_handle($method, $segments[1] ?? null);
    }
    if ($resource === 'reports') {
        require_once __DIR__ . '/modules/reports.php';
        reports_handle($method, $segments[1] ?? null, $segments[2] ?? null);
    }
    if ($resource === 'notifications') {
        require_once __DIR__ . '/modules/notifications.php';
        notifications_handle($method, $segments[1] ?? null);
    }
    if ($resource === 'uploads') {
        require_once __DIR__ . '/modules/uploads.php';
        uploads_handle($method, $segments[1] ?? null);
    }
    if ($resource === 'dashboard') {
        require_once __DIR__ . '/modules/dashboard.php';
        dashboard_handle($method, $segments[1] ?? null);
    }
    api_error(404, 'This API address was not found.', 'not_found');
} catch (mysqli_sql_exception $exception) {
    error_log('Assonora API database error: ' . $exception->getMessage());
    api_error(500, 'The request could not be completed.', 'database_error');
} catch (Throwable $exception) {
    error_log('Assonora API error: ' . $exception->getMessage());
    api_error(500, 'Something went wrong. Please try again.', 'server_error');
}
