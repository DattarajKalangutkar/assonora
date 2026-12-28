<?php
declare(strict_types=1);

function uploads_handle(string $method, ?string $segment): never
{
    $uploadId = api_positive_id($segment);
    if ($method === 'POST' && $segment === null) {
        $user = api_authenticate();
        if (!in_array($user['role'], ['admin', 'provider', 'customer'], true)) {
            api_error(403, 'You do not have permission to upload files.');
        }
        $purpose = (string)($_POST['purpose'] ?? '');
        $allowedPurposes = $user['role'] === 'admin'
            ? ['provider_profile', 'service_request', 'community_report', 'business_document']
            : ($user['role'] === 'provider' ? ['provider_profile', 'business_document'] : ['service_request', 'community_report']);
        if (!in_array($purpose, $allowedPurposes, true)) {
            api_error(422, 'Choose a valid purpose for this upload.');
        }
        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            api_error(422, 'Choose a file to upload.');
        }
        if (!is_uploaded_file((string)$file['tmp_name']) || (int)$file['size'] < 1 || (int)$file['size'] > API_UPLOAD_MAX_BYTES) {
            api_error(413, 'The file is empty or larger than 5 MB.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string)$file['tmp_name']);
        $mimeTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($purpose === 'business_document') {
            $mimeTypes['application/pdf'] = 'pdf';
        }
        if (!isset($mimeTypes[$mime])) {
            api_error(415, 'Upload a JPG, PNG or WebP image. Business documents may also be PDF.');
        }
        if ($mime !== 'application/pdf' && @getimagesize((string)$file['tmp_name']) === false) {
            api_error(415, 'The uploaded image could not be read.');
        }
        if (!is_dir(API_UPLOAD_DIRECTORY) && !mkdir(API_UPLOAD_DIRECTORY, 0750, true) && !is_dir(API_UPLOAD_DIRECTORY)) {
            api_error(500, 'File storage is unavailable.');
        }
        $storedName = bin2hex(random_bytes(32));
        $destination = API_UPLOAD_DIRECTORY . DIRECTORY_SEPARATOR . $storedName . '.' . $mimeTypes[$mime];
        if (!move_uploaded_file((string)$file['tmp_name'], $destination)) {
            api_error(500, 'The file could not be saved.');
        }
        try {
            api_query('INSERT INTO uploads (owner_id, purpose, stored_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?)', 'isssi', [(int)$user['id'], $purpose, basename($destination), $mime, (int)$file['size']]);
        } catch (Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
        $newUploadId = (int)api_db()->insert_id;
        api_success(['id' => $newUploadId, 'url' => api_upload_url($newUploadId), 'purpose' => $purpose], 201);
    }

    if ($method === 'GET' && $uploadId !== null) {
        $upload = api_row('SELECT id, owner_id, purpose, stored_name, mime_type FROM uploads WHERE id = ?', 'i', [$uploadId]);
        if (!$upload) {
            api_error(404, 'That file could not be found.');
        }
        $isPublicProviderPhoto = $upload['purpose'] === 'provider_profile' && api_row("SELECT user_id FROM provider_profiles WHERE user_id = ? AND verification_status = 'verified'", 'i', [(int)$upload['owner_id']]) !== null;
        if (!$isPublicProviderPhoto) {
            $user = api_authenticate();
            $isBookingProvider = $upload['purpose'] === 'service_request'
                && $user['role'] === 'provider'
                && api_row(
                    'SELECT id FROM bookings WHERE provider_id = ? AND customer_photo_path = ?',
                    'is', [(int)$user['id'], api_upload_url($uploadId)]
                ) !== null;
            if ((int)$upload['owner_id'] !== (int)$user['id'] && $user['role'] !== 'admin' && !$isBookingProvider) {
                api_error(404, 'That file could not be found.');
            }
        }
        $filePath = API_UPLOAD_DIRECTORY . DIRECTORY_SEPARATOR . basename((string)$upload['stored_name']);
        if (!is_file($filePath)) {
            api_error(404, 'That file could not be found.');
        }
        header('Content-Type: ' . $upload['mime_type']);
        header('Content-Length: ' . filesize($filePath));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($upload['mime_type'] === 'application/pdf' ? 'attachment' : 'inline'));
        readfile($filePath);
        exit;
    }
    api_error(405, 'This file action is not available.');
}
