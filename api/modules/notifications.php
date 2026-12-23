<?php
declare(strict_types=1);

function notifications_handle(string $method, ?string $segment): never
{
    $user = api_authenticate();
    if ($method === 'GET' && $segment === null) {
        api_success(api_rows('SELECT id, title, message, notification_type, reference_id, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', 'i', [(int)$user['id']]));
    }
    if ($method === 'PATCH' && $segment === 'read-all') {
        api_execute('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL', 'i', [(int)$user['id']]);
        api_success(['message' => 'Notifications marked as read.']);
    }
    $notificationId = api_positive_id($segment);
    if ($method === 'PATCH' && $notificationId !== null) {
        api_execute('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ? AND read_at IS NULL', 'ii', [$notificationId, (int)$user['id']]);
        api_success(['message' => 'Notification marked as read.']);
    }
    api_error(405, 'This notification action is not available.');
}
