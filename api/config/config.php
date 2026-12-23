<?php
declare(strict_types=1);

/** Assonora API settings. Override these constants before deploying. */
define('API_DB_HOST', getenv('ASSONORA_DB_HOST') ?: 'localhost');
define('API_DB_NAME', getenv('ASSONORA_DB_NAME') ?: 'assonora');
define('API_DB_USER', getenv('ASSONORA_DB_USER') ?: 'root');
define('API_DB_PASSWORD', getenv('ASSONORA_DB_PASSWORD') ?: '');
$allowedOrigins = getenv('ASSONORA_ALLOWED_ORIGINS') ?: 'http://localhost,http://127.0.0.1';
define('API_ALLOWED_ORIGINS', array_values(array_filter(array_map('trim', explode(',', $allowedOrigins)))));
define('API_TOKEN_TTL_SECONDS', max(600, (int)(getenv('ASSONORA_TOKEN_TTL_SECONDS') ?: 28800)));
define('API_MAX_JSON_BYTES', 1048576);
define('API_UPLOAD_MAX_BYTES', 5242880);
define('API_UPLOAD_DIRECTORY', __DIR__ . '/../storage/uploads');
