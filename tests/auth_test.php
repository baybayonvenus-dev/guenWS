<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

$now = '2026-11-29 10:00:00';
create_admin('owner', 'correct-horse', 'Resort Owner');

test('login ok', fn() => eq('owner', check_admin_login('owner', 'correct-horse', $now)['admin']['username']));
test('wrong password', fn() => eq(['error' => 'Wrong username or password.'], check_admin_login('owner', 'nope', $now)));
test('unknown user same message', fn() => eq(['error' => 'Wrong username or password.'], check_admin_login('nobody', 'x', $now)));
test('success resets failure count', function () use ($now) {
    check_admin_login('owner', 'correct-horse', $now);
    eq(0, (int) db_one("SELECT failed_attempts FROM admins WHERE username = 'owner'")['failed_attempts']);
});
test('5 failures lock 15 min', function () use ($now) {
    for ($i = 0; $i < 5; $i++) {
        check_admin_login('owner', 'bad', $now);
    }
    eq(['error' => 'Too many attempts. Try again in 15 minutes.'], check_admin_login('owner', 'correct-horse', $now));
    eq(['error' => 'Too many attempts. Try again in 5 minutes.'], check_admin_login('owner', 'correct-horse', '2026-11-29 10:10:30'));
    eq('owner', check_admin_login('owner', 'correct-horse', '2026-11-29 10:15:01')['admin']['username']);
});
test('short password rejected', function () {
    try {
        create_admin('x', 'short', 'X');
        eq('exception', 'none');
    } catch (InvalidArgumentException $e) {
        eq('Password must be at least 8 characters.', $e->getMessage());
    }
});
test('duplicate username rejected', function () {
    try {
        create_admin('owner', 'another-pass', 'Again');
        eq('exception', 'none');
    } catch (InvalidArgumentException $e) {
        eq('Username already exists.', $e->getMessage());
    }
});

// Settings page: change name, email (username) and password
test('update profile', function () {
    $id = (int) db_one("SELECT id FROM admins WHERE username = 'owner'")['id'];
    eq(null, update_admin_profile($id, 'Admin', 'owner@example.com'));
    eq(['Admin', 'owner@example.com'], array_values(db_one('SELECT display_name, username FROM admins WHERE id = ?', 'i', [$id])));
});
test('update profile validation', function () {
    $id = (int) db_one("SELECT id FROM admins WHERE username = 'owner@example.com'")['id'];
    eq('Name must be 2–100 characters.', update_admin_profile($id, 'A', 'owner@example.com'));
    eq('Enter a valid email address.', update_admin_profile($id, 'Admin', 'not-an-email'));
    create_admin('other@example.com', 'other-pass-123', 'Other');
    eq('That email is already used by another admin.', update_admin_profile($id, 'Admin', 'Other@Example.com'));
});
test('change password', function () {
    $id = (int) db_one("SELECT id FROM admins WHERE username = 'owner@example.com'")['id'];
    eq('Your current password is wrong.', change_admin_password($id, 'nope', 'brand-new-pass'));
    eq('Use at least 8 characters for the new password.', change_admin_password($id, 'correct-horse', 'short'));
    eq(null, change_admin_password($id, 'correct-horse', 'brand-new-pass'));
    eq('owner@example.com', check_admin_login('owner@example.com', 'brand-new-pass', '2026-11-29 12:00:00')['admin']['username']);
});
