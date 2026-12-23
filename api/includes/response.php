<?php
declare(strict_types=1);

function api_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function api_success(array $data = [], int $status = 200): never
{
    api_response($status, ['success' => true, 'data' => $data]);
}

function api_error(int $status, string $message, string $code = 'request_failed'): never
{
    api_response($status, ['success' => false, 'code' => $code, 'message' => $message]);
}

function api_json_input(): array
{
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > API_MAX_JSON_BYTES) {
        api_error(413, 'The request is too large.');
    }

    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        api_error(400, 'Please send a valid JSON request.');
    }

    return $data;
}

function api_require_method(string $expected): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($expected)) {
        header('Allow: ' . strtoupper($expected));
        api_error(405, 'This action is not available for this request method.');
    }
}

function api_positive_id(?string $value): ?int
{
    if ($value === null || !ctype_digit($value) || (int)$value < 1) {
        return null;
    }

    return (int)$value;
}

function api_text(array $input, string $key, int $maxLength = 255, bool $required = false): ?string
{
    $value = $input[$key] ?? null;
    if ($value === null && !$required) {
        return null;
    }
    if (!is_string($value)) {
        api_error(422, "The {$key} field must be text.");
    }
    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maxLength) {
        api_error(422, "Please enter a valid {$key}.");
    }
    return $value;
}

function api_email(array $input, string $key = 'email'): string
{
    $email = strtolower(trim((string)($input[$key] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        api_error(422, 'Please enter a valid email address.');
    }
    return $email;
}
