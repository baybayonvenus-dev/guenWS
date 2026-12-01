<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila'); // the resort's local time decides what "today" is

// XAMPP defaults. Tests define LAGALAG_DB = 'lagalag_test' before including this file.
function db(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $connection = new mysqli('localhost', 'root', '', defined('LAGALAG_DB') ? LAGALAG_DB : 'lagalag');
        $connection->set_charset('utf8mb4');
    }
    return $connection;
}

/** Runs a prepared statement. $types uses bind_param letters (s, i, d). */
function db_run(string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

function db_all(string $sql, string $types = '', array $params = []): array
{
    return db_run($sql, $types, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
}

function db_one(string $sql, string $types = '', array $params = []): ?array
{
    return db_run($sql, $types, $params)->get_result()->fetch_assoc();
}
