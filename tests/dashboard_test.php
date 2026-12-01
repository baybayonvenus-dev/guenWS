<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

$base = ['adults' => 2, 'kids' => 0, 'guest_name' => 'Ana', 'email' => 'a@example.com', 'phone' => '09171234567', 'notes' => ''];
$today = '2026-12-01';
// Room 1: confirmed Dec 1-3 (₱1,100). Room 2: pending Dec 2-3. Cottage A: confirmed Dec 20 (₱300). Room 1: confirmed Jan 5 (next month).
$a = create_reservation(['unit_id' => 1, 'start_date' => '2026-12-01', 'end_date' => '2026-12-03'] + $base, '2026-11-29');
create_reservation(['unit_id' => 2, 'start_date' => '2026-12-02', 'end_date' => '2026-12-03'] + $base, '2026-11-29');
$c = create_reservation(['unit_id' => 3, 'start_date' => '2026-12-20', 'end_date' => '2026-12-21'] + $base, '2026-11-29');
$d = create_reservation(['unit_id' => 1, 'start_date' => '2027-01-05', 'end_date' => '2027-01-06'] + $base, '2026-11-29');
foreach ([$a, $c, $d] as $r) {
    approve_reservation((int) reservation_by_token($r['token'])['id'], '');
}

test('month revenue counts confirmed stays starting this month', fn() => eq(1400.0, month_revenue($today)));
test('tonight occupancy', fn() => eq(['booked' => 1, 'total' => 5], tonight_occupancy($today)));
test('tonight occupancy after checkout day', fn() => eq(['booked' => 0, 'total' => 5], tonight_occupancy('2026-12-03')));
test('availability board', function () use ($today) {
    $board = availability_board($today, 3);
    eq(5, count($board));
    eq(['2026-12-01', '2026-12-02', '2026-12-03'], array_keys($board[0]['cells']));
    eq(['confirmed', 'confirmed', null], array_values($board[0]['cells'])); // Room 1, checkout Dec 3 is free
    eq([null, 'pending', null], array_values($board[1]['cells']));         // Room 2
    eq('Wooden Room 1', $board[0]['unit']['name']);
});
test('confirmed beats pending on the same night', function () use ($base, $today) {
    create_reservation(['unit_id' => 1, 'start_date' => '2026-12-02', 'end_date' => '2026-12-03'] + $base, '2026-11-29');
    eq('confirmed', availability_board($today, 3)[0]['cells']['2026-12-02']);
});
