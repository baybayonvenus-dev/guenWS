<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

test('an unused accommodation can be deleted without touching seeded images', function () {
    $id = save_unit(['name' => 'Disposable unit', 'type' => 'room', 'rate' => '650', 'rate_basis' => 'night',
        'capacity' => '2', 'description' => 'Test', 'amenities' => '', 'is_active' => 1, 'photo' => 'images/cottage4.webp'], null);
    eq(null, delete_unit($id));
    eq(null, find_unit($id));
    eq(true, is_file(__DIR__ . '/../images/cottage4.webp'));
});

test('deleting an unused unit removes only its owned uploaded photo', function () {
    $photo = 'uploads/units/' . bin2hex(random_bytes(16)) . '.png';
    $absolute = __DIR__ . '/../' . $photo;
    file_put_contents($absolute, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aT1sAAAAASUVORK5CYII='));
    try {
        $id = save_unit(['name' => 'Disposable photo unit', 'type' => 'cottage', 'rate' => '250', 'rate_basis' => 'day',
            'capacity' => '5', 'description' => 'Test', 'amenities' => '', 'is_active' => 1, 'photo' => $photo], null);
        eq(null, delete_unit($id));
        eq(null, find_unit($id));
        eq(false, is_file($absolute));
    } finally {
        if (is_file($absolute)) unlink($absolute);
    }
});

test('deletion refuses accommodations with any booking history', function () {
    $booking = create_reservation(['unit_id' => 1, 'start_date' => '2027-06-10', 'end_date' => '2027-06-11',
        'adults' => 1, 'kids' => 0, 'guest_name' => 'Delete Guard Test', 'email' => 'delete-test@example.com',
        'phone' => '09123456789', 'notes' => ''], '2026-11-29');
    eq([], $booking['errors']);
    $r = reservation_by_token($booking['token']);
    foreach (['pending', 'confirmed', 'declined'] as $status) {
        db_run('UPDATE reservations SET status = ? WHERE id = ?', 'si', [$status, (int) $r['id']]);
        eq(true, is_string(delete_unit(1)));
        eq(true, find_unit(1) !== null);
        eq(true, find_reservation((int) $r['id']) !== null);
    }
});

test('deleting an unknown unit returns an error without changing inventory', function () {
    $before = count(all_units());
    eq(true, is_string(delete_unit(999999)));
    eq($before, count(all_units()));
});
