<?php
declare(strict_types=1);

// Fresh lagalag_test database for each DB test file.
const LAGALAG_DB = 'lagalag_test';
// Booking events can send transactional mail. Every database test must stay offline.
if (!defined('MAIL_OUTBOX')) {
    define('MAIL_OUTBOX', sys_get_temp_dir() . '/lagalag-test-outbox-' . getmypid() . '.log');
}
register_shutdown_function(static function (): void {
    if (is_file(MAIL_OUTBOX)) {
        @unlink(MAIL_OUTBOX);
    }
});
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../database/install.php';
foreach (glob(__DIR__ . '/../includes/*.php') as $file) {
    if (basename($file) !== 'public_header.php') {
        require_once $file;
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$server = new mysqli('localhost', 'root', '');
$server->query('DROP DATABASE IF EXISTS lagalag_test');
install_database($server, 'lagalag_test');
$server->close();
