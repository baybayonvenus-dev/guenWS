<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Reservation counts per stay month: 5 months back, the month of $today, and 6 months ahead, oldest first.
 * Looking ahead matters because guests book future stays.
 * @return array<int, array{month:string, pending:int, confirmed:int, declined:int}>
 */
function monthly_counts(string $today): array
{
    $current = new DateTimeImmutable(substr($today, 0, 7) . '-01');
    $first = $current->modify('-5 months');
    $last = $current->modify('+6 months');
    // SUBSTR of the date as text gives YYYY-MM on both MySQL and PostgreSQL.
    $rows = db_all("SELECT SUBSTR(CAST(start_date AS CHAR(10)), 1, 7) AS month, status, COUNT(*) AS n FROM reservations
        WHERE start_date >= ? AND start_date < ? GROUP BY month, status", 'ss',
        [$first->format('Y-m-d'), $last->modify('+1 month')->format('Y-m-d')]);
    $months = [];
    for ($m = $first; $m <= $last; $m = $m->modify('+1 month')) {
        $key = $m->format('Y-m');
        $months[$key] = ['month' => $key, 'pending' => 0, 'confirmed' => 0, 'declined' => 0];
    }
    foreach ($rows as $row) {
        $months[$row['month']][$row['status']] = (int) $row['n'];
    }
    return array_values($months);
}

/** Reservations whose stay starts between $from and $to (both inclusive). */
function export_reservations(string $from, string $to): array
{
    return db_all('SELECT r.*, u.name AS unit_name FROM reservations r JOIN units u ON u.id = r.unit_id
        WHERE r.start_date BETWEEN ? AND ? ORDER BY r.start_date, r.id', 'ss', [$from, $to]);
}

/** Stops spreadsheet apps from running a cell as a formula. */
function csv_cell(string $v): string
{
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
}
