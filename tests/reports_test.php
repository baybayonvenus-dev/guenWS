<?php
declare(strict_types=1);

require __DIR__ . '/db_bootstrap.php';

$base = ['unit_id' => 1, 'adults' => 1, 'kids' => 0, 'guest_name' => '=HYPERLINK("x")', 'email' => 'r@example.com', 'phone' => '09123456789', 'notes' => ''];
create_reservation(['start_date' => '2026-12-10', 'end_date' => '2026-12-11'] + $base, '2026-11-29');
create_reservation(['start_date' => '2027-01-05', 'end_date' => '2027-01-06'] + $base, '2026-11-29');

test('12 months: 5 back, current, 6 ahead', function () {
    $m = monthly_counts('2026-12-05');
    eq(12, count($m));
    eq(['2026-07', '2027-06'], [$m[0]['month'], $m[11]['month']]);
    eq(['month' => '2026-12', 'pending' => 1, 'confirmed' => 0, 'declined' => 0], $m[5]);
    eq(['month' => '2027-01', 'pending' => 1, 'confirmed' => 0, 'declined' => 0], $m[6]);
    eq(['month' => '2026-08', 'pending' => 0, 'confirmed' => 0, 'declined' => 0], $m[1]);
});
test('export range', fn() => eq(1, count(export_reservations('2026-12-01', '2026-12-31'))));
test('export range inclusive end', fn() => eq(2, count(export_reservations('2026-12-01', '2027-01-05'))));
test('csv injection guarded', fn() => eq(["'=HYPERLINK(\"x\")", "'-5", "'+63 912", "'@cmd", 'Peña'],
    [csv_cell('=HYPERLINK("x")'), csv_cell('-5'), csv_cell('+63 912'), csv_cell('@cmd'), csv_cell('Peña')]));
