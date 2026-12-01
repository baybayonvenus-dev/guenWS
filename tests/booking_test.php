<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../includes/booking.php';

$room = ['type' => 'room', 'capacity' => 4, 'is_active' => 1, 'rate' => '500.00'];
$cot = ['type' => 'cottage', 'capacity' => 10, 'is_active' => 1, 'rate' => '200.00'];
$fees = ['entrance_adult' => 50.0, 'entrance_kid' => 30.0];
$today = '2026-11-29';

test('2 nights', fn() => eq(2, stay_days('2026-12-10', '2026-12-12')));
test('turnover day does not overlap', fn() => eq(false, ranges_overlap('2026-12-10', '2026-12-12', '2026-12-12', '2026-12-14')));
test('inside overlaps', fn() => eq(true, ranges_overlap('2026-12-10', '2026-12-15', '2026-12-11', '2026-12-12')));
test('identical overlaps', fn() => eq(true, ranges_overlap('2026-12-10', '2026-12-12', '2026-12-10', '2026-12-12')));
test('quote room', fn() => eq(
    ['days' => 2, 'unit_total' => 1000.0, 'entrance_total' => 130.0, 'total' => 1130.0],
    booking_quote($room, '2026-12-10', '2026-12-12', 2, 1, $fees)
));
test('valid room has no errors', fn() => eq([], booking_errors($room, '2026-12-10', '2026-12-12', 2, 1, $today)));
test('past start', fn() => eq(['start'], array_keys(booking_errors($room, '2026-11-28', '2026-11-30', 1, 0, $today))));
test('over 365 days', fn() => eq(['start'], array_keys(booking_errors($room, '2027-11-30', '2027-12-01', 1, 0, $today))));
test('end before start', fn() => eq(['end'], array_keys(booking_errors($room, '2026-12-12', '2026-12-10', 1, 0, $today))));
test('malformed dates', fn() => eq(['start', 'end'], array_keys(booking_errors($room, '2026-13-45', '', 1, 0, $today))));
test('cottage must be one day', fn() => eq(['end'], array_keys(booking_errors($cot, '2026-12-10', '2026-12-13', 2, 0, $today))));
test('over capacity', fn() => eq(['guests'], array_keys(booking_errors($room, '2026-12-10', '2026-12-11', 4, 1, $today))));
test('zero adults', fn() => eq(['guests'], array_keys(booking_errors($room, '2026-12-10', '2026-12-11', 0, 2, $today))));
test('inactive unit', fn() => eq(['unit'], array_keys(booking_errors(['is_active' => 0] + $room, '2026-12-10', '2026-12-11', 1, 0, $today))));
test('guest ok', fn() => eq([], guest_errors(['guest_name' => 'Peña 🌄', 'email' => 'a@b.co', 'phone' => '+63 912 345 6789', 'notes' => ''])));
test('guest bad', fn() => eq(['guest_name', 'email', 'phone'], array_keys(guest_errors(['guest_name' => 'A', 'email' => 'x', 'phone' => '12', 'notes' => '']))));
test('Dec 2026 calendar', function () {
    $w = calendar_weeks('2026-12', [['start_date' => '2026-12-10', 'end_date' => '2026-12-12']]);
    eq(5, count($w));
    eq(null, $w[0][0]);
    eq('2026-12-01', $w[0][2]['date']); // Dec 1 2026 is a Tuesday
    eq([true, true, false], [$w[1][4]['booked'], $w[1][5]['booked'], $w[1][6]['booked']]); // 10, 11 booked; 12 free
});
test('reference', fn() => eq('LMR-0007', reference_code(7)));

// Final review fixes
test('NUL byte date rejected', fn() => eq(null, parse_date("2026-12-10\0")));
test('loose date format rejected', fn() => eq(null, parse_date('2026-1-5')));
test('stay over 30 nights', fn() => eq(['end'], array_keys(booking_errors($room, '2026-12-10', '2027-01-10', 1, 0, $today))));
test('stay of 30 nights ok', fn() => eq([], booking_errors($room, '2026-12-10', '2027-01-09', 1, 0, $today)));
test('far-future end rejected', fn() => eq(['end'], array_keys(booking_errors($room, '2026-12-10', '9999-12-31', 1, 0, $today))));
test('draft signature tracks price and choice', function () {
    $draft = ['unit_id' => 1, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'adults' => 2, 'kids' => 1,
        'guest_name' => 'Ana', 'email' => 'a@b.co', 'phone' => '09123456789', 'notes' => ''];
    $q1 = ['days' => 2, 'unit_total' => 1000.0, 'entrance_total' => 130.0, 'total' => 1130.0];
    $q2 = ['total' => 1230.0] + $q1;
    eq(64, strlen(draft_signature($draft, $q1)));
    eq(draft_signature($draft, $q1), draft_signature($draft, $q1));
    eq(false, draft_signature($draft, $q1) === draft_signature($draft, $q2));
    eq(false, draft_signature(['unit_id' => 2] + $draft, $q1) === draft_signature($draft, $q1));
});
test('valid_month', fn() => eq([true, false, false, false], [valid_month('2026-12'), valid_month('2026-13'), valid_month('2027-00'), valid_month('abc')]));
