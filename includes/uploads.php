<?php
declare(strict_types=1);

const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_SUBDIRS = ['units', 'gallery'];

/** Returns jpg, png or webp when both the file signature and the image header agree, otherwise null. */
function detect_image_ext(string $path): ?string
{
    if (!is_file($path)) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $info = @getimagesize($path);
    $byMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $byType = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext = $byMime[$mime] ?? null;
    if ($ext === null || $info === false || ($byType[$info[2]] ?? null) !== $ext) {
        return null;
    }
    return $ext;
}

/**
 * Validates one $_FILES entry and moves it to uploads/<subdir>/ under a random name.
 * @return array{path?: string, error?: string}
 */
function store_image(array $file, string $subdir): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['error' => 'Choose an image up to 5 MB.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > UPLOAD_MAX_BYTES) {
        return ['error' => 'Image is larger than 5 MB.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload failed. Try again.'];
    }
    $ext = detect_image_ext((string) $file['tmp_name']);
    if ($ext === null) {
        return ['error' => 'Only JPG, PNG or WEBP images are allowed.'];
    }
    if (!in_array($subdir, UPLOAD_SUBDIRS, true)) {
        return ['error' => 'Upload failed. Try again.'];
    }
    $relative = 'uploads/' . $subdir . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    $stored = getenv('SUPABASE_URL')
        ? supabase_storage('POST', $relative, (string) file_get_contents((string) $file['tmp_name']), $ext === 'jpg' ? 'image/jpeg' : 'image/' . $ext)
        : @move_uploaded_file((string) $file['tmp_name'], __DIR__ . '/../' . $relative);
    if (!$stored) {
        return ['error' => 'Upload failed. Try again.'];
    }
    return ['path' => $relative];
}

/**
 * Vercel has no lasting disk, so there uploads go to the public Supabase Storage bucket "uploads"
 * (SUPABASE_URL and SUPABASE_SECRET_KEY). The object keeps the same uploads/... path, and vercel.json
 * serves /uploads/* from the bucket, so pages show photos the same way as on XAMPP.
 */
function supabase_storage(string $method, string $relative, string $body = '', string $type = 'application/octet-stream'): bool
{
    $key = (string) getenv('SUPABASE_SECRET_KEY');
    $curl = curl_init(rtrim((string) getenv('SUPABASE_URL'), '/') . '/storage/v1/object/' . $relative);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['apikey: ' . $key, 'Authorization: Bearer ' . $key, 'Content-Type: ' . $type],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($status < 200 || $status >= 300) {
        error_log("Lagalag storage {$method} {$relative} failed: HTTP {$status} " . substr((string) $response, 0, 200));
        return false;
    }
    return true;
}

/** True when a POST was bigger than post_max_size, so PHP dropped every field. */
function post_too_large(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

/** Removes a file we uploaded earlier. Seeded files under images/ are never touched. */
function delete_uploaded_file(?string $relative): void
{
    if ($relative !== null && preg_match('#^uploads/(units|gallery)/[a-f0-9]{32}\.(jpg|png|webp)$#', $relative)) {
        getenv('SUPABASE_URL') ? supabase_storage('DELETE', $relative) : @unlink(__DIR__ . '/../' . $relative);
    }
}
