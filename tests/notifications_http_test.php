<?php
declare(strict_types=1);
require __DIR__ . '/http_helpers.php';
$sandbox = wf_create_sandbox();
define('MAIL_OUTBOX', $sandbox['outbox']);
require __DIR__ . '/db_bootstrap.php';
$server = null; $cleaned = false;
$cleanup = static function () use (&$server, &$sandbox, &$cleaned): void {
    if ($cleaned) return;
    $cleaned = true; wf_stop_server($server); wf_cleanup_sandbox($sandbox);
};
register_shutdown_function($cleanup);

try {
    $server = wf_start_server($sandbox, (string) realpath(__DIR__ . '/..'));
    $admin = wf_http_client($server, $sandbox, 'notification-admin');
    $guest = wf_http_client($server, $sandbox, 'notification-guest');
    $otherGuest = wf_http_client($server, $sandbox, 'notification-other-guest');
    $anon = wf_http_client($server, $sandbox, 'notification-anon');
    $adminId = create_admin('notification-http', 'Notification!234', 'Admin');
    $guestId = 0; $otherGuestId = 0;
    foreach (['owner@example.test', 'other@example.test'] as $idx => $email) {
        $created = save_unverified_guest(['name' => 'Notification Guest', 'email' => $email, 'phone' => '09123456789', 'password' => 'Notification!234']);
        $gid = (int) $created['id'];
        db_run('UPDATE guests SET email_verified_at = NOW() WHERE id = ?', 'i', [$gid]);
        if ($idx === 0) $guestId = $gid; else $otherGuestId = $gid;
    }
    $booking = create_reservation(['unit_id' => 1, 'guest_id' => $guestId, 'start_date' => '2027-09-02', 'end_date' => '2027-09-03',
        'adults' => 1, 'kids' => 0, 'guest_name' => 'Notification Guest', 'email' => 'owner@example.test', 'phone' => '09123456789', 'notes' => ''], '2026-11-29');
    $reservationId = (int) reservation_by_token($booking['token'])['id'];
    $adminCsrf = ''; $guestCsrf = '';

    test('notification centers require the matching role and their headers expose accessible bells', function () use ($admin, $guest, $otherGuest, $anon, &$adminCsrf, &$guestCsrf) {
        eq(302, wf_http_get($anon, '/admin/notifications.php')['status']);
        eq(302, wf_http_get($anon, '/html/notifications.php')['status']);
        $page = wf_http_get($admin, '/admin/login.php');
        eq(302, wf_http_post($admin, '/admin/login.php', ['csrf' => wf_csrf($page['body']), 'username' => 'notification-http', 'password' => 'Notification!234'])['status']);
        foreach ([[$guest, 'owner@example.test'], [$otherGuest, 'other@example.test']] as [$client, $email]) {
            $login = wf_http_get($client, '/html/login.php');
            eq(302, wf_http_post($client, '/html/login.php', ['csrf' => wf_csrf($login['body']), 'email' => $email, 'password' => 'Notification!234'])['status']);
        }
        eq(302, wf_http_get($guest, '/admin/notifications.php')['status']);
        eq(302, wf_http_get($admin, '/html/notifications.php')['status']);
        $adminPage = wf_http_get($admin, '/admin/notifications.php');
        $guestPage = wf_http_get($guest, '/html/notifications.php');
        foreach ([$adminPage, $guestPage] as $response) {
            eq(200, $response['status']); wf_assert_clean_response($response, 'Notification center');
            $xp = wf_xpath($response['body']);
            eq(1, $xp->query('//*[@data-notification-bell]')->length);
            eq(true, $xp->query('//*[@data-notification-bell]//summary')->length === 1);
            eq(true, stripos($response['body'], 'notifications') !== false);
        }
        $adminCsrf = wf_csrf($adminPage['body']); $guestCsrf = wf_csrf($guestPage['body']);
    });

    test('notification changes need CSRF and an owned ID, and GET never marks alerts read', function () use ($admin, $guest, $otherGuest, $adminId, $guestId, $otherGuestId, &$adminCsrf, &$guestCsrf) {
        $adminAlert = list_notifications('admin', $adminId)[0];
        $guestAlert = list_notifications('guest', $guestId)[0];
        eq(400, wf_http_post($admin, '/admin/notifications.php', ['csrf' => 'invalid', 'action' => 'read_all'])['status']);
        eq(400, wf_http_post($guest, '/html/notifications.php', ['csrf' => 'invalid', 'action' => 'read', 'id' => $guestAlert['id']])['status']);
        wf_http_get($admin, '/admin/notifications.php?action=read_all');
        eq(1, notification_count('admin', $adminId));
        $foreignRole = wf_http_post($guest, '/html/notifications.php', ['csrf' => $guestCsrf, 'action' => 'open', 'id' => $adminAlert['id']]);
        eq(true, in_array($foreignRole['status'], [403, 404], true));
        $otherPage = wf_http_get($otherGuest, '/html/notifications.php');
        $foreignOwner = wf_http_post($otherGuest, '/html/notifications.php', ['csrf' => wf_csrf($otherPage['body']), 'action' => 'read', 'id' => $guestAlert['id']]);
        eq(true, in_array($foreignOwner['status'], [403, 404], true));
        eq(1, notification_count('guest', $guestId)); eq(0, notification_count('guest', $otherGuestId));
    });

    test('opening an admin alert marks only that owned alert read and redirects to its booking', function () use ($admin, $adminId, $guestId, $reservationId, &$adminCsrf) {
        $alert = list_notifications('admin', $adminId)[0];
        $opened = wf_http_post($admin, '/admin/notifications.php', ['csrf' => $adminCsrf, 'action' => 'open', 'id' => $alert['id'], 'target_path' => 'https://evil.example']);
        eq(302, $opened['status']); eq('reservation.php?id=' . $reservationId, $opened['location']);
        eq(0, notification_count('admin', $adminId)); eq(1, notification_count('guest', $guestId));
    });

    test('guest notification content is escaped, private, and mark-all is scoped to the guest', function () use ($guest, $otherGuest, $adminId, $guestId, &$guestCsrf) {
        add_notification('guest', $guestId, 'private-http-content', ['title' => 'Private <script>alert</script>',
            'body' => 'Only the owner can read <this> resort reply.', 'target_path' => 'notifications.php', 'kind' => 'reply']);
        $owned = wf_http_get($guest, '/html/notifications.php');
        eq(true, strpos($owned['body'], 'Private &lt;script&gt;alert&lt;/script&gt;') !== false);
        eq(false, strpos($owned['body'], '<script>alert</script>') !== false);
        eq(true, strpos($owned['body'], '&lt;this&gt;') !== false);
        eq(false, strpos(wf_http_get($otherGuest, '/html/notifications.php')['body'], 'Only the owner can read') !== false);
        $beforeAdmin = notification_count('admin', $adminId);
        $read = wf_http_post($guest, '/html/notifications.php', ['csrf' => $guestCsrf, 'action' => 'read_all']);
        eq(302, $read['status']); eq('notifications.php', $read['location']);
        eq(0, notification_count('guest', $guestId)); eq($beforeAdmin, notification_count('admin', $adminId));
    });

    test('notification HTTP requests do not emit PHP errors or warnings', function () use ($sandbox) {
        eq('', trim((string) file_get_contents($sandbox['php_error_log'])));
    });
} finally { $cleanup(); }
