<?php
declare(strict_types=1);

function auth_handle(string $action, string $method): never
{
    if ($action === 'register' && $method === 'POST') {
        $input = api_json_input();
        $name = api_text($input, 'full_name', 120, true);
        $email = api_email($input);
        $phone = api_text($input, 'phone', 30, true);
        $password = (string)($input['password'] ?? '');
        if (strlen($password) < 12 || strlen($password) > 200) {
            api_error(422, 'Password must be at least 12 characters.');
        }
        try {
            api_query(
                "INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, 'customer', 'active')",
                'ssss', [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]
            );
        } catch (mysqli_sql_exception $exception) {
            if ((int)$exception->getCode() === 1062) {
                api_error(409, 'An account already uses this email address.', 'email_in_use');
            }
            throw $exception;
        }
        api_success(['message' => 'Your account has been created.'], 201);
    }

    if ($action === 'login' && $method === 'POST') {
        $input = api_json_input();
        $email = api_email($input);
        $password = (string)($input['password'] ?? '');
        if ($password === '' || strlen($password) > 200) {
            api_error(422, 'Please enter your password.');
        }
        $ip = api_client_ip();
        $attempts = api_row(
            'SELECT COUNT(*) AS total FROM login_attempts
             WHERE (email = ? OR ip_address = ?) AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE',
            'ss', [$email, $ip]
        );
        if ((int)($attempts['total'] ?? 0) >= 5) {
            header('Retry-After: 900');
            api_error(429, 'Too many sign-in attempts. Please wait 15 minutes and try again.', 'login_rate_limited');
        }
        $user = api_row(
            'SELECT id, full_name, email, phone, password_hash, role, status FROM users WHERE email = ? LIMIT 1',
            's', [$email]
        );
        $passwordMatches = password_verify($password, $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (!$user || !$passwordMatches || $user['status'] !== 'active') {
            api_execute('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)', 'ss', [$email, $ip]);
            api_error(401, 'Email or password is incorrect.', 'invalid_credentials');
        }
        api_execute('DELETE FROM login_attempts WHERE email = ?', 's', [$email]);
        $token = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + API_TOKEN_TTL_SECONDS);
        api_execute(
            'INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            'iss', [(int)$user['id'], hash('sha256', $token), $expiresAt]
        );
        unset($user['password_hash'], $user['status']);
        api_success(['token' => $token, 'token_type' => 'Bearer', 'expires_in' => API_TOKEN_TTL_SECONDS, 'user' => $user]);
    }

    if ($action === 'me' && $method === 'GET') {
        $user = api_authenticate();
        unset($user['token_id']);
        api_success(['user' => $user]);
    }

    if ($action === 'logout' && $method === 'POST') {
        $token = api_bearer_token();
        if ($token !== '') {
            api_execute('UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE token_hash = ? AND revoked_at IS NULL', 's', [hash('sha256', $token)]);
        }
        api_success(['message' => 'You are signed out.']);
    }

    if ($action === 'change-password' && $method === 'POST') {
        $user = api_authenticate();
        $input = api_json_input();
        $currentPassword = (string)($input['current_password'] ?? '');
        $newPassword = (string)($input['new_password'] ?? '');
        $account = api_row('SELECT password_hash FROM users WHERE id = ?', 'i', [(int)$user['id']]);
        if (!$account || !password_verify($currentPassword, $account['password_hash'])) {
            api_error(422, 'Your current password is incorrect.');
        }
        if (strlen($newPassword) < 12 || strlen($newPassword) > 200 || hash_equals($currentPassword, $newPassword)) {
            api_error(422, 'Choose a new password with at least 12 characters.');
        }
        api_execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($newPassword, PASSWORD_DEFAULT), (int)$user['id']]);
        api_execute('UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND id <> ?', 'ii', [(int)$user['id'], (int)$user['token_id']]);
        api_success(['message' => 'Password changed. Other signed-in sessions have been ended.']);
    }

    api_error(404, 'This sign-in action was not found.', 'not_found');
}
