<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notifications.php';

const GALLERY_CATEGORIES = ['nature' => 'Nature', 'activities' => 'Activities', 'accommodations' => 'Stays'];

/** @return array<string,string> */
function message_errors(array $in): array
{
    $errors = [];
    $name = trim((string) ($in['name'] ?? ''));
    $email = trim((string) ($in['email'] ?? ''));
    $phone = trim((string) ($in['phone'] ?? ''));
    $message = trim((string) ($in['message'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Enter your name (2–100 characters).';
    }
    if ($email === '' || mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($phone !== '' && !preg_match('/^[0-9 +\-()]{7,20}$/', $phone)) {
        $errors['phone'] = 'Enter a valid phone number, or leave it empty.';
    }
    if (mb_strlen($message) < 5 || mb_strlen($message) > 2000) {
        $errors['message'] = 'Write a message of 5–2000 characters.';
    }
    return $errors;
}

function save_message(array $in): void
{
    $phone = trim((string) ($in['phone'] ?? ''));
    db_run('INSERT INTO messages (name, email, phone, message) VALUES (?, ?, ?, ?)', 'ssss',
        [trim((string) $in['name']), trim((string) $in['email']), $phone === '' ? null : $phone, trim((string) $in['message'])]);
    notify_contact_event((int) db()->lastInsertId());
}

function list_messages(): array
{
    return db_all('SELECT * FROM messages ORDER BY id DESC');
}

function open_message(int $id): ?array
{
    db_run('UPDATE messages SET is_read = 1 WHERE id = ?', 'i', [$id]);
    return db_one('SELECT * FROM messages WHERE id = ?', 'i', [$id]);
}

function mark_message_unread(int $id): bool
{
    if ($id <= 0 || db_one('SELECT id FROM messages WHERE id = ?', 'i', [$id]) === null) {
        return false;
    }
    db_run('UPDATE messages SET is_read = 0 WHERE id = ?', 'i', [$id]);
    return true;
}

function delete_message(int $id): void
{
    db_run('DELETE FROM messages WHERE id = ?', 'i', [$id]);
}

function unread_count(): int
{
    return (int) db_one('SELECT COUNT(*) AS n FROM messages WHERE is_read = 0')['n'];
}

function gallery_photos(): array
{
    // Older databases were seeded with an "AI illustration · " prefix on six subtitles; hide it on every page.
    return array_map(function (array $p): array {
        if (!empty($p['subtitle'])) {
            $p['subtitle'] = preg_replace('/^AI illustration · /u', '', $p['subtitle']);
            $p['subtitle'] = mb_strtoupper(mb_substr($p['subtitle'], 0, 1)) . mb_substr($p['subtitle'], 1);
        }
        return $p;
    }, db_all('SELECT * FROM gallery_photos ORDER BY sort_order, id'));
}

function add_gallery_photo(string $path, string $caption, string $category, string $subtitle = ''): int
{
    $sort = (int) db_one('SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM gallery_photos')['n'];
    db_run('INSERT INTO gallery_photos (file_path, caption, subtitle, category, sort_order) VALUES (?, ?, ?, ?, ?)', 'ssssi',
        [$path, $caption, $subtitle === '' ? null : $subtitle, $category, $sort]);
    return (int) db()->lastInsertId();
}

/** Deletes the row and returns its file_path so the caller can remove an uploaded file. */
function delete_gallery_photo(int $id): ?string
{
    $row = db_one('SELECT file_path FROM gallery_photos WHERE id = ?', 'i', [$id]);
    if ($row === null) {
        return null;
    }
    db_run('DELETE FROM gallery_photos WHERE id = ?', 'i', [$id]);
    return $row['file_path'];
}
