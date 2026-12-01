<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/booking.php';

/** Clamps a single-line notification title safely to 160 UTF-8 characters. */
function notification_clamp_title(string $title): string
{
    $singleLine = trim((string) preg_replace('/[\x00-\x1F\x7F\p{Cc}]+/u', ' ', $title));
    if (mb_strlen($singleLine, 'UTF-8') <= 160) {
        return $singleLine;
    }
    return rtrim(mb_substr($singleLine, 0, 159, 'UTF-8')) . '…';
}

/** Validates a role string against the two supported recipient types. */
function normalize_notification_role(string $role): ?string
{
    return ($role === 'admin' || $role === 'guest') ? $role : null;
}

/**
 * Validates that a notification target_path is a known, safe relative internal route for the role.
 * Rejects URLs, protocol-relative paths, script schemes, traversal, encoded characters, and unknown queries.
 */
function normalize_notification_target(string $role, string $targetPath): ?string
{
    $role = normalize_notification_role($role);
    if ($role === null) {
        return null;
    }
    if (
        $targetPath === ''
        || strlen($targetPath) > 255
        || !mb_check_encoding($targetPath, 'UTF-8')
        || preg_match('/[\x00-\x20\x7F\/\\\\%:]/', $targetPath) === 1
        || strpos($targetPath, '..') !== false
    ) {
        return null;
    }

    if ($role === 'admin') {
        if ($targetPath === 'notifications.php') {
            return $targetPath;
        }
        if (preg_match('/^(reservation|messages)\.php\?id=([1-9]\d{0,9})$/', $targetPath, $matches) === 1) {
            $id = (int) $matches[2];
            if ($id > 0 && $id <= 4294967295) {
                return $targetPath;
            }
        }
        return null;
    }

    if ($targetPath === 'my-bookings.php' || $targetPath === 'notifications.php') {
        return $targetPath;
    }

    return null;
}

/** Checks whether the recipient exists in the role-specific account table. */
function notification_recipient_exists(string $role, int $recipientId): bool
{
    if ($recipientId <= 0) {
        return false;
    }
    if ($role === 'admin') {
        return db_one('SELECT id FROM admins WHERE id = ?', 'i', [$recipientId]) !== null;
    }
    if ($role === 'guest') {
        return db_one('SELECT id FROM guests WHERE id = ?', 'i', [$recipientId]) !== null;
    }
    return false;
}

/** Returns the unread notification count for an owned admin or guest account. */
function notification_count(string $role, int $recipientId): int
{
    if ($recipientId <= 0) {
        return 0;
    }
    if ($role === 'admin') {
        $row = db_one('SELECT COUNT(*) AS n FROM notifications WHERE admin_id = ? AND read_at IS NULL', 'i', [$recipientId]);
        return (int) ($row['n'] ?? 0);
    }
    if ($role === 'guest') {
        $row = db_one('SELECT COUNT(*) AS n FROM notifications WHERE guest_id = ? AND read_at IS NULL', 'i', [$recipientId]);
        return (int) ($row['n'] ?? 0);
    }
    return 0;
}

/**
 * Lists owned notifications ordered newest first by id.
 *
 * @return array<int,array<string,mixed>>
 */
function list_notifications(string $role, int $recipientId, int $limit = 50, bool $unreadOnly = false): array
{
    if ($recipientId <= 0 || $limit <= 0) {
        return [];
    }
    $limit = min(200, $limit);

    if ($role === 'admin') {
        $sql = 'SELECT id, admin_id, guest_id, event_key, kind, title, body, target_path, created_at, read_at
                FROM notifications WHERE admin_id = ?'
            . ($unreadOnly ? ' AND read_at IS NULL' : '')
            . ' ORDER BY id DESC LIMIT ?';
        return db_all($sql, 'ii', [$recipientId, $limit]);
    }
    if ($role === 'guest') {
        $sql = 'SELECT id, admin_id, guest_id, event_key, kind, title, body, target_path, created_at, read_at
                FROM notifications WHERE guest_id = ?'
            . ($unreadOnly ? ' AND read_at IS NULL' : '')
            . ' ORDER BY id DESC LIMIT ?';
        return db_all($sql, 'ii', [$recipientId, $limit]);
    }

    return [];
}

