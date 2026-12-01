<?php
declare(strict_types=1);

require __DIR__ . '/http_helpers.php';
$sandbox = wf_create_sandbox();
define('MAIL_OUTBOX', $sandbox['outbox']);
require __DIR__ . '/db_bootstrap.php';
$server = null;
$cleaned = false;
$cleanup = static function () use (&$cleaned, &$server, &$sandbox): void {
    if ($cleaned) return;
    $cleaned = true;
    wf_stop_server($server);
    wf_cleanup_sandbox($sandbox);
};
register_shutdown_function($cleanup);

try {
    $server = wf_start_server($sandbox, (string) realpath(__DIR__ . '/..'));
    $admin = wf_http_client($server, $sandbox, 'reply-admin');
    $anon = wf_http_client($server, $sandbox, 'reply-anon');
    create_admin('reply-http', 'ReplyHttp!234', 'Resort Reply Admin');
    save_message(['name' => 'HTTP <Guest>', 'email' => 'reply-recipient@example.test', 'phone' => '', 'message' => 'Hello, can we reserve two rooms?']);
    $id = (int) list_messages()[0]['id'];
    $countMail = static fn(): int => is_file(MAIL_OUTBOX)
        ? preg_match_all('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] To: /m', (string) file_get_contents(MAIL_OUTBOX)) : 0;
    $csrf = '';
    $token = '';

    test('reply endpoint requires admin authentication and valid CSRF before sending', function () use ($admin, $anon, $id, $countMail, &$csrf) {
        $fields = ['action' => 'reply', 'id' => $id, 'subject' => 'Reply', 'body' => 'Available', 'request_token' => bin2hex(random_bytes(32))];
        eq(302, wf_http_post($anon, '/admin/messages.php', $fields)['status']);
        eq(0, $countMail());
        $login = wf_http_get($admin, '/admin/login.php');
        eq(302, wf_http_post($admin, '/admin/login.php', ['csrf' => wf_csrf($login['body']), 'username' => 'reply-http', 'password' => 'ReplyHttp!234'])['status']);
        $page = wf_http_get($admin, '/admin/messages.php?id=' . $id);
        $csrf = wf_csrf($page['body']);
        $fields['csrf'] = 'invalid';
        eq(400, wf_http_post($admin, '/admin/messages.php', $fields)['status']);
        eq(0, $countMail());
    });

    test('reply popup opens via GET without sending and invalid draft stays visible', function () use ($admin, $id, $countMail, &$csrf, &$token) {
        $page = wf_http_get($admin, '/admin/messages.php?id=' . $id . '&reply=1');
        eq(200, $page['status']);
        $xp = wf_xpath($page['body']);
        eq(1, $xp->query('//*[@id="message-reply-modal" and not(@hidden)]')->length);
        eq(true, strpos($page['body'], 'reply-recipient@example.test') !== false);
        $csrf = wf_csrf($page['body']);
        $token = wf_input_value($page['body'], 'request_token');
        eq(1, preg_match('/^[a-f0-9]{64}$/', $token));
        $post = wf_http_post($admin, '/admin/messages.php', [
            'csrf' => $csrf, 'action' => 'reply', 'id' => $id, 'subject' => '',
            'body' => 'Keep <this> draft', 'request_token' => $token,
        ]);
        eq(200, $post['status']);
        $invalid = wf_xpath($post['body']);
        eq(1, $invalid->query('//*[@id="message-reply-modal" and not(@hidden)]')->length);
        eq(1, $invalid->query('//*[@id="err-reply-subject"]')->length);
        eq('Keep <this> draft', $invalid->query('//textarea[@name="body"]')->item(0)->textContent);
        eq(0, $invalid->query('//this')->length);
        eq(0, $countMail());
    });

    test('reply POST sends once to stored sender and displays escaped demo history', function () use ($admin, $id, $countMail, &$csrf, &$token) {
        $fields = ['csrf' => $csrf, 'action' => 'reply', 'id' => $id, 'subject' => 'Re: room availability',
            'body' => "Two rooms are available.\n<script>reply-test</script>", 'request_token' => $token,
            'to' => 'attacker@example.test', 'email' => 'attacker@example.test'];
        $sent = wf_http_post($admin, '/admin/messages.php', $fields);
        eq(302, $sent['status']); eq('messages.php?id=' . $id, $sent['location']);
        eq(1, $countMail());
        $mail = (string) file_get_contents(MAIL_OUTBOX);
        eq(true, strpos($mail, '<reply-recipient@example.test>') !== false);
        eq(false, strpos($mail, 'attacker@example.test') !== false);
        $row = db_one('SELECT * FROM message_replies WHERE message_id = ?', 'i', [$id]);
        eq('demo', $row['status']); eq($fields['body'], $row['body']);
        $history = wf_http_get($admin, '/admin/messages.php?id=' . $id);
        eq(true, stripos($history['body'], 'demo') !== false);
        eq(true, strpos($history['body'], 'Two rooms are available.') !== false);
        eq(true, strpos($history['body'], '&lt;script&gt;reply-test&lt;/script&gt;') !== false);
        eq(false, strpos($history['body'], '<script>reply-test</script>') !== false);
        $again = wf_http_post($admin, '/admin/messages.php', $fields);
        eq(302, $again['status']); eq(1, $countMail());
        eq(1, (int) db_one('SELECT COUNT(*) AS n FROM message_replies WHERE message_id = ?', 'i', [$id])['n']);
    });

    test('uncertain delivery retains the original token and does not offer an immediate duplicate send', function () use ($admin, $id, $countMail, &$csrf, &$token) {
        $row = db_one('SELECT * FROM message_replies WHERE request_token = ?', 's', [$token]);
        db_run("UPDATE message_replies SET status = 'sending' WHERE id = ?", 'i', [(int) $row['id']]);
        $before = $countMail();
        try {
            $pending = wf_http_post($admin, '/admin/messages.php', ['csrf' => $csrf, 'action' => 'reply', 'id' => $id,
                'subject' => $row['subject'], 'body' => $row['body'], 'request_token' => $token]);
            eq(200, $pending['status']); eq($before, $countMail());
            eq($token, wf_input_value($pending['body'], 'request_token'));
            eq(1, wf_xpath($pending['body'])->query('//*[@id="message-reply-modal"]//button[@type="submit" and @disabled]')->length);
        } finally { db_run("UPDATE message_replies SET status = 'demo' WHERE id = ?", 'i', [(int) $row['id']]); }
    });

    test('SMTP or outbox failure preserves draft, marks failure and allows an explicit fresh retry', function () use ($admin, $id, $countMail, &$csrf) {
        $page = wf_http_get($admin, '/admin/messages.php?id=' . $id . '&reply=1');
        $oldToken = wf_input_value($page['body'], 'request_token');
        $backup = MAIL_OUTBOX . '.saved';
        rename(MAIL_OUTBOX, $backup);
        mkdir(MAIL_OUTBOX);
        try {
            $failure = wf_http_post($admin, '/admin/messages.php', ['csrf' => $csrf, 'action' => 'reply', 'id' => $id,
                'subject' => 'Retry this reply', 'body' => 'Keep this text after failure.', 'request_token' => $oldToken]);
            eq(200, $failure['status']);
            $xp = wf_xpath($failure['body']);
            eq(1, $xp->query('//*[@id="message-reply-modal" and not(@hidden)]')->length);
            eq('Keep this text after failure.', $xp->query('//textarea[@name="body"]')->item(0)->textContent);
            $freshToken = wf_input_value($failure['body'], 'request_token');
            eq(false, $freshToken === $oldToken);
            eq('failed', db_one('SELECT status FROM message_replies WHERE request_token = ?', 's', [$oldToken])['status']);
        } finally {
            rmdir(MAIL_OUTBOX);
            rename($backup, MAIL_OUTBOX);
        }
        $retry = wf_http_post($admin, '/admin/messages.php', ['csrf' => $csrf, 'action' => 'reply', 'id' => $id,
            'subject' => 'Retry this reply', 'body' => 'Keep this text after failure.', 'request_token' => $freshToken]);
        eq(302, $retry['status']); eq(2, $countMail());
    });
} finally { $cleanup(); }
