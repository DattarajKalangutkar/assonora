<?php
declare(strict_types=1);

function api_db(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) {
        return $connection;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $connection = new mysqli(API_DB_HOST, API_DB_USER, API_DB_PASSWORD, API_DB_NAME, API_DB_PORT);
        $connection->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $exception) {
        error_log('Assonora API database connection failed: ' . $exception->getMessage());
        api_error(500, 'The service is temporarily unavailable.', 'database_unavailable');
    }
    return $connection;
}

function api_query(string $sql, string $types = '', array $values = []): mysqli_stmt
{
    $statement = api_db()->prepare($sql);
    if ($types !== '') {
        $parameters = [];
        foreach ($values as $index => &$value) {
            $parameters[$index] = &$value;
        }
        unset($value);
        $statement->bind_param($types, ...$parameters);
    }
    $statement->execute();
    return $statement;
}

function api_rows(string $sql, string $types = '', array $values = []): array
{
    return api_query($sql, $types, $values)->get_result()->fetch_all(MYSQLI_ASSOC);
}

function api_row(string $sql, string $types = '', array $values = []): ?array
{
    $row = api_query($sql, $types, $values)->get_result()->fetch_assoc();
    return $row ?: null;
}

function api_execute(string $sql, string $types = '', array $values = []): int
{
    $statement = api_query($sql, $types, $values);
    return $statement->affected_rows;
}
