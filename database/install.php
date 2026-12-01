<?php
declare(strict_types=1);

// Creates a database and loads lagalag.sql into it.
function install_database(mysqli $server, string $name): void
{
    $server->query('CREATE DATABASE `' . $server->real_escape_string($name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $server->select_db($name);
    $server->set_charset('utf8mb4');
    $server->multi_query((string) file_get_contents(__DIR__ . '/lagalag.sql'));
    do {
        if ($result = $server->store_result()) {
            $result->free();
        }
    } while ($server->more_results() && $server->next_result());
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $server = new mysqli('localhost', 'root', '');
    if ($server->query("SHOW DATABASES LIKE 'lagalag'")->num_rows > 0) {
        fwrite(STDERR, "Database lagalag already exists. Drop it in phpMyAdmin first if you want a fresh install.\n");
        exit(1);
    }
    install_database($server, 'lagalag');
    echo "Installed database lagalag.\n";
}
