<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_templates.php';
require_once __DIR__ . '/notifications.php';

/**
 * Validates admin reply form input.
 *
 * @return array<string,string>
 */
function message_reply_errors(array $in): array
{
    $errors = [];

    $rawSubject = $in['subject'] ?? null;
    $subject = input_str($in, 'subject');
    if (
        !is_string($rawSubject)
        || !mb_check_encoding($rawSubject, 'UTF-8')
        || preg_match('/[\x00-\x1F\x7F]/', $rawSubject) === 1
        || preg_match('/\p{Cc}/u', $rawSubject) === 1
        || mb_strlen($subject, 'UTF-8') < 1
        || mb_strlen($subject, 'UTF-8') > 160
    ) {
        $errors['subject'] = 'Enter a subject (1–160 characters, single line).';
    }

    $rawBody = $in['body'] ?? null;
    $body = str_replace(["\r\n", "\r"], "\n", input_str($in, 'body'));
    if (
        !is_string($rawBody)
        || !mb_check_encoding($rawBody, 'UTF-8')
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $rawBody) === 1
        || mb_strlen($body, 'UTF-8') < 1
        || mb_strlen($body, 'UTF-8') > 5000
    ) {
        $errors['body'] = 'Write a reply message (1–5000 characters).';
    }

    return $errors;
}

/**
 * Lists chronological reply history for a single contact inquiry.
 *
 * @return array<int,array<string,mixed>>
 */
function list_message_replies(int $messageId): array
{
    if ($messageId <= 0) {
        return [];
    }

    return db_all(
        'SELECT * FROM message_replies WHERE message_id = ? ORDER BY id ASC',
        'i',
        [$messageId]
    );
}

/**
 * Evaluates a duplicate request_token against an existing reply record without resending.
 *
 * @return array{errors:array<string,string>, status:?string, reply_id:?int}
 */
function message_reply_replay_result(
    array $existing,
    int $messageId,
    int $adminId,
    string $subject,
    string $body
): array {
    $matches = (int) $existing['message_id'] === $messageId
        && $existing['admin_id'] !== null
        && (int) $existing['admin_id'] === $adminId
        && (string) $existing['subject'] === $subject
        && (string) $existing['body'] === $body;
    if (!$matches) {
        return [
            'errors' => ['reply' => 'This request token has already been used for a different message, admin, or draft.'],
            'status' => null,
            'reply_id' => null,
        ];
    }

    $replyId = (int) $existing['id'];
    $status = (string) $existing['status'];
    if ($status === 'sent' || $status === 'demo') {
        return ['errors' => [], 'status' => $status, 'reply_id' => $replyId];
    }
    if ($status === 'failed') {
        return [
            'errors' => ['reply' => 'This reply attempt could not be sent. Submit again to retry with a new request.'],
            'status' => 'failed',
            'reply_id' => $replyId,
        ];
    }

    return [
        'errors' => ['reply' => 'This reply is still being processed or its status could not be confirmed. Refresh before retrying.'],
        'status' => 'sending',
        'reply_id' => $replyId,
    ];
}

/**
 * Validates, reserves, and sends an admin email reply to a contact message's stored recipient.
 *
 * @return array{errors:array<string,string>, status:?string, reply_id:?int}
 */
