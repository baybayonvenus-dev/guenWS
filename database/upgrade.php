<?php
declare(strict_types=1);

// Brings an existing lagalag database up to date (safe to run any number of times; start.bat runs it on every start).
// Usage: C:\xampp\php\php.exe database\upgrade.php
if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', 'root', '', 'lagalag');
$db->set_charset('utf8mb4');

require_once __DIR__ . '/message-replies.php';
require_once __DIR__ . '/notifications.php';

$hasTable = static fn(string $t): bool => $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($t) . "'")->num_rows > 0;
$hasColumn = static fn(string $t, string $c): bool => $db->query("SHOW COLUMNS FROM `$t` LIKE '" . $db->real_escape_string($c) . "'")->num_rows > 0;

$changes = 0;
if (!$hasTable('guests')) {
    // Same definition as database/lagalag.sql.
    $sql = (string) file_get_contents(__DIR__ . '/lagalag.sql');
    preg_match('/CREATE TABLE guests \(.*?\) ENGINE=InnoDB[^;]*;/s', $sql, $m);
    $db->query($m[0]);
    $changes++;
}
if (!$hasColumn('reservations', 'guest_id')) {
    $db->query('ALTER TABLE reservations ADD COLUMN guest_id INT UNSIGNED NULL AFTER unit_id,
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
