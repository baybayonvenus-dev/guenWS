<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking.php';
require_once __DIR__ . '/../includes/reports.php';

require_admin();
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
if (parse_date($from) === null || parse_date($to) === null || $from > $to) {
    flash('error', 'Pick a valid date range for the export.');
    redirect('reports.php');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="lagalag-bookings-' . $from . '-to-' . $to . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8 (ñ) correctly
fputcsv($out, ['Reference', 'Status', 'Unit', 'Guest', 'Email', 'Phone', 'Check-in', 'Check-out', 'Adults', 'Kids',
    'Unit total', 'Entrance total', 'Total', 'Requested at']);
foreach (export_reservations($from, $to) as $r) {
    fputcsv($out, array_map('csv_cell', [reference_code((int) $r['id']), $r['status'], $r['unit_name'], $r['guest_name'],
        $r['email'], $r['phone'], $r['start_date'], $r['end_date'], (string) $r['adults'], (string) $r['kids'],
        $r['unit_total'], $r['entrance_total'], $r['total'], $r['created_at']]));
}
fclose($out);
