<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';
@unlink(MAIL_OUTBOX);
$base = ['unit_id' => 1, 'start_date' => '2027-02-10', 'end_date' => '2027-02-12', 'adults' => 2, 'kids' => 1,
    'guest_name' => 'Email Test <guest>', 'email' => 'email-test@example.com', 'phone' => '09123456789', 'notes' => ''];
$today = '2026-11-29';

function test_outbox(): string
{
    return is_file(MAIL_OUTBOX) ? (string) file_get_contents(MAIL_OUTBOX) : '';
}

function test_mail_count(): int
{
    return substr_count(test_outbox(), 'Subject:');
}

test('booking creation sends one pending receipt to the booker', function () use ($base, $today) {
    $before = test_mail_count();
    $result = create_reservation($base, $today);
    eq([], $result['errors']);
    $GLOBALS['mail_test_pending_id'] = (int) reservation_by_token($result['token'])['id'];
    eq($before + 1, test_mail_count());
    $log = test_outbox();
    eq(true, strpos($log, '<email-test@example.com>') !== false);
    eq(true, strpos($log, reference_code($GLOBALS['mail_test_pending_id'])) !== false);
    eq(true, stripos($log, 'pending') !== false);
});

test('successful approval emails confirmed status once and repeat approval sends nothing', function () {
    $id = $GLOBALS['mail_test_pending_id'];
    $before = test_mail_count();
    eq(null, approve_reservation($id, 'Please arrive after 2 PM.'));
    eq($before + 1, test_mail_count());
    eq(true, stripos(test_outbox(), 'confirmed') !== false);
    eq(true, strpos(test_outbox(), 'Please arrive after 2 PM.') !== false);
    eq('Only pending requests can be approved.', approve_reservation($id, ''));
    eq($before + 1, test_mail_count());
});

test('conflicting approval sends no confirmation and a decline sends exactly one update', function () use ($base, $today) {
    $a = create_reservation(['start_date' => '2027-03-10', 'end_date' => '2027-03-12'] + $base, $today);
    $b = create_reservation(['start_date' => '2027-03-11', 'end_date' => '2027-03-13'] + $base, $today);
    $aId = (int) reservation_by_token($a['token'])['id'];
    $bId = (int) reservation_by_token($b['token'])['id'];
    eq(null, approve_reservation($aId, ''));
    $before = test_mail_count();
    eq(true, approve_reservation($bId, '') !== null);
    eq($before, test_mail_count());
    eq(null, decline_reservation($bId, 'Please choose another date.'));
    eq($before + 1, test_mail_count());
    eq(true, stripos(test_outbox(), 'declined') !== false);
    eq(true, strpos(test_outbox(), 'Please choose another date.') !== false);
    eq('Only pending requests can be declined.', decline_reservation($bId, ''));
    eq($before + 1, test_mail_count());
});

test('invalid booking sends no email', function () use ($base, $today) {
    $before = test_mail_count();
    eq(true, create_reservation(['email' => 'invalid-address'] + $base, $today)['errors'] !== []);
    eq($before, test_mail_count());
});

test('booking email escapes guest and admin text and includes persisted totals in both formats', function () {
    $r = find_reservation($GLOBALS['mail_test_pending_id']);
    $r['admin_note'] = '<script>unsafe</script>';
    $mail = build_booking_email($r);
    foreach (['subject', 'html', 'text'] as $key) {
        eq(true, isset($mail[$key]) && $mail[$key] !== '');
    }
    eq(false, strpos($mail['html'], '<script>unsafe</script>') !== false);
    eq(true, strpos($mail['html'], '&lt;script&gt;unsafe&lt;/script&gt;') !== false);
    eq(true, strpos($mail['html'], 'Email Test &lt;guest&gt;') !== false);
    eq(true, strpos($mail['html'], reference_code((int) $r['id'])) !== false);
    eq(true, strpos($mail['text'], reference_code((int) $r['id'])) !== false);
    eq(true, strpos($mail['html'], money((float) $r['total'])) !== false);
    eq(true, strpos($mail['text'], money((float) $r['total'])) !== false);
    eq(true, stripos($mail['html'], 'confirmed') !== false);
});

test('verification and reset emails have distinct purpose labels, code and expiry', function () {
    $guest = ['name' => 'Ana <guest>', 'email' => 'ana@example.com'];
    $verify = build_code_email($guest, '123456', 'verify');
    $reset = build_code_email($guest, '654321', 'reset');
    eq(true, stripos($verify['html'], 'verify') !== false);
    eq(true, stripos($reset['html'], 'reset') !== false);
    eq(true, strpos($verify['html'], '123456') !== false);
    eq(true, strpos($reset['html'], '654321') !== false);
    eq(true, strpos($verify['text'], (string) CODE_MINUTES) !== false);
    eq(true, strpos($reset['text'], (string) CODE_MINUTES) !== false);
    eq(false, strpos($verify['html'], 'Ana <guest>') !== false);
});

test('booking links use the configured public base and never the request Host header', function () {
    $previous = getenv('LAGALAG_SITE_URL');
    $previousHost = $_SERVER['HTTP_HOST'] ?? null;
    putenv('LAGALAG_SITE_URL=https://bookings.example.com/resort');
    $_SERVER['HTTP_HOST'] = 'untrusted-host.invalid';
    try {
        $r = find_reservation($GLOBALS['mail_test_pending_id']);
        $mail = build_booking_email($r);
        $expected = 'https://bookings.example.com/resort/html/status.php?token=' . $r['token'];
        eq(true, strpos($mail['html'], $expected) !== false);
        eq(true, strpos($mail['text'], $expected) !== false);
        eq(false, strpos($mail['html'] . $mail['text'], 'untrusted-host.invalid') !== false);
    } finally {
        putenv($previous === false ? 'LAGALAG_SITE_URL' : 'LAGALAG_SITE_URL=' . $previous);
        if ($previousHost === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $previousHost;
    }
});

test('email links reject script schemes and local-only website addresses', function () {
    foreach (['javascript:alert(1)', 'http://localhost/lagalag', 'http://127.0.0.1:8090', '/relative/path'] as $url) {
        eq(null, normalize_trusted_site_url($url));
    }
});

test('delivery failure never reverses a successfully saved booking decision', function () use ($base, $today) {
    $new = create_reservation(['start_date' => '2027-04-10', 'end_date' => '2027-04-11'] + $base, $today);
    $id = (int) reservation_by_token($new['token'])['id'];
    @unlink(MAIL_OUTBOX);
    mkdir(MAIL_OUTBOX); // A directory cannot be opened as the demo delivery file.
    $errorLog = sys_get_temp_dir() . '/lagalag-mail-failure-' . getmypid() . '.log';
    $previousErrorLog = ini_set('error_log', $errorLog);
    try {
        eq(null, approve_reservation($id, ''));
        eq('confirmed', find_reservation($id)['status']);
        $other = create_reservation(['start_date' => '2027-05-10', 'end_date' => '2027-05-11'] + $base, $today);
        eq([], $other['errors']);
        $otherId = (int) reservation_by_token($other['token'])['id'];
        eq(null, decline_reservation($otherId, 'Unavailable.'));
        eq('declined', find_reservation($otherId)['status']);
    } finally {
        rmdir(MAIL_OUTBOX);
        ini_set('error_log', $previousErrorLog);
        @unlink($errorLog);
    }
});
