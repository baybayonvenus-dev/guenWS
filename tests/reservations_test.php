<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

$today = '2026-11-29';
$base = ['unit_id' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'adults' => 2, 'kids' => 1,
    'guest_name' => 'Peña 🌄 <b>', 'email' => 'g@example.com', 'phone' => '09123456789', 'notes' => ''];

test('create stores pending with server price', function () use ($base, $today) {
    $r = create_reservation($base, $today);
    eq([], $r['errors']);
    eq(32, strlen($r['token']));
    $row = reservation_by_token($r['token']);
    eq(['pending', '1130.00', 'Peña 🌄 <b>'], [$row['status'], $row['total'], $row['guest_name']]);
});
test('unknown token', fn() => eq(null, reservation_by_token(str_repeat('0', 32))));
test('pending does not block; approve blocks overlap', function () use ($base, $today) {
    $a = create_reservation($base, $today);
    $b = create_reservation(['start_date' => '2026-12-11', 'end_date' => '2026-12-13'] + $base, $today);
    eq([], $b['errors']);
    $idA = reservation_by_token($a['token'])['id'];
    $idB = reservation_by_token($b['token'])['id'];
    eq(null, approve_reservation((int) $idA, ''));
    eq($idA, find_reservation((int) $idB)['conflict_id']);
    eq('Conflicts with confirmed ' . reference_code((int) $idA) . '. Decline this request.', approve_reservation((int) $idB, ''));
    eq(['start'], array_keys(create_reservation(['start_date' => '2026-12-11', 'end_date' => '2026-12-12'] + $base, $today)['errors']));
});
test('approve twice / approve declined', function () use ($base, $today) {
    $id = (int) reservation_by_token(create_reservation(['start_date' => '2026-12-20', 'end_date' => '2026-12-21'] + $base, $today)['token'])['id'];
    eq(null, approve_reservation($id, ''));
    eq('Only pending requests can be approved.', approve_reservation($id, ''));
    $id2 = (int) reservation_by_token(create_reservation(['start_date' => '2026-12-24', 'end_date' => '2026-12-25'] + $base, $today)['token'])['id'];
    eq(null, decline_reservation($id2, 'Fully booked for holidays'));
    eq('Only pending requests can be approved.', approve_reservation($id2, ''));
    eq('Only pending requests can be declined.', decline_reservation($id2, ''));
    eq('Fully booked for holidays', find_reservation($id2)['admin_note']);
});
test('inactive unit rejected', function () use ($base, $today) {
    save_unit(['is_active' => 0] + find_unit(2), 2);
    eq(['unit'], array_keys(create_reservation(['unit_id' => 2] + $base, $today)['errors']));
    eq(4, count(active_units()));
});
test('unknown unit rejected', fn() => eq(['unit'], array_keys(create_reservation(['unit_id' => 999] + $base, $today)['errors'])));
test('search by reference and status', function () {
    eq(1, search_reservations(['q' => 'LMR-0001', 'status' => '', 'from' => '', 'to' => ''], 1)['total']);
    eq(2, search_reservations(['q' => '', 'status' => 'confirmed', 'from' => '', 'to' => ''], 1)['total']);
    eq(1, search_reservations(['q' => '', 'status' => '', 'from' => '2026-12-24', 'to' => '2026-12-31'], 1)['total']);
});
test('confirmed ranges for calendar', fn() => eq(2, count(confirmed_ranges(1, '2026-11-29'))));
test('dashboard stats', fn() => eq(['pending' => 2, 'unread' => 0, 'arrivals' => 0], dashboard_stats('2026-11-29')));
test('arrivals within 7 days', fn() => eq(1, dashboard_stats('2026-12-05')['arrivals']));
test('unit_errors', fn() => eq(['rate_basis'], array_keys(unit_errors(['name' => 'Room 9', 'type' => 'room', 'rate' => '500', 'rate_basis' => 'day', 'capacity' => '4']))));
test('fees round trip', function () {
    save_entrance_fees(60, 35);
    eq(['entrance_adult' => 60.0, 'entrance_kid' => 35.0], entrance_fees());
});
test('delete declined only', function () use ($base, $today) {
    $mk = fn(string $d1, string $d2) => (int) reservation_by_token(create_reservation(['start_date' => $d1, 'end_date' => $d2] + $base, $today)['token'])['id'];
    $pending = $mk('2027-01-05', '2027-01-06');
    $a = $mk('2027-01-07', '2027-01-08');
    $b = $mk('2027-01-09', '2027-01-10');
    decline_reservation($a, '');
    decline_reservation($b, '');
    eq(0, delete_declined_reservations($pending));
    eq(1, delete_declined_reservations($a));
    eq([null, 0], [find_reservation($a), (int) db_one("SELECT COUNT(*) AS n FROM notifications WHERE event_key LIKE 'booking:{$a}:%'")['n']]);
    delete_declined_reservations();
    eq([null, 'pending', 0], [find_reservation($b), find_reservation($pending)['status'], (int) db_one("SELECT COUNT(*) AS n FROM reservations WHERE status = 'declined'")['n']]);
});
