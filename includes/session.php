<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Keeps PHP sessions in the `sessions` table instead of local files.
 * On Vercel each request can run on a different server and files do not last, so file sessions would sign people out.
 * Data is base64-encoded because PostgreSQL text cannot hold the NUL bytes PHP's session format may contain.
 */
final class DbSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $row = db_one('SELECT data FROM sessions WHERE id = ?', 's', [$id]);
        return $row === null ? '' : (string) base64_decode($row['data']);
    }

    public function write(string $id, string $data): bool
    {
        $params = [base64_encode($data), time(), $id];
        if (db_run('UPDATE sessions SET data = ?, updated_at = ? WHERE id = ?', 'sis', $params)->rowCount() === 0) {
            try {
                db_run('INSERT INTO sessions (data, updated_at, id) VALUES (?, ?, ?)', 'sis', $params);
            } catch (PDOException $e) {
                if (!db_is_duplicate($e)) {
                    throw $e;
                }
                // A parallel request with the same session inserted the row first.
                db_run('UPDATE sessions SET data = ?, updated_at = ? WHERE id = ?', 'sis', $params);
            }
        }
        return true;
    }

    public function destroy(string $id): bool
    {
        db_run('DELETE FROM sessions WHERE id = ?', 's', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return db_run('DELETE FROM sessions WHERE updated_at < ?', 'i', [time() - $max_lifetime])->rowCount();
    }
}
