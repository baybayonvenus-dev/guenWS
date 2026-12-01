<?php
declare(strict_types=1);

define('MAIL_OUTBOX', sys_get_temp_dir() . '/lagalag-test-outbox.log');
require __DIR__ . '/db_bootstrap.php';
@unlink(MAIL_OUTBOX);

$ana = ['name' => 'Ana Peña', 'email' => 'Ana@Example.com', 'phone' => '09171234567', 'password' => 'mountain-air', 'password_confirm' => 'mountain-air'];

test('register ok', fn() => eq([], register_errors($ana)));
test('register bad fields', fn() => eq(['name', 'email', 'phone', 'password'],
    array_keys(register_errors(['name' => 'A', 'email' => 'x', 'phone' => '1', 'password' => 'short', 'password_confirm' => 'short']))));
test('register confirm mismatch', fn() => eq(['password_confirm'], array_keys(register_errors(['password_confirm' => 'other'] + $ana))));
test('mask email', fn() => eq(['a**@example.com', 'p******@gmail.com'], [mask_email('ana@example.com'), mask_email('pachocoguen@gmail.com')]));

test('save unverified guest lowercases email', function () use ($ana) {
    $r = save_unverified_guest($ana);
    eq(null, $r['error']);
    eq('ana@example.com', find_guest((int) $r['id'])['email']);
});
test('re-register unverified updates same row', function () use ($ana) {
    $first = find_guest_by_email('ana@example.com');
    $again = save_unverified_guest(['name' => 'Ana P.'] + $ana);
    eq((int) $first['id'], (int) $again['id']);
    eq('Ana P.', find_guest((int) $again['id'])['name']);
});

test('code: wrong, right, then verified', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    $code = issue_code($id, 'verify');
    eq(1, preg_match('/^\d{6}$/', $code));
    eq('Wrong code. Check your email and try again.', check_code($id, $code === '000000' ? '111111' : '000000', 'verify'));
    eq('', check_code($id, $code, 'verify'));
    eq(true, find_guest($id)['email_verified_at'] !== null);
    eq('Send a new code first.', check_code($id, $code, 'verify')); // a code works once
});
test('verified email cannot register again', fn() => eq('This email already has an account. Sign in instead.', save_unverified_guest($ana)['error']));
test('code for another purpose rejected', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    $code = issue_code($id, 'reset');
    eq('Send a new code first.', check_code($id, $code, 'verify'));
});
test('expired code', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    $code = issue_code($id, 'reset');
    db_run('UPDATE guests SET otp_expires_at = ? WHERE id = ?', 'si', [date('Y-m-d H:i:s', time() - 60), $id]);
    eq('This code expired. Send a new one.', check_code($id, $code, 'reset'));
});
test('five wrong tries locks the code', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    $code = issue_code($id, 'reset');
    for ($i = 0; $i < 5; $i++) {
        check_code($id, '12345' . ($i % 10), 'reset');
    }
    eq('Too many wrong tries. Send a new code.', check_code($id, $code, 'reset'));
});
test('resend wait', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    issue_code($id, 'reset');
    eq(true, code_wait($id) > 55);
    db_run('UPDATE guests SET otp_sent_at = ? WHERE id = ?', 'si', [date('Y-m-d H:i:s', time() - 120), $id]);
    eq(0, code_wait($id));
});

test('login checks', function () {
    eq(['error' => 'Wrong email or password.'], guest_login('ana@example.com', 'nope'));
    eq('ana@example.com', guest_login('ANA@example.com ', 'mountain-air')['guest']['email']);
    save_unverified_guest(['email' => 'ben@example.com', 'name' => 'Ben'] + ['phone' => '09171234567', 'password' => 'mountain-air', 'password_confirm' => 'mountain-air']);
    eq('ben@example.com', guest_login('ben@example.com', 'mountain-air')['unverified']['email']);
});
test('login lockout after 5 wrong passwords', function () {
    for ($i = 0; $i < 5; $i++) {
        guest_login('ana@example.com', 'bad-guess');
    }
    eq(1, preg_match('/^Too many attempts\. Try again in \d+ minutes\.$/', guest_login('ana@example.com', 'mountain-air')['error'] ?? ''));
    db()->query("UPDATE guests SET locked_until = NULL, failed_attempts = 0");
});
test('reset password', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    set_guest_password($id, 'new-pass-123');
    eq(true, isset(guest_login('ana@example.com', 'new-pass-123')['guest']));
});

test('send code email writes outbox when mail is not set up', function () {
    $guest = find_guest_by_email('ana@example.com');
    eq(true, send_code_email($guest, '123456', 'verify'));
    $log = (string) file_get_contents(MAIL_OUTBOX);
    eq(true, strpos($log, 'ana@example.com') !== false && strpos($log, '123456') !== false);
});

test('reservation links to guest and lists in my bookings', function () {
    $id = (int) find_guest_by_email('ana@example.com')['id'];
    $r = create_reservation(['unit_id' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-11', 'adults' => 1, 'kids' => 0,
        'guest_name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '09171234567', 'notes' => '', 'guest_id' => $id], '2026-11-29');
    eq([], $r['errors']);
    $mine = guest_reservations($id);
    eq([1, 'Wooden Room 1'], [count($mine), $mine[0]['unit_name']]);
    eq([], guest_reservations($id + 99));
});
@unlink(MAIL_OUTBOX);
