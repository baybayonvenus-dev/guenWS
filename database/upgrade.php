<?php
declare(strict_types=1);

// Brings an existing lagalag database up to date (safe to run any number of times; start.bat runs it on every start).
// Usage: C:\xampp\php\php.exe database\upgrade.php
if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}
putenv('DATABASE_URL'); // always the local XAMPP MySQL; Supabase is set up from database/supabase.sql
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/message-replies.php';
require_once __DIR__ . '/notifications.php';
$db = db();

$hasTable = static fn(string $t): bool => $db->query('SHOW TABLES LIKE ' . $db->quote($t))->fetch() !== false;
$hasColumn = static fn(string $t, string $c): bool => $db->query("SHOW COLUMNS FROM `$t` LIKE " . $db->quote($c))->fetch() !== false;

$changes = 0;
$sql = (string) file_get_contents(__DIR__ . '/lagalag.sql');
foreach (['guests', 'sessions'] as $table) {
    if (!$hasTable($table)) {
        // Same definition as database/lagalag.sql.
        preg_match("/CREATE TABLE $table \\(.*?\\) ENGINE=InnoDB[^;]*;/s", $sql, $m);
        $db->exec($m[0]);
        $changes++;
    }
}
if (!$hasColumn('reservations', 'guest_id')) {
    $db->exec('ALTER TABLE reservations ADD COLUMN guest_id INT UNSIGNED NULL AFTER unit_id,
        ADD CONSTRAINT fk_reservations_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL');
    $changes++;
}
if (upgrade_message_replies_schema($db)) {
    $changes++;
}
if (upgrade_notifications_schema($db)) {
    $changes++;
}
echo $changes === 0 ? "Database is up to date.\n" : "Database upgraded ({$changes} change(s)).\n";
