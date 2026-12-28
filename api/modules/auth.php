<?php
declare(strict_types=1);

function auth_handle(string $action, string $method): never
{
    if ($action === 'google-config' && $method === 'GET') {
        api_success(['enabled' => ASSONORA_GOOGLE_CLIENT_ID !== '', 'client_id' => ASSONORA_GOOGLE_CLIENT_ID]);
    }

    if ($action === 'google' && $method === 'POST') {
        if (ASSONORA_GOOGLE_CLIENT_ID === '') {
            api_error(503, 'Google sign-in is not configured yet.', 'google_sign_in_unavailable');
        }
        $input = api_json_input();
        $credential = api_text($input, 'credential', 10000, true);
        $nonce = api_text($input, 'nonce', 128, true);
        $claims = auth_verify_google_credential((string)$credential, (string)$nonce);
        $email = strtolower((string)$claims['email']);
        $subject = (string)$claims['sub'];
        $ip = api_client_ip();
        $attempts = api_row(
            'SELECT COUNT(*) AS total FROM login_attempts WHERE (email = ? OR ip_address = ?) AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE',
            'ss', [$email, $ip]
        );
        if ((int)($attempts['total'] ?? 0) >= 20) {
            header('Retry-After: 900');
            api_error(429, 'Too many sign-in attempts. Please wait and try again.', 'login_rate_limited');
        }

        $user = api_row('SELECT id, full_name, email, phone, role, status, google_subject FROM users WHERE google_subject = ? LIMIT 1', 's', [$subject]);
        if (!$user) {
            $user = api_row('SELECT id, full_name, email, phone, role, status, google_subject FROM users WHERE email = ? LIMIT 1', 's', [$email]);
            if ($user) {
                $emailDomain = substr(strrchr($email, '@') ?: '', 1);
                $googleHostedDomain = strtolower((string)($claims['hd'] ?? ''));
                $googleOwnsEmail = str_ends_with($email, '@gmail.com') || ($googleHostedDomain !== '' && hash_equals($emailDomain, $googleHostedDomain));
                if ($user['role'] !== 'customer' || !$googleOwnsEmail) {
                    api_error(409, 'This email already has an account. Sign in with that account first.', 'email_in_use');
                }
                if ($user['google_subject'] !== null && !hash_equals((string)$user['google_subject'], $subject)) {
                    api_error(409, 'This account is connected to a different Google account.', 'google_account_mismatch');
                }
                api_execute('UPDATE users SET google_subject = ? WHERE id = ?', 'si', [$subject, (int)$user['id']]);
                $user['google_subject'] = $subject;
            } else {
                $name = trim((string)($claims['name'] ?? ''));
                if ($name === '') {
                    $name = strstr($email, '@', true) ?: 'Customer';
                }
                $name = mb_substr($name, 0, 120);
                $randomPasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
                try {
                    api_query(
                        "INSERT INTO users (full_name, email, phone, google_subject, password_hash, role, status) VALUES (?, ?, NULL, ?, ?, 'customer', 'active')",
                        'ssss', [$name, $email, $subject, $randomPasswordHash]
                    );
                } catch (mysqli_sql_exception $exception) {
                    if ((int)$exception->getCode() !== 1062) {
                        throw $exception;
                    }
                    $user = api_row('SELECT id, full_name, email, phone, role, status, google_subject FROM users WHERE google_subject = ? OR email = ? LIMIT 1', 'ss', [$subject, $email]);
                    if (!$user || $user['role'] !== 'customer' || !hash_equals((string)($user['google_subject'] ?? ''), $subject)) {
                        api_error(409, 'An account already uses this email address.', 'email_in_use');
                    }
                }
                if (!$user) {
                    $user = api_row('SELECT id, full_name, email, phone, role, status, google_subject FROM users WHERE google_subject = ? LIMIT 1', 's', [$subject]);
                }
            }
        }
        if (!$user || $user['role'] !== 'customer') {
            api_error(403, 'Google sign-in is available for customer accounts.', 'customer_account_required');
        }
        if ($user['status'] !== 'active') {
            api_error(403, 'This account is not active. Please contact Assonora support.', 'account_unavailable');
        }
        api_execute('DELETE FROM login_attempts WHERE email = ?', 's', [$email]);
        $auth = auth_create_session($user);
        api_success($auth + ['needs_phone' => trim((string)($user['phone'] ?? '')) === '']);
    }

    if ($action === 'complete-profile' && $method === 'POST') {
        $user = api_authenticate();
        api_require_role($user, ['customer']);
        $input = api_json_input();
        $phone = auth_normalize_phone((string)(api_text($input, 'phone', 30, true) ?? ''));
        if (preg_match('/^\+?[0-9]{7,15}$/', $phone) !== 1) {
            api_error(422, 'Enter a valid phone number, including country code.', 'invalid_phone');
        }
        api_execute('UPDATE users SET phone = ? WHERE id = ?', 'si', [$phone, (int)$user['id']]);
        api_success(['message' => 'Your phone number has been saved.', 'user' => ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'email' => $user['email'], 'phone' => $phone, 'role' => 'customer']]);
    }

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
        $identifier = api_text($input, 'identifier', 254);
        if ($identifier === null || $identifier === '') {
            $identifier = api_text($input, 'email', 254, true);
        }
        $identifier = trim((string)$identifier);
        $isAdminEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
        if ($isAdminEmail) {
            $identifier = strtolower($identifier);
            $userRole = 'admin';
        } else {
            $identifier = auth_normalize_phone($identifier);
            if (preg_match('/^\+?[0-9]{7,15}$/', $identifier) !== 1) {
                api_error(422, 'Enter a valid provider phone number or admin email address.');
            }
            $userRole = 'provider';
        }
        $password = (string)($input['password'] ?? '');
        if ($password === '' || strlen($password) > 200) {
            api_error(422, 'Please enter your password.');
        }
        $ip = api_client_ip();
        $attempts = api_row(
            'SELECT COUNT(*) AS total FROM login_attempts
             WHERE (email = ? OR ip_address = ?) AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE',
            'ss', [$identifier, $ip]
        );
        if ((int)($attempts['total'] ?? 0) >= 5) {
            header('Retry-After: 900');
            api_error(429, 'Too many sign-in attempts. Please wait 15 minutes and try again.', 'login_rate_limited');
        }
        $user = api_row(
            "SELECT id, full_name, email, phone, password_hash, role, status FROM users WHERE role = ? AND " . ($isAdminEmail ? 'email = ?' : "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '.', ''), '(', ''), ')', '') = ?") . ' LIMIT 1',
            'ss', [$userRole, $identifier]
        );
        $passwordMatches = password_verify($password, $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (!$user || !$passwordMatches || $user['status'] !== 'active') {
            api_execute('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)', 'ss', [$email, $ip]);
            api_error(401, 'Phone number or admin email and password are incorrect.', 'invalid_credentials');
        }
        api_execute('DELETE FROM login_attempts WHERE email = ?', 's', [$identifier]);
        unset($user['password_hash'], $user['status']);
        api_success(auth_create_session($user));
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

function auth_create_session(array $user): array
{
    $token = bin2hex(random_bytes(32));
    $expiresAt = gmdate('Y-m-d H:i:s', time() + API_TOKEN_TTL_SECONDS);
    api_execute(
        'INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
        'iss', [(int)$user['id'], hash('sha256', $token), $expiresAt]
    );
    unset($user['password_hash'], $user['status'], $user['google_subject']);
    return ['token' => $token, 'token_type' => 'Bearer', 'expires_in' => API_TOKEN_TTL_SECONDS, 'user' => $user];
}

function auth_normalize_phone(string $phone): string
{
    return preg_replace('/[\s().-]/', '', trim($phone)) ?? '';
}

function auth_verify_google_credential(string $credential, string $expectedNonce): array
{
    $parts = explode('.', $credential);
    if (count($parts) !== 3) {
        api_error(401, 'Google could not verify this sign-in. Please try again.', 'invalid_google_credential');
    }
    $header = json_decode(auth_base64url_decode($parts[0]), true);
    $claims = json_decode(auth_base64url_decode($parts[1]), true);
    $signature = auth_base64url_decode($parts[2]);
    if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null) || $signature === '') {
        api_error(401, 'Google could not verify this sign-in. Please try again.', 'invalid_google_credential');
    }
    $certificates = auth_google_certificates();
    $certificate = $certificates[$header['kid']] ?? null;
    if (!is_string($certificate) || openssl_verify($parts[0] . '.' . $parts[1], $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
        api_error(401, 'Google could not verify this sign-in. Please try again.', 'invalid_google_credential');
    }
    $issuer = $claims['iss'] ?? '';
    $audience = $claims['aud'] ?? '';
    $expiresAt = (int)($claims['exp'] ?? 0);
    $issuedAt = (int)($claims['iat'] ?? 0);
    $email = strtolower((string)($claims['email'] ?? ''));
    $verifiedEmail = ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true';
    if (!in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)
        || !is_string($audience) || !hash_equals(ASSONORA_GOOGLE_CLIENT_ID, $audience)
        || $expiresAt <= time() || $issuedAt > time() + 60 || $issuedAt < time() - 86400
        || !hash_equals($expectedNonce, (string)($claims['nonce'] ?? ''))
        || !$verifiedEmail || !filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($claims['sub'] ?? null) || $claims['sub'] === '') {
        api_error(401, 'Google could not verify this sign-in. Please try again.', 'invalid_google_credential');
    }
    return $claims;
}

function auth_google_certificates(): array
{
    $context = stream_context_create([
        'http' => ['timeout' => 5, 'header' => "Accept: application/json\r\n"],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $response = @file_get_contents('https://www.googleapis.com/oauth2/v1/certs', false, $context);
    $certificates = is_string($response) ? json_decode($response, true) : null;
    if (!is_array($certificates) || $certificates === []) {
        api_error(503, 'Google sign-in is temporarily unavailable. Please try again.', 'google_verification_unavailable');
    }
    return $certificates;
}

function auth_base64url_decode(string $value): string
{
    $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    return is_string($decoded) ? $decoded : '';
}
