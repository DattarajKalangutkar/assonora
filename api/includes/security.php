<?php
declare(strict_types=1);

function api_configure_headers(): void
{
    $isLocalHost = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) === 1;
    $forwardedProtocol = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if (!$isLocalHost && empty($_SERVER['HTTPS']) && $forwardedProtocol !== 'https') {
        api_error(400, 'Secure HTTPS access is required.', 'https_required');
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    header('Vary: Origin');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $parsed = parse_url($origin);
        $originHost = strtolower(($parsed['scheme'] ?? '') . '://' . ($parsed['host'] ?? '') . (isset($parsed['port']) ? ':' . $parsed['port'] : ''));
        if (!in_array($originHost, API_ALLOWED_ORIGINS, true)) {
            api_error(403, 'This website is not allowed to use the API.', 'origin_not_allowed');
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
    }
}

function api_client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function api_bearer_token(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $matches)) {
        return '';
    }
    return strtolower($matches[1]);
}

function api_authenticate(): array
{
    $token = api_bearer_token();
    if ($token === '') {
        api_error(401, 'Please sign in to continue.', 'authentication_required');
    }

    $user = api_row(
        'SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status, t.id AS token_id
         FROM api_tokens t JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > UTC_TIMESTAMP()
           AND u.status = \'active\' LIMIT 1',
        's', [hash('sha256', $token)]
    );
    if (!$user) {
        api_error(401, 'Your sign-in has expired. Please sign in again.', 'invalid_session');
    }
    api_execute('UPDATE api_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?', 'i', [(int)$user['token_id']]);
    return $user;
}

function api_require_role(array $user, array $roles): void
{
    if (!in_array($user['role'], $roles, true)) {
        api_error(403, 'You do not have permission to do this.', 'permission_denied');
    }
}

function api_create_notification(int $userId, string $title, string $message, string $type, ?int $referenceId = null): void
{
    api_execute(
        'INSERT INTO notifications (user_id, title, message, notification_type, reference_id, created_at)
         VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
        'isssi', [$userId, $title, $message, $type, $referenceId]
    );
}

function api_upload_url(int $uploadId): string
{
    $apiDirectory = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')), '/');
    return $apiDirectory . '/index.php?route=uploads/' . $uploadId;
}