/** Fetches a single notification only when owned by the given role and recipient ID. */
function find_owned_notification(string $role, int $recipientId, int $notificationId): ?array
{
    if ($recipientId <= 0 || $notificationId <= 0) {
        return null;
    }
    if ($role === 'admin') {
        return db_one(
            'SELECT id, admin_id, guest_id, event_key, kind, title, body, target_path, created_at, read_at
             FROM notifications WHERE id = ? AND admin_id = ?',
            'ii',
            [$notificationId, $recipientId]
        );
    }
    if ($role === 'guest') {
        return db_one(
            'SELECT id, admin_id, guest_id, event_key, kind, title, body, target_path, created_at, read_at
             FROM notifications WHERE id = ? AND guest_id = ?',
            'ii',
            [$notificationId, $recipientId]
        );
    }
    return null;
}

/**
 * Marks one notification as read when owned by the given role and recipient.
 * Returns true for owned notifications (including already-read ones) and false otherwise.
 */
function mark_notification_read(string $role, int $recipientId, int $notificationId): bool
{
    $owned = find_owned_notification($role, $recipientId, $notificationId);
    if ($owned === null) {
        return false;
    }
    if ($owned['read_at'] === null) {
        if ($role === 'admin') {
            db_run(
                'UPDATE notifications SET read_at = COALESCE(read_at, ?) WHERE id = ? AND admin_id = ?',
                'sii',
                [date('Y-m-d H:i:s'), $notificationId, $recipientId]
            );
        } else {
            db_run(
                'UPDATE notifications SET read_at = COALESCE(read_at, ?) WHERE id = ? AND guest_id = ?',
                'sii',
                [date('Y-m-d H:i:s'), $notificationId, $recipientId]
            );
        }
    }
    return true;
}

/** Marks all unread notifications for the given role and recipient as read. */
function mark_all_notifications_read(string $role, int $recipientId): void
{
    if ($recipientId <= 0) {
        return;
    }
    if ($role === 'admin') {
        db_run('UPDATE notifications SET read_at = ? WHERE admin_id = ? AND read_at IS NULL', 'si', [date('Y-m-d H:i:s'), $recipientId]);
    } elseif ($role === 'guest') {
        db_run('UPDATE notifications SET read_at = ? WHERE guest_id = ? AND read_at IS NULL', 'si', [date('Y-m-d H:i:s'), $recipientId]);
    }
}

/**
 * Inserts a scoped notification with per-recipient event_key deduplication.
 * Returns the row ID for a newly created alert or an identical event replay; null on invalid input/recipient.
 *
 * @param array{title?:mixed, body?:mixed, target_path?:mixed, kind?:mixed} $data
 */
function add_notification(string $role, int $recipientId, string $eventKey, array $data): ?int
{
    $role = normalize_notification_role($role);
    if ($role === null || !notification_recipient_exists($role, $recipientId)) {
        return null;
    }

    $eventKey = trim($eventKey);
    if (
        $eventKey === ''
        || !mb_check_encoding($eventKey, 'UTF-8')
        || preg_match('/[\x00-\x1F\x7F]/', $eventKey) === 1
        || mb_strlen($eventKey, 'UTF-8') > 100
    ) {
        return null;
    }

    $rawKind = $data['kind'] ?? null;
    $kind = is_string($rawKind) ? trim($rawKind) : '';
    if ($kind === '' || preg_match('/^[a-z0-9._-]{1,40}$/i', $kind) !== 1) {
        return null;
    }

    $rawTitle = $data['title'] ?? null;
    $title = is_string($rawTitle) ? trim($rawTitle) : '';
    if (
        !is_string($rawTitle)
        || $title === ''
        || !mb_check_encoding($rawTitle, 'UTF-8')
        || preg_match('/[\x00-\x1F\x7F]/', $rawTitle) === 1
        || preg_match('/\p{Cc}/u', $rawTitle) === 1
        || mb_strlen($title, 'UTF-8') > 160
    ) {
        return null;
    }

    $rawBody = $data['body'] ?? null;
    $body = is_string($rawBody) ? str_replace(["\r\n", "\r"], "\n", trim($rawBody)) : '';
    if (
        !is_string($rawBody)
        || $body === ''
        || !mb_check_encoding($rawBody, 'UTF-8')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $rawBody) === 1
        || mb_strlen($body, 'UTF-8') > 10000
    ) {
        return null;
    }

    $rawTarget = $data['target_path'] ?? null;
    $targetPath = is_string($rawTarget) ? normalize_notification_target($role, $rawTarget) : null;
    if ($targetPath === null) {
        return null;
    }

    try {
        if ($role === 'admin') {
            db_run(
                'INSERT INTO notifications (admin_id, guest_id, event_key, kind, title, body, target_path)
                 VALUES (?, NULL, ?, ?, ?, ?, ?)',
                'isssss',
                [$recipientId, $eventKey, $kind, $title, $body, $targetPath]
            );
        } else {
            db_run(
                'INSERT INTO notifications (admin_id, guest_id, event_key, kind, title, body, target_path)
                 VALUES (NULL, ?, ?, ?, ?, ?, ?)',
                'isssss',
                [$recipientId, $eventKey, $kind, $title, $body, $targetPath]
            );
        }
        return (int) db()->lastInsertId();
    } catch (PDOException $e) {
        if (!db_is_duplicate($e)) {
            throw $e;
        }
        $existing = $role === 'admin'
            ? db_one(
                'SELECT id, kind, title, body, target_path FROM notifications WHERE admin_id = ? AND event_key = ?',
                'is',
                [$recipientId, $eventKey]
            )
            : db_one(
                'SELECT id, kind, title, body, target_path FROM notifications WHERE guest_id = ? AND event_key = ?',
                'is',
                [$recipientId, $eventKey]
            );
        if (
            $existing !== null
            && (string) $existing['kind'] === $kind
            && (string) $existing['title'] === $title
            && (string) $existing['body'] === $body
            && (string) $existing['target_path'] === $targetPath
        ) {
            return (int) $existing['id'];
        }
        return null;
    }
}

