<?php
declare(strict_types=1);

function reports_handle(string $method, ?string $segment, ?string $action): never
{
    $user = api_authenticate();
    $reportId = api_positive_id($segment);
    if ($method === 'POST' && $segment === null) {
        api_require_role($user, ['customer', 'provider']);
        $input = api_json_input();
        $category = (string)($input['category'] ?? '');
        if (!in_array($category, ['streetlight', 'water_supply', 'garbage', 'roads', 'other'], true)) {
            api_error(422, 'Choose a report category.');
        }
        $title = api_text($input, 'title', 140, true);
        $description = api_text($input, 'description', 4000, true);
        $location = api_text($input, 'location', 255, true);
        $photoPath = null;
        if (isset($input['photo_upload_id'])) {
            $uploadId = filter_var($input['photo_upload_id'], FILTER_VALIDATE_INT);
            $upload = $uploadId ? api_row("SELECT id FROM uploads WHERE id = ? AND owner_id = ? AND purpose = 'community_report'", 'ii', [(int)$uploadId, (int)$user['id']]) : null;
            if (!$upload) {
                api_error(422, 'Choose a report photo that you uploaded to this account.');
            }
            $photoPath = api_upload_url((int)$uploadId);
        }
        $code = 'ASR-' . strtoupper(bin2hex(random_bytes(5)));
        api_query(
            'INSERT INTO community_reports (report_code, user_id, category, title, description, location, photo_path) VALUES (?, ?, ?, ?, ?, ?, ?)',
            'sisssss', [$code, (int)$user['id'], $category, $title, $description, $location, $photoPath]
        );
        $id = (int)api_db()->insert_id;
        $admins = api_rows("SELECT id FROM users WHERE role = 'admin' AND status = 'active'");
        foreach ($admins as $admin) {
            api_create_notification((int)$admin['id'], 'New community report', $title . ' was reported in Assonora.', 'community_report_created', $id);
        }
        api_success(['id' => $id, 'report_code' => $code, 'status' => 'submitted'], 201);
    }
    if ($method === 'GET' && $segment === null) {
        if ($user['role'] === 'admin') {
            api_success(api_rows('SELECT r.*, u.full_name AS reporter_name FROM community_reports r JOIN users u ON u.id = r.user_id ORDER BY r.created_at DESC LIMIT 200'));
        }
        api_success(api_rows('SELECT id, report_code, category, title, description, location, status, admin_update, estimated_resolution_at, created_at, updated_at FROM community_reports WHERE user_id = ? ORDER BY created_at DESC', 'i', [(int)$user['id']]));
    }
    if ($reportId === null) {
        api_error(404, 'That community report could not be found.');
    }
    $report = api_row('SELECT * FROM community_reports WHERE id = ?', 'i', [$reportId]);
    if (!$report || ((int)$report['user_id'] !== (int)$user['id'] && $user['role'] !== 'admin')) {
        api_error(404, 'That community report could not be found.');
    }
    if ($method === 'GET' && $action === null) {
        unset($report['user_id']);
        api_success($report);
    }
    if ($method === 'PATCH' && $action === null) {
        api_require_role($user, ['admin']);
        $input = api_json_input();
        $status = (string)($input['status'] ?? '');
        if (!in_array($status, ['submitted', 'in_progress', 'resolved', 'closed'], true)) {
            api_error(422, 'Choose a valid report status.');
        }
        $update = api_text($input, 'admin_update', 500);
        $estimated = api_text($input, 'estimated_resolution_at', 32);
        if ($estimated !== null && date_create($estimated) === false) {
            api_error(422, 'Enter a valid expected completion date.');
        }
        api_execute('UPDATE community_reports SET status = ?, admin_update = ?, estimated_resolution_at = ? WHERE id = ?', 'sssi', [$status, $update, $estimated, $reportId]);
        api_create_notification((int)$report['user_id'], 'Community report update', 'There is an update to report ' . $report['report_code'] . '.', 'community_report_updated', $reportId);
        api_success(['id' => $reportId, 'status' => $status]);
    }
    api_error(405, 'This community report action is not available.');
}
