<?php
declare(strict_types=1);
require __DIR__ . '/db_bootstrap.php';

$adminId = create_admin('notif-admin', 'NotifyTest!234', 'Notification Admin');
$otherAdminId = create_admin('other-admin', 'NotifyTest!234', 'Other Admin');
$makeGuest = static function (string $email): int {
    $result = save_unverified_guest(['name' => 'Notification Guest', 'email' => $email, 'phone' => '09123456789', 'password' => 'NotifyGuest!234']);
    $id = (int) $result['id'];
    db_run('UPDATE guests SET email_verified_at = NOW() WHERE id = ?', 'i', [$id]);
    return $id;
};
$guestId = $makeGuest('notify-guest@example.test');
$otherGuestId = $makeGuest('other-guest@example.test');
$today = '2026-11-29';
$bookingInput = ['unit_id' => 1, 'guest_id' => $guestId, 'start_date' => '2027-08-10', 'end_date' => '2027-08-11',
    'adults' => 2, 'kids' => 0, 'guest_name' => 'Notification <Guest>', 'email' => 'notify-guest@example.test', 'phone' => '09123456789', 'notes' => ''];
$reservationId = null;

test('new booking alerts both admins and only its owning booker', function () use ($adminId, $otherAdminId, $guestId, $otherGuestId, $bookingInput, $today, &$reservationId) {
    $booking = create_reservation($bookingInput, $today);
    eq([], $booking['errors']);
    $row = reservation_by_token($booking['token']); $reservationId = (int) $row['id'];
    eq(1, notification_count('admin', $adminId));
    eq(1, notification_count('admin', $otherAdminId));
    eq(1, notification_count('guest', $guestId));
    eq(0, notification_count('guest', $otherGuestId));
    $adminAlert = list_notifications('admin', $adminId)[0];
    eq(true, strpos($adminAlert['target_path'], 'reservation.php?id=' . $reservationId) !== false);
    eq(true, strpos($adminAlert['title'] . $adminAlert['body'], reference_code($reservationId)) !== false);
});

test('booking decisions notify the owner once and rejected repeats produce no new alerts', function () use ($guestId, &$reservationId) {
    $before = count(list_notifications('guest', $guestId));
    eq(null, approve_reservation($reservationId, 'See you soon.'));
    eq($before + 1, count(list_notifications('guest', $guestId)));
    eq(true, approve_reservation($reservationId, '') !== null);
    eq($before + 1, count(list_notifications('guest', $guestId)));
    notify_booking_event($reservationId);
    eq($before + 1, count(list_notifications('guest', $guestId)));
});

test('decline alerts are distinct and invalid bookings create no alerts', function () use ($guestId, $bookingInput, $today) {
    $input = $bookingInput; $input['start_date'] = '2027-08-20'; $input['end_date'] = '2027-08-21';
    $pending = create_reservation($input, $today);
    $id = (int) reservation_by_token($pending['token'])['id'];
    $before = count(list_notifications('guest', $guestId));
    eq(null, decline_reservation($id, 'Please choose another day.'));
    eq($before + 1, count(list_notifications('guest', $guestId)));
    $last = list_notifications('guest', $guestId)[0];
    eq(true, stripos($last['title'] . $last['body'], 'declined') !== false);
    eq(true, decline_reservation($id, '') !== null);
    $input['adults'] = 99;
    eq(true, create_reservation($input, $today)['errors'] !== []);
    eq($before + 1, count(list_notifications('guest', $guestId)));
});

test('notifications cannot be read, counted or modified through another account or role', function () use ($adminId, $otherAdminId, $guestId, $otherGuestId) {
    $alert = list_notifications('admin', $adminId)[0];
    $before = notification_count('admin', $adminId);
    $otherBefore = notification_count('admin', $otherAdminId);
    eq(true, $before > 0);
    eq(false, mark_notification_read('admin', $otherAdminId, (int) $alert['id']));
    eq(false, mark_notification_read('guest', $guestId, (int) $alert['id']));
    eq(false, mark_notification_read('guest', $otherGuestId, (int) $alert['id']));
    eq($before, notification_count('admin', $adminId));
    eq(true, mark_notification_read('admin', $adminId, (int) $alert['id']));
    eq($before - 1, notification_count('admin', $adminId));
    eq($otherBefore, notification_count('admin', $otherAdminId));
    mark_all_notifications_read('guest', $guestId);
    eq(0, notification_count('guest', $guestId));
    eq(true, count(list_notifications('guest', $guestId)) >= 4);
    eq([], list_notifications('guest', $guestId, 50, true));
});