/** Resolves the owning guest account for a reservation; legacy unlinked rows require a verified email match. */
function resolve_reservation_guest_id(array $reservation): ?int
{
    $linkedId = $reservation['guest_id'] ?? null;
    if ($linkedId !== null && (int) $linkedId > 0) {
        $gid = (int) $linkedId;
        return db_one('SELECT id FROM guests WHERE id = ?', 'i', [$gid]) !== null ? $gid : null;
    }

    $email = strtolower(trim((string) ($reservation['email'] ?? '')));
    if ($email === '') {
        return null;
    }
    $verified = db_one('SELECT id FROM guests WHERE email = ? AND email_verified_at IS NOT NULL', 's', [$email]);
    return $verified !== null ? (int) $verified['id'] : null;
}

/**
 * Formats a concise stay date range from persisted reservation fields.
 */
function notification_stay_summary(array $reservation): string
{
    $startRaw = (string) ($reservation['start_date'] ?? '');
    $endRaw = (string) ($reservation['end_date'] ?? '');
    $startTs = strtotime($startRaw);
    $endTs = strtotime($endRaw);
    if ($startTs === false) {
        return '';
    }
    if (($reservation['unit_type'] ?? '') === 'cottage' || $endTs === false) {
        return date('M j, Y', $startTs) . ' (day use)';
    }
    return date('M j', $startTs) . ' – ' . date('M j, Y', $endTs);
}

/**
 * Creates in-app notifications for a persisted reservation lifecycle state without throwing.
 * Pending notifies all existing admins and the owning booker; confirmed/declined notifies the booker only.
 */
