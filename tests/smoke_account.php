<?php
declare(strict_types=1);

// Used by tests/smoke.sh: creates the verified smoke@example.com account (or deletes it with "cleanup").
require __DIR__ . '/../includes/accounts.php';

if (($argv[1] ?? '') === 'cleanup') {
    db()->query("DELETE FROM reservations WHERE email = 'smoke@example.com'");
    db()->query("DELETE FROM guests WHERE email = 'smoke@example.com'");
    exit(0);
}
if (find_guest_by_email('smoke@example.com') === null) {
    $r = save_unverified_guest(['name' => 'Smoke Test', 'email' => 'smoke@example.com', 'phone' => '09123456789',
        'password' => 'smoke-pass-123', 'password_confirm' => 'smoke-pass-123']);
    db()->query('UPDATE guests SET email_verified_at = NOW() WHERE id = ' . (int) $r['id']);
}
