<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila'); // the resort's local time decides what "today" is

/**
 * One PDO connection per request.
 * - DATABASE_URL set (Vercel): Supabase PostgreSQL, postgresql://user:password@host:port/postgres[?sslmode=...].
 * - Otherwise: XAMPP's MySQL. Tests define LAGALAG_DB = 'lagalag_test' before including this file.
 * The SQL in this app runs on both. Times come from PHP (date()) instead of NOW(), so both databases agree.
 */
function db(): PDO
{
    static $connection = null;
    if ($connection === null) {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        $url = (string) getenv('DATABASE_URL');
        if ($url !== '') {
            // Split by hand, not parse_url: the password may contain @ / # and is used exactly as typed.
            if (!preg_match('#^postgres(?:ql)?://([^:/]+):(.*)@([^@/:]+):(\d+)/([^?\s]+)(?:\?(\S*))?$#', $url, $p)) {
                throw new RuntimeException('DATABASE_URL must look like postgresql://user:password@host:port/database');
            }
            parse_str($p[6] ?? '', $query);
            $sslmode = preg_replace('/[^a-z-]/', '', (string) ($query['sslmode'] ?? 'require'));
            $connection = new PDO("pgsql:host={$p[3]};port={$p[4]};dbname={$p[5]};sslmode={$sslmode}", $p[1], $p[2], $options);
        } else {
            $name = defined('LAGALAG_DB') ? LAGALAG_DB : 'lagalag';
            // Native prepares return real ints like PostgreSQL; FOUND_ROWS makes rowCount() count matched rows like PostgreSQL.
            $connection = new PDO("mysql:host=localhost;dbname={$name};charset=utf8mb4", 'root', '',
                $options + [PDO::ATTR_EMULATE_PREPARES => false, PDO::MYSQL_ATTR_FOUND_ROWS => true]);
        }
    }
    return $connection;
}

/** Runs a prepared statement. $types uses the old bind_param letters: i = integer, anything else is sent as text. */
function db_run(string $sql, string $types = '', array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach (array_values($params) as $i => $value) {
        $stmt->bindValue($i + 1, $value, ($types[$i] ?? 's') === 'i' && $value !== null ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt;
}

function db_all(string $sql, string $types = '', array $params = []): array
{
    return db_run($sql, $types, $params)->fetchAll();
}

function db_one(string $sql, string $types = '', array $params = []): ?array
{
    $row = db_run($sql, $types, $params)->fetch();
    return $row === false ? null : $row;
}

/** True for a unique-key violation: MySQL error 1062 or PostgreSQL SQLSTATE 23505. */
function db_is_duplicate(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? null) === 1062 || $e->getCode() === '23505';
}