test('new inquiries notify admins and successful replies notify only the verified matching booker', function () use ($adminId, $guestId, $otherGuestId) {
    $beforeAdmin = notification_count('admin', $adminId);
    save_message(['name' => 'Inquiry Guest', 'email' => 'notify-guest@example.test', 'phone' => '', 'message' => 'Are there rooms available?']);
    $messageId = (int) list_messages()[0]['id'];
    eq($beforeAdmin + 1, notification_count('admin', $adminId));
    notify_contact_event($messageId);
    eq($beforeAdmin + 1, notification_count('admin', $adminId));
    $beforeGuest = count(list_notifications('guest', $guestId));
    $reply = send_message_reply($messageId, $adminId, ['subject' => 'Availability', 'body' => 'Yes, two <rooms> are available.', 'request_token' => bin2hex(random_bytes(32))]);
    eq('demo', $reply['status']);
    eq($beforeGuest + 1, count(list_notifications('guest', $guestId)));
    $alert = list_notifications('guest', $guestId)[0];
    eq(true, strpos($alert['body'], 'two <rooms>') !== false);
    eq(0, notification_count('guest', $otherGuestId));
    notify_reply_event((int) $reply['reply_id']);
    eq($beforeGuest + 1, count(list_notifications('guest', $guestId)));
});

test('unverified senders and failed reply records do not generate booker alerts', function () use ($adminId, $guestId) {
    $guest = save_unverified_guest(['name' => 'Unverified', 'email' => 'unverified@example.test', 'phone' => '09123456789', 'password' => 'NotifyGuest!234']);
    save_message(['name' => 'Unverified', 'email' => 'unverified@example.test', 'phone' => '', 'message' => 'An unverified inquiry']);
    $mid = (int) list_messages()[0]['id'];
    $reply = send_message_reply($mid, $adminId, ['subject' => 'Reply', 'body' => 'Hello there.', 'request_token' => bin2hex(random_bytes(32))]);
    eq('demo', $reply['status']); eq(0, notification_count('guest', (int) $guest['id']));
    $before = count(list_notifications('guest', $guestId));
    db_run('UPDATE messages SET email = ? WHERE id = ?', 'si', ['notify-guest@example.test', $mid]);
    db_run("UPDATE message_replies SET status = 'failed', recipient_email = ? WHERE id = ?", 'si', ['notify-guest@example.test', $reply['reply_id']]);
    notify_reply_event((int) $reply['reply_id']);
    eq($before, count(list_notifications('guest', $guestId)));
});

test('event insertion deduplicates and rejects unsafe targets and unknown recipients', function () use ($adminId) {
    $data = ['title' => 'Safe <title>', 'body' => '<script>safe text</script>', 'target_path' => 'messages.php?id=1', 'kind' => 'inquiry'];
    $first = add_notification('admin', $adminId, 'test-event-unique', $data);
    eq(true, is_int($first));
    eq($first, add_notification('admin', $adminId, 'test-event-unique', $data));
    foreach (['https://evil.example/x', '//evil.example/x', 'javascript:alert(1)', '../config/mail.php', 'messages.php?x=%0d%0aLocation:evil'] as $path) {
        $data['target_path'] = $path;
        eq(null, add_notification('admin', $adminId, 'unsafe-' . md5($path), $data));
    }
    $data['target_path'] = 'messages.php?id=1';
    eq(null, add_notification('guest', 999999, 'unknown', $data));
    eq(null, add_notification('unknown', $adminId, 'bad-role', $data));
});

// MySQL-only: database/*.php upgrade helpers use SHOW TABLES. Supabase gets its schema from database/supabase.sql.
if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') test('notification schema upgrade preserves existing rows and is idempotent', function () {
    require_once __DIR__ . '/../database/notifications.php';
    $before = (int) db_one('SELECT COUNT(*) AS n FROM notifications')['n'];
    eq(false, upgrade_notifications_schema(db()));
    eq($before, (int) db_one('SELECT COUNT(*) AS n FROM notifications')['n']);
});

// MySQL-only: database/*.php upgrade helpers use SHOW TABLES. Supabase gets its schema from database/supabase.sql.
if (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') test('notification storage failure cannot undo a saved booking or suppress its email', function () use ($bookingInput, $today) {
    require_once __DIR__ . '/../database/notifications.php';
    $oldLog = ini_get('error_log');
    $log = sys_get_temp_dir() . '/lagalag-notify-failure-' . getmypid() . '.log';
    ini_set('error_log', $log);
    $beforeMail = substr_count((string) file_get_contents(MAIL_OUTBOX), 'Subject:');
    db()->query('DROP TABLE notifications');
    try {
        $input = $bookingInput; $input['start_date'] = '2027-10-10'; $input['end_date'] = '2027-10-11';
        $saved = create_reservation($input, $today);
        eq([], $saved['errors']);
        $reservation = reservation_by_token($saved['token']);
        eq('pending', $reservation['status']);
        eq(null, approve_reservation((int) $reservation['id'], 'Approved even if alert storage fails.'));
        eq('confirmed', find_reservation((int) $reservation['id'])['status']);
        eq($beforeMail + 2, substr_count((string) file_get_contents(MAIL_OUTBOX), 'Subject:'));
    } finally {
        eq(true, upgrade_notifications_schema(db()));
        eq(false, upgrade_notifications_schema(db()));
        ini_set('error_log', $oldLog);
        if (is_file($log)) unlink($log);
    }
});
