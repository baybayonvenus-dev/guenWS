<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

create_admin('reply-test', 'ReplyTest!234', 'Resort <Admin>');
$adminId = (int) db_one('SELECT id FROM admins WHERE username = ?', 's', ['reply-test'])['id'];
save_message(['name' => 'Clara <Guest>', 'email' => 'clara@example.test', 'phone' => '', 'message' => 'Can we book <two> rooms?']);
$message = list_messages()[0];
$messageId = (int) $message['id'];
$draft = static fn(): array => ['subject' => 'Re: Your resort inquiry', 'body' => "Hello Clara,\nTwo rooms are available. <Thank you>", 'request_token' => bin2hex(random_bytes(32))];
$mailCount = static fn(): int => is_file(MAIL_OUTBOX)
    ? preg_match_all('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] To: /m', (string) file_get_contents(MAIL_OUTBOX)) : 0;

test('reply validation accepts useful text and refuses missing, oversized, array and header-control input', function () use ($draft) {
    eq([], message_reply_errors($draft()));
    foreach (['', str_repeat('x', 161), "Hello\r\nBcc: bad@example.test", "Hello\0World", ['bad']] as $subject) {
        $input = $draft(); $input['subject'] = $subject;
        eq(true, isset(message_reply_errors($input)['subject']));
    }
    foreach (['', '   ', str_repeat('x', 5001), ['bad']] as $body) {
        $input = $draft(); $input['body'] = $body;
        eq(true, isset(message_reply_errors($input)['body']));
    }
});

test('reply template escapes original and reply text and has a complete plain-text alternative', function () use ($message, $draft) {
    $input = $draft();
    $email = build_message_reply_email($message, $input['subject'], $input['body']);
    eq($input['subject'], $email['subject']);
    foreach (['Clara &lt;Guest&gt;', '&lt;Thank you&gt;', '&lt;two&gt;'] as $escaped) {
        eq(true, strpos($email['html'], $escaped) !== false);
    }
    eq(false, strpos($email['html'], '<Thank you>') !== false);
    eq(true, strpos($email['text'], $input['body']) !== false);
    eq(true, strpos($email['text'], $message['message']) !== false);
    eq(true, stripos($email['html'], 'Lagalag') !== false);
});

test('reply sends to stored sender, records demo truthfully and retains exact conversation content', function () use ($messageId, $adminId, $draft, $mailCount) {
    $before = $mailCount();
    $input = $draft();
    $input['to'] = 'forged@example.test'; $input['email'] = 'forged@example.test';
    $result = send_message_reply($messageId, $adminId, $input);
    eq([], $result['errors']); eq('demo', $result['status']);
    eq($before + 1, $mailCount());
    $rows = list_message_replies($messageId);
    $row = $rows[count($rows) - 1];
    eq('clara@example.test', $row['recipient_email']);
    eq($input['subject'], $row['subject']); eq($input['body'], $row['body']);
    eq('Resort <Admin>', $row['admin_name']); eq('demo', $row['status']);
    eq(null, $row['sent_at']);
    $outbox = (string) file_get_contents(MAIL_OUTBOX);
    eq(true, strpos($outbox, '<clara@example.test>') !== false);
    eq(false, strpos($outbox, 'forged@example.test') !== false);
});

test('same request token never sends twice and cannot be rebound to another payload or message', function () use ($messageId, $adminId, $draft, $mailCount) {
    $input = $draft();
    $first = send_message_reply($messageId, $adminId, $input);
    eq([], $first['errors']);
    $before = $mailCount(); $count = count(list_message_replies($messageId));
    $again = send_message_reply($messageId, $adminId, $input);
    eq([], $again['errors']); eq($first['reply_id'], $again['reply_id']);
    eq($before, $mailCount()); eq($count, count(list_message_replies($messageId)));
    $changed = $input; $changed['body'] = 'A different reply';
    eq(true, send_message_reply($messageId, $adminId, $changed)['errors'] !== []);
    save_message(['name' => 'Another guest', 'email' => 'other@example.test', 'phone' => '', 'message' => 'Another inquiry']);
    $otherId = (int) list_messages()[0]['id'];
    eq(true, send_message_reply($otherId, $adminId, $input)['errors'] !== []);
    eq($before, $mailCount()); eq([], list_message_replies($otherId));
});

