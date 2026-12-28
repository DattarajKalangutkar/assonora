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
    $profileCategoryColumn = (int)$connection->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = '" . $connection->real_escape_string(API_DB_NAME) . "' AND table_name = 'provider_profiles' AND column_name = 'provider_category_id'")->fetch_row()[0];
    if ($profileCategoryColumn === 0) {
        $connection->query('ALTER TABLE provider_profiles ADD COLUMN provider_category_id BIGINT UNSIGNED NULL AFTER user_id, ADD KEY idx_provider_category (provider_category_id)');
    }
    $connection->query(
        'UPDATE provider_profiles p
         JOIN (
             SELECT ps.provider_id, MIN(s.category_id) AS category_id
             FROM provider_services ps JOIN services s ON s.id = ps.service_id
             GROUP BY ps.provider_id
         ) existing_provider_categories ON existing_provider_categories.provider_id = p.user_id
         SET p.provider_category_id = existing_provider_categories.category_id
         WHERE p.provider_category_id IS NULL'
    );
    $userColumns = $connection->query("SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.columns WHERE table_schema = '" . $connection->real_escape_string(API_DB_NAME) . "' AND table_name = 'users'")->fetch_all(MYSQLI_ASSOC);
    $userColumnMap = [];
    foreach ($userColumns as $column) {
        $userColumnMap[$column['COLUMN_NAME']] = $column;
    }
    if (($userColumnMap['email']['IS_NULLABLE'] ?? 'NO') !== 'YES') {
        $connection->query('ALTER TABLE users MODIFY COLUMN email VARCHAR(254) NULL');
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
