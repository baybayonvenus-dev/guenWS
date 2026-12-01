<?php
declare(strict_types=1);

/**
 * Adds the notifications table if missing, reusing the exact definition from database/lagalag.sql.
 * Returns true only when the table is created.
 */
function upgrade_notifications_schema(PDO $db): bool
{
    if ($db->query("SHOW TABLES LIKE 'notifications'")->fetch() !== false) {
        return false;
    }

    $sql = file_get_contents(__DIR__ . '/lagalag.sql');
    if ($sql === false || preg_match('/CREATE TABLE notifications \(.*?\) ENGINE=InnoDB[^;]*;/s', $sql, $matches) !== 1) {
        throw new RuntimeException('Could not locate notifications schema definition in database/lagalag.sql.');
    }

    $createSql = $matches[0];
    try {
        $db->exec($createSql);
    } catch (PDOException $e) {
        // MySQL 8.0+ disallows CHECK constraints referencing columns used in ON DELETE CASCADE FKs (error 3823).
        if (($e->errorInfo[1] ?? null) === 3823) {
            $fallbackSql = preg_replace('/\s*\/\*M!100201\s*,.*?CONSTRAINT chk_notifications_recipient CHECK.*?\*\//s', '', $createSql);
            if (is_string($fallbackSql) && $fallbackSql !== $createSql) {
                $db->exec($fallbackSql);
                return true;
            }
        }
        throw $e;
    }

    return true;
}