function notify_booking_event(int $reservationId): void
{
    if ($reservationId <= 0) {
        return;
    }
    try {
        require_once __DIR__ . '/reservations.php';
        $reservation = find_reservation($reservationId);
        if ($reservation === null) {
            return;
        }
        $status = strtolower(trim((string) ($reservation['status'] ?? '')));
        if (!in_array($status, ['pending', 'confirmed', 'declined'], true)) {
            return;
        }

        $ref = reference_code($reservationId);
        $unitName = trim((string) ($reservation['unit_name'] ?? 'Accommodation'));
        if ($unitName === '') {
            $unitName = 'Accommodation';
        }
        $guestName = trim((string) ($reservation['guest_name'] ?? 'Guest'));
        if ($guestName === '') {
            $guestName = 'Guest';
        }
        $stay = notification_stay_summary($reservation);
        $staySuffix = $stay !== '' ? " ({$stay})" : '';
        $eventKey = 'booking:' . $reservationId . ':' . $status;
        $guestId = resolve_reservation_guest_id($reservation);

        if ($status === 'pending') {
            $admins = db_all('SELECT id FROM admins ORDER BY id ASC');
            foreach ($admins as $admin) {
                add_notification('admin', (int) $admin['id'], $eventKey, [
                    'kind' => 'booking_pending',
                    'title' => notification_clamp_title("New booking {$ref}: {$unitName}"),
                    'body' => "{$guestName} requested {$unitName}{$staySuffix}. Status: Pending review.",
                    'target_path' => 'reservation.php?id=' . $reservationId,
                ]);
            }
            if ($guestId !== null) {
                add_notification('guest', $guestId, $eventKey, [
                    'kind' => 'booking_pending',
                    'title' => notification_clamp_title("Booking {$ref} pending: {$unitName}"),
                    'body' => "Your booking request for {$unitName}{$staySuffix} is pending review.",
                    'target_path' => 'my-bookings.php',
                ]);
            }
            return;
        }

        if ($guestId !== null) {
            $adminNote = str_replace(["\r\n", "\r"], "\n", trim((string) ($reservation['admin_note'] ?? '')));
            $noteSuffix = $adminNote !== '' ? "\nNote from resort: {$adminNote}" : '';
            if ($status === 'confirmed') {
                add_notification('guest', $guestId, $eventKey, [
                    'kind' => 'booking_confirmed',
                    'title' => notification_clamp_title("Booking {$ref} confirmed: {$unitName}"),
                    'body' => "Good news! Your booking for {$unitName}{$staySuffix} is confirmed.{$noteSuffix}",
                    'target_path' => 'my-bookings.php',
                ]);
            } else {
                add_notification('guest', $guestId, $eventKey, [
                    'kind' => 'booking_declined',
                    'title' => notification_clamp_title("Booking {$ref} declined: {$unitName}"),
                    'body' => "Your booking request for {$unitName}{$staySuffix} was declined.{$noteSuffix}",
                    'target_path' => 'my-bookings.php',
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log('Lagalag in-app booking notification failed for reservation ' . $reservationId . ': ' . $e->getMessage());
    }
}

/**
 * Creates in-app notifications for every existing admin when a contact inquiry is saved.
 */
function notify_contact_event(int $messageId): void
{
    if ($messageId <= 0) {
        return;
    }
    try {
        $message = db_one('SELECT id, name, email, message FROM messages WHERE id = ?', 'i', [$messageId]);
        if ($message === null) {
            return;
        }
        $senderName = trim((string) ($message['name'] ?? 'Guest'));
        if ($senderName === '') {
            $senderName = 'Guest';
        }
        $email = trim((string) ($message['email'] ?? ''));
        $preview = mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', (string) ($message['message'] ?? ''))), 0, 180, '…', 'UTF-8');
        $body = $email !== '' ? "{$senderName} ({$email}): {$preview}" : "{$senderName}: {$preview}";
        $eventKey = 'contact:' . $messageId;
        $admins = db_all('SELECT id FROM admins ORDER BY id ASC');
        foreach ($admins as $admin) {
            add_notification('admin', (int) $admin['id'], $eventKey, [
                'kind' => 'inquiry',
                'title' => notification_clamp_title("New inquiry from {$senderName}"),
                'body' => $body,
                'target_path' => 'messages.php?id=' . $messageId,
            ]);
        }
    } catch (Throwable $e) {
        error_log('Lagalag in-app contact notification failed for message ' . $messageId . ': ' . $e->getMessage());
    }
}

/**
 * Creates a booker in-app notification for a successful sent/demo reply when owned by a verified guest.
 */
function notify_reply_event(int $replyId): void
{
    if ($replyId <= 0) {
        return;
    }
    try {
        $row = db_one(
            'SELECT mr.id, mr.message_id, mr.recipient_email, mr.subject, mr.body, mr.status, m.email AS message_email
             FROM message_replies mr
             JOIN messages m ON m.id = mr.message_id
             WHERE mr.id = ?',
            'i',
            [$replyId]
        );
        if ($row === null) {
            return;
        }
        $status = (string) ($row['status'] ?? '');
        if ($status !== 'sent' && $status !== 'demo') {
            return;
        }
        $replyEmail = strtolower(trim((string) ($row['recipient_email'] ?? '')));
        $inquiryEmail = strtolower(trim((string) ($row['message_email'] ?? '')));
        if ($replyEmail === '' || $inquiryEmail === '' || $replyEmail !== $inquiryEmail) {
            return;
        }
        $guest = db_one('SELECT id FROM guests WHERE email = ? AND email_verified_at IS NOT NULL', 's', [$inquiryEmail]);
        if ($guest === null) {
            return;
        }

        $subject = trim((string) ($row['subject'] ?? ''));
        $replyBody = str_replace(["\r\n", "\r"], "\n", trim((string) ($row['body'] ?? '')));
        if ($replyBody === '') {
            return;
        }
        $title = $subject !== ''
            ? notification_clamp_title("Resort reply: {$subject}")
            : 'Resort reply to your inquiry';

        add_notification('guest', (int) $guest['id'], 'reply:' . $replyId, [
            'kind' => 'reply',
            'title' => $title,
            'body' => $replyBody,
            'target_path' => 'notifications.php',
        ]);
    } catch (Throwable $e) {
        error_log('Lagalag in-app reply notification failed for reply ' . $replyId . ': ' . $e->getMessage());
    }
}
