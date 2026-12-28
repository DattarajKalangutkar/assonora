<?php
declare(strict_types=1);

/** Assonora API settings. Override these constants before deploying. */
$databaseUrl = getenv('DATABASE_URL');
$databaseParts = is_string($databaseUrl) && $databaseUrl !== '' ? parse_url($databaseUrl) : false;
$databasePath = is_array($databaseParts) ? ltrim((string)($databaseParts['path'] ?? ''), '/') : '';
define('API_DB_HOST', getenv('ASSONORA_DB_HOST') ?: (is_array($databaseParts) ? (string)($databaseParts['host'] ?? 'localhost') : 'localhost'));
define('API_DB_NAME', getenv('ASSONORA_DB_NAME') ?: ($databasePath !== '' ? rawurldecode($databasePath) : 'assonora'));
define('API_DB_USER', getenv('ASSONORA_DB_USER') ?: (is_array($databaseParts) && isset($databaseParts['user']) ? rawurldecode($databaseParts['user']) : 'root'));
define('API_DB_PASSWORD', getenv('ASSONORA_DB_PASSWORD') ?: (is_array($databaseParts) && isset($databaseParts['pass']) ? rawurldecode($databaseParts['pass']) : ''));
define('API_DB_PORT', max(1, min(65535, (int)(getenv('ASSONORA_DB_PORT') ?: (is_array($databaseParts) ? ($databaseParts['port'] ?? 3306) : 3306)))));
$allowedOrigins = getenv('ASSONORA_ALLOWED_ORIGINS') ?: 'http://localhost,http://127.0.0.1,https://assonora.ethiodeploy.app';
define('API_ALLOWED_ORIGINS', array_values(array_filter(array_map('trim', explode(',', $allowedOrigins)))));
define('ASSONORA_GOOGLE_CLIENT_ID', trim((string)(getenv('ASSONORA_GOOGLE_CLIENT_ID') ?: '673536499018-2ba6hr8e5uhv7gbhuarcib7b0ltje4vs.apps.googleusercontent.com')));
define('API_TOKEN_TTL_SECONDS', max(600, (int)(getenv('ASSONORA_TOKEN_TTL_SECONDS') ?: 28800)));
define('API_MAX_JSON_BYTES', 1048576);
define('API_UPLOAD_MAX_BYTES', 5242880);
define('API_UPLOAD_DIRECTORY', __DIR__ . '/../storage/uploads');

