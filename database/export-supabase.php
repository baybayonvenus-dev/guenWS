<?php
declare(strict_types=1);

// Copies every row of the XAMPP lagalag database into database/saved/supabase-data.sql as PostgreSQL statements.
// Run database/supabase.sql in Supabase first, then run the output file in the Supabase SQL Editor.
// The output file REPLACES all data in the Supabase tables (truncate first), so it can be run again after a new export.
// Usage: C:\xampp\php\php.exe database\export-supabase.php
if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}
require __DIR__ . '/../includes/db.php';

// Parents before children, so every foreign key already has its row.
$tables = ['admins', 'units', 'settings', 'guests', 'reservations', 'messages', 'message_replies', 'notifications', 'gallery_photos'];
// Standard SQL string: only the single quote needs escaping (PostgreSQL treats backslashes literally here).
$literal = static fn($value): string => $value === null ? 'null' : "'" . str_replace("'", "''", (string) $value) . "'";

$sql = '-- Lagalag data exported from MySQL on ' . date('Y-m-d H:i') . ". Holds guest names, emails and password hashes: keep it private.\n"
    . "begin;\nset timezone to 'Asia/Manila';\ntruncate " . implode(', ', $tables) . " restart identity cascade;\n";
$total = 0;
foreach ($tables as $table) {
    $result = db()->query("SELECT * FROM `$table` ORDER BY 1");
    $columns = implode(', ', array_column($result->fetch_fields(), 'name'));
    foreach ($result->fetch_all(MYSQLI_NUM) as $row) {
        $sql .= "insert into $table ($columns) values (" . implode(', ', array_map($literal, $row)) . ");\n";
        $total++;
    }
    if ($table !== 'settings') {
        // Rows keep their MySQL ids, so move each id counter past the highest one.
        $sql .= "select setval(pg_get_serial_sequence('$table', 'id'), coalesce(max(id), 1), max(id) is not null) from $table;\n";
    }
}
$sql .= "commit;\n";

$file = __DIR__ . '/saved/supabase-data.sql';
if (!is_dir(dirname($file))) {
    mkdir(dirname($file));
}
file_put_contents($file, $sql);
echo "Wrote {$total} rows to database/saved/supabase-data.sql\n";
