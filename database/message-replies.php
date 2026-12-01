<?php
declare(strict_types=1);

/**
 * Adds the message_replies table if missing, reusing the exact definition from database/lagalag.sql.
 * Returns true only when the table is created.
 */
function upgrade_message_replies_schema(mysqli $db): bool
{
    $exists = $db->query("SHOW TABLES LIKE 'message_replies'");
    if ($exists !== false && $exists->num_rows > 0) {
        return false;
    }

    $sql = file_get_contents(__DIR__ . '/lagalag.sql');
    if ($sql === false || preg_match('/CREATE TABLE message_replies \(.*?\) ENGINE=InnoDB[^;]*;/s', $sql, $matches) !== 1) {
        throw new RuntimeException('Could not locate message_replies schema definition in database/lagalag.sql.');
    }

    $db->query($matches[0]);
    return true;
}
