<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/config.php';

$name = trim((string)($argv[1] ?? ''));
$email = strtolower(trim((string)($argv[2] ?? '')));
$password = getenv('ASSONORA_ADMIN_PASSWORD') ?: '';
if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Usage: set ASSONORA_ADMIN_PASSWORD to a unique password of at least 12 characters, then run: php api/setup/create_admin.php \"Admin Name\" admin@example.com\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $connection = new mysqli(API_DB_HOST, API_DB_USER, API_DB_PASSWORD, API_DB_NAME, API_DB_PORT);
    $connection->set_charset('utf8mb4');
    $statement = $connection->prepare('INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, \'admin\', \'active\')');
    $phone = '';
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $statement->bind_param('ssss', $name, $email, $phone, $passwordHash);
    $statement->execute();
    fwrite(STDOUT, "Admin account created. Sign in with the email address and the password from ASSONORA_ADMIN_PASSWORD.\n");
} catch (mysqli_sql_exception $exception) {
    fwrite(STDERR, ((int)$exception->getCode() === 1062) ? "That email address already has an account.\n" : "Admin could not be created. Check the database configuration.\n");
    exit(1);
}
