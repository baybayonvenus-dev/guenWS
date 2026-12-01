<?php
declare(strict_types=1);

// Usage: C:\xampp\php\php.exe database\create-admin.php <username> <password> [display name]
require __DIR__ . '/../includes/auth.php';

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}
if ($argc < 3) {
    fwrite(STDERR, "Usage: php database/create-admin.php <username> <password> [display name]\n");
    exit(1);
}
try {
    create_admin($argv[1], $argv[2], $argv[3] ?? 'Resort Admin');
    echo "Admin {$argv[1]} created.\n";
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