test('missing records, invalid recipient and invalid tokens cannot create or send replies', function () use ($messageId, $adminId, $draft, $mailCount) {
    $before = $mailCount(); $count = count(list_message_replies($messageId));
    eq(true, send_message_reply(999999, $adminId, $draft())['errors'] !== []);
    eq(true, send_message_reply($messageId, 999999, $draft())['errors'] !== []);
    $bad = $draft(); $bad['request_token'] = 'invalid';
    eq(true, send_message_reply($messageId, $adminId, $bad)['errors'] !== []);
    db_run('UPDATE messages SET email = ? WHERE id = ?', 'si', ["bad\r\n@example.test", $messageId]);
    try { eq(true, send_message_reply($messageId, $adminId, $draft())['errors'] !== []); }
    finally { db_run('UPDATE messages SET email = ? WHERE id = ?', 'si', ['clara@example.test', $messageId]); }
    eq($before, $mailCount()); eq($count, count(list_message_replies($messageId)));
});

test('request tokens with trailing newlines are rejected without creating or sending a reply', function () use ($messageId, $adminId, $draft, $mailCount) {
    $before = $mailCount(); $rows = count(list_message_replies($messageId));
    foreach (["\n", "\r\n"] as $ending) {
        $input = $draft(); $input['request_token'] .= $ending;
        eq(true, isset(send_message_reply($messageId, $adminId, $input)['errors']['request_token']));
    }
    eq($before, $mailCount()); eq($rows, count(list_message_replies($messageId)));
});

test('transport failure is recorded as failed and a new retry can succeed without resending the failed token', function () use ($messageId, $adminId, $draft, $mailCount) {
    $backup = MAIL_OUTBOX . '.reply-backup';
    $errorLog = sys_get_temp_dir() . '/lagalag-reply-error-' . getmypid() . '.log';
    $previousLog = ini_get('error_log');
    ini_set('error_log', $errorLog);
    $hadOutbox = is_file(MAIL_OUTBOX);
    if ($hadOutbox) rename(MAIL_OUTBOX, $backup);
    mkdir(MAIL_OUTBOX);
    $input = $draft();
    try {
        $failed = send_message_reply($messageId, $adminId, $input);
        eq('failed', $failed['status']); eq(true, $failed['errors'] !== []);
        $row = db_one('SELECT * FROM message_replies WHERE id = ?', 'i', [$failed['reply_id']]);
        eq('failed', $row['status']); eq(null, $row['sent_at']); eq($input['body'], $row['body']);
    } finally {
        rmdir(MAIL_OUTBOX);
        if ($hadOutbox) rename($backup, MAIL_OUTBOX);
        ini_set('error_log', $previousLog);
        if (is_file($errorLog)) unlink($errorLog);
    }
    $before = $mailCount();
    eq('failed', send_message_reply($messageId, $adminId, $input)['status']);
    eq($before, $mailCount());
    $input['request_token'] = bin2hex(random_bytes(32));
    eq('demo', send_message_reply($messageId, $adminId, $input)['status']);
    eq($before + 1, $mailCount());
});

test('reply history is ordered by creation and stays isolated per inquiry', function () use ($messageId) {
    $rows = list_message_replies($messageId);
    eq(true, count($rows) >= 3);
    $ids = array_map(static fn(array $row): int => (int) $row['id'], $rows);
    $sorted = $ids; sort($sorted); eq($sorted, $ids);
    eq([], list_message_replies(999999));
});

test('deleting an inquiry also removes its own reply history', function () use ($messageId) {
    eq(true, count(list_message_replies($messageId)) > 0);
    delete_message($messageId);
    eq([], list_message_replies($messageId));
});

// MySQL-only: database/*.php upgrade helpers use SHOW TABLES. Supabase gets its schema from database/supabase.sql.
if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') test('reply schema upgrade is additive and idempotent on an existing database', function () {
    require_once __DIR__ . '/../database/message-replies.php';
    $before = count(list_messages());
    db()->query('DROP TABLE message_replies');
    eq(true, upgrade_message_replies_schema(db()));
    eq(false, upgrade_message_replies_schema(db()));
    eq($before, count(list_messages()));
    eq([], db_all('SELECT * FROM message_replies'));
});
