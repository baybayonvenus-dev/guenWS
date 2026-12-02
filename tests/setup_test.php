<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

test('seed has 5 units', fn() => eq(5, (int) db()->query('SELECT COUNT(*) FROM units')->fetchColumn()));
test('seed has 18 gallery photos (12 resort + 6 mood)', fn() => eq(18, (int) db()->query('SELECT COUNT(*) FROM gallery_photos')->fetchColumn()));
test('entrance fees seeded', fn() => eq(
    ['entrance_adult' => '50', 'entrance_kid' => '30'],
    array_column(db()->query('SELECT name, value FROM settings ORDER BY name')->fetchAll(), 'value', 'name')
));
test('no admin seeded', fn() => eq(0, (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn()));
test('utf8mb4 round trip', function () {
    db()->query("INSERT INTO messages (name, email, message) VALUES ('Peña 🌄', 'a@b.co', 'x')");
    eq('Peña 🌄', db()->query('SELECT name FROM messages ORDER BY id DESC LIMIT 1')->fetchColumn());
});
test('money format', fn() => eq('₱1,250.00', money(1250)));
