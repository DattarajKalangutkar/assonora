<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $connection = new mysqli(API_DB_HOST, API_DB_USER, API_DB_PASSWORD, '', API_DB_PORT);
    $connection->set_charset('utf8mb4');
    $schema = file_get_contents(__DIR__ . '/../database/schema.sql');
    if ($schema === false || !$connection->multi_query($schema)) {
        throw new RuntimeException('The database schema could not be applied.');
    }
    do {
        if ($result = $connection->store_result()) {
            $result->free();
        }
    } while ($connection->more_results() && $connection->next_result());
    $connection->select_db(API_DB_NAME);
    $userColumns = $connection->query("SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.columns WHERE table_schema = '" . $connection->real_escape_string(API_DB_NAME) . "' AND table_name = 'users'")->fetch_all(MYSQLI_ASSOC);
    $userColumnMap = [];
    foreach ($userColumns as $column) {
        $userColumnMap[$column['COLUMN_NAME']] = $column;
    }
    if (!isset($userColumnMap['google_subject'])) {
        $connection->query('ALTER TABLE users ADD COLUMN google_subject VARCHAR(255) NULL AFTER phone');
    }
    if (($userColumnMap['phone']['IS_NULLABLE'] ?? 'YES') !== 'YES') {
        $connection->query('ALTER TABLE users MODIFY COLUMN phone VARCHAR(30) NULL');
    }
    $googleSubjectIndex = $connection->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = '" . $connection->real_escape_string(API_DB_NAME) . "' AND table_name = 'users' AND index_name = 'uq_users_google_subject'")->fetch_row()[0];
    if ((int)$googleSubjectIndex === 0) {
        $connection->query('ALTER TABLE users ADD UNIQUE KEY uq_users_google_subject (google_subject)');
    }
    $tableCount = (int)$connection->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . $connection->real_escape_string(API_DB_NAME) . "'")->fetch_row()[0];
    $categoryCount = (int)$connection->query('SELECT COUNT(*) FROM service_categories')->fetch_row()[0];
    fwrite(STDOUT, 'Assonora database schema is ready: ' . $tableCount . ' tables and ' . $categoryCount . ' service categories.' . PHP_EOL);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Database setup failed. Check MySQL is running and the configured account can create databases.' . PHP_EOL);
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