function send_message_reply(int $messageId, int $adminId, array $in): array
{
    $errors = message_reply_errors($in);
    $rawToken = $in['request_token'] ?? null;
    if (!is_string($rawToken) || preg_match('/\A[a-f0-9]{64}\z/', $rawToken) !== 1) {
        $errors['request_token'] = 'Invalid or missing request token. Reload the page and try again.';
    }

    $message = $messageId > 0 ? db_one('SELECT * FROM messages WHERE id = ?', 'i', [$messageId]) : null;
    if ($message === null) {
        $errors['reply'] = 'Message not found.';
        return ['errors' => $errors, 'status' => null, 'reply_id' => null];
    }

    $admin = $adminId > 0 ? db_one('SELECT id, username, display_name FROM admins WHERE id = ?', 'i', [$adminId]) : null;
    if ($admin === null) {
        $errors['reply'] = 'Admin account not found.';
        return ['errors' => $errors, 'status' => null, 'reply_id' => null];
    }

    $rawRecipient = (string) ($message['email'] ?? '');
    $recipientEmail = trim($rawRecipient);
    if (
        $rawRecipient === ''
        || preg_match('/[\x00-\x1F\x7F]/', $rawRecipient) === 1
        || mb_strlen($recipientEmail, 'UTF-8') > 150
        || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        $errors['reply'] = 'The stored recipient email address on this message is invalid.';
        return ['errors' => $errors, 'status' => null, 'reply_id' => null];
    }

    if ($errors !== []) {
        return ['errors' => $errors, 'status' => null, 'reply_id' => null];
    }

    $subject = input_str($in, 'subject');
    $body = str_replace(["\r\n", "\r"], "\n", input_str($in, 'body'));
    $token = (string) $rawToken;

    $adminName = trim((string) ($admin['display_name'] ?? ''));
    if ($adminName === '') {
        $adminName = trim((string) ($admin['username'] ?? 'Resort Admin'));
    }
    $adminName = mb_substr($adminName, 0, 100, 'UTF-8');

    $existing = db_one('SELECT * FROM message_replies WHERE request_token = ?', 's', [$token]);
    if ($existing !== null) {
        return message_reply_replay_result($existing, $messageId, $adminId, $subject, $body);
    }

    $replyId = null;
    try {
        db_run(
            "INSERT INTO message_replies (message_id, admin_id, admin_name, recipient_email, subject, body, request_token, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'sending')",
            'iisssss',
            [$messageId, $adminId, $adminName, $recipientEmail, $subject, $body, $token]
        );
        $replyId = (int) db()->lastInsertId();
    } catch (PDOException $e) {
        if (db_is_duplicate($e)) {
            $existing = db_one('SELECT * FROM message_replies WHERE request_token = ?', 's', [$token]);
            if ($existing !== null) {
                return message_reply_replay_result($existing, $messageId, $adminId, $subject, $body);
            }
        }
        throw $e;
    }

    $configured = mail_is_configured();
    $sentOk = false;
    try {
        $email = build_message_reply_email($message, $subject, $body);
        $sentOk = send_mail(
            $recipientEmail,
            (string) ($message['name'] ?? ''),
            $email['subject'],
            $email['html'],
            $email['text']
        );
    } catch (Throwable $e) {
        error_log('Lagalag message reply delivery failed for message ' . $messageId . ': ' . $e->getMessage());
        $sentOk = false;
    }

    if ($sentOk) {
        $finalStatus = $configured ? 'sent' : 'demo';
        try {
            if ($configured) {
                db_run(
                    "UPDATE message_replies SET status = 'sent', sent_at = ? WHERE id = ?",
                    'si',
                    [date('Y-m-d H:i:s'), $replyId]
                );
            } else {
                db_run(
                    "UPDATE message_replies SET status = 'demo', sent_at = NULL WHERE id = ?",
                    'i',
                    [$replyId]
                );
            }
        } catch (Throwable $e) {
            error_log('Lagalag message reply status update failed after send for reply ' . $replyId . ': ' . $e->getMessage());
            return [
                'errors' => ['reply' => 'The reply may have been processed, but its delivery record could not be updated. Refresh before retrying.'],
                'status' => 'sending',
                'reply_id' => $replyId,
            ];
        }
        notify_reply_event($replyId);
        return ['errors' => [], 'status' => $finalStatus, 'reply_id' => $replyId];
    }

    try {
        db_run(
            "UPDATE message_replies SET status = 'failed', sent_at = NULL WHERE id = ?",
            'i',
            [$replyId]
        );
    } catch (Throwable $e) {
        error_log('Lagalag message reply failure status update failed for reply ' . $replyId . ': ' . $e->getMessage());
        return [
            'errors' => ['reply' => 'Could not send the reply email, and its status record could not be updated. Refresh before retrying.'],
            'status' => 'sending',
            'reply_id' => $replyId,
        ];
    }

    return [
        'errors' => ['reply' => 'Could not send the reply email. Please check your mail setup or try again.'],
        'status' => 'failed',
        'reply_id' => $replyId,
    ];
}
