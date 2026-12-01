<?php
declare(strict_types=1);

// Numbers for the admin dashboard: revenue, tonight's occupancy and the next-days availability board.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/units.php';

/** Total of confirmed stays that start in the month of $today. */
function month_revenue(string $today): float
{
    $first = substr($today, 0, 7) . '-01';
    $row = db_one("SELECT COALESCE(SUM(total), 0) AS total FROM reservations
        WHERE status = 'confirmed' AND start_date >= ? AND start_date < ?", 'ss', [$first, date('Y-m-d', strtotime($first . ' +1 month'))]);
    return round((float) $row['total'], 2);
}

/** @return array{booked:int, total:int} active units with a confirmed stay covering the night of $today */
function tonight_occupancy(string $today): array
{
    $row = db_one("SELECT
        (SELECT COUNT(DISTINCT r.unit_id) FROM reservations r JOIN units u ON u.id = r.unit_id
            WHERE u.is_active = 1 AND r.status = 'confirmed' AND r.start_date <= ? AND r.end_date > ?) AS booked,
        (SELECT COUNT(*) FROM units WHERE is_active = 1) AS total", 'ss', [$today, $today]);
    return ['booked' => (int) $row['booked'], 'total' => (int) $row['total']];
}

/**
 * One row per active unit with a cell per night: 'confirmed', 'pending' or null (free). Confirmed wins over pending.
 * @return array<int, array{unit: array, cells: array<string, ?string>}>
 */
function availability_board(string $from, int $days): array
{
    $to = date('Y-m-d', strtotime($from . " +{$days} days"));
    $stays = db_all("SELECT unit_id, start_date, end_date, status FROM reservations
        WHERE status IN ('pending', 'confirmed') AND start_date < ? AND end_date > ?", 'ss', [$to, $from]);
    $dates = [];
    for ($i = 0; $i < $days; $i++) {
        $dates[] = date('Y-m-d', strtotime($from . " +{$i} days"));
    }
    $board = [];
    foreach (active_units() as $unit) {
        $cells = array_fill_keys($dates, null);
        foreach ($stays as $s) {
            if ((int) $s['unit_id'] !== (int) $unit['id']) {
                continue;
            }
            foreach ($dates as $d) {
                if ($d >= $s['start_date'] && $d < $s['end_date'] && $cells[$d] !== 'confirmed') {
                    $cells[$d] = $s['status'];
                }
            }
        }
        $board[] = ['unit' => $unit, 'cells' => $cells];
    }
    return $board;
}
