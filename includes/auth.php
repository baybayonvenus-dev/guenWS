<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_MINUTES = 15;

function create_admin(string $username, string $password, string $displayName): int
{
    if (strlen($password) < 8) {
        throw new InvalidArgumentException('Password must be at least 8 characters.');
    }
    if (db_one('SELECT id FROM admins WHERE username = ?', 's', [$username]) !== null) {
        throw new InvalidArgumentException('Username already exists.');
    }
    db_run('INSERT INTO admins (username, password_hash, display_name) VALUES (?, ?, ?)', 'sss',
        [$username, password_hash($password, PASSWORD_DEFAULT), $displayName]);
    return (int) db()->lastInsertId();
}

/**
 * Checks a login and updates the failure counter. The admin row is locked (FOR UPDATE) for the whole check,
 * so parallel wrong guesses are each counted.
 * @return array{admin?: array, error?: string}
 */
function check_admin_login(string $username, string $password, string $now): array
{
    $db = db();
    $db->beginTransaction();
    try {
        $result = admin_login_attempt($username, $password, strtotime($now));
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

/** One login attempt; runs inside check_admin_login()'s transaction. */
function admin_login_attempt(string $username, string $password, int $nowTs): array
{
    $wrong = ['error' => 'Wrong username or password.'];
    $admin = db_one('SELECT * FROM admins WHERE username = ? FOR UPDATE', 's', [$username]);
    if ($admin === null) {
        password_verify($password, '$2y$10$llMY2MT5o0YLW7VCo/3oJ.bLjwHQ6eEr/LsuvMvnShPyJAJ/qz27q'); // dummy hash: same timing as a real check
        return $wrong;
    }
    if ($admin['locked_until'] !== null && strtotime($admin['locked_until']) > $nowTs) {
        $minutes = (int) ceil((strtotime($admin['locked_until']) - $nowTs) / 60);
        return ['error' => "Too many attempts. Try again in {$minutes} minutes."];
    }
    if (!password_verify($password, $admin['password_hash'])) {
        $failed = (int) $admin['failed_attempts'] + 1;
        if ($failed >= LOGIN_MAX_ATTEMPTS) {
            $until = date('Y-m-d H:i:s', $nowTs + LOGIN_LOCK_MINUTES * 60);
            db_run('UPDATE admins SET failed_attempts = 0, locked_until = ? WHERE id = ?', 'si', [$until, (int) $admin['id']]);
        } else {
            db_run('UPDATE admins SET failed_attempts = ? WHERE id = ?', 'ii', [$failed, (int) $admin['id']]);
        }
        return $wrong;
    }
    db_run('UPDATE admins SET failed_attempts = 0, locked_until = NULL WHERE id = ?', 'i', [(int) $admin['id']]);
    return ['admin' => $admin];
}

/** Returns the signed-in admin row, or redirects to the login page. */
function require_admin(): array
{
    start_session();
    $id = (int) ($_SESSION['admin_id'] ?? 0);
    $admin = $id > 0 ? db_one('SELECT id, username, display_name FROM admins WHERE id = ?', 'i', [$id]) : null;
    if ($admin === null) {
        redirect('login.php');
    }
    return $admin;
}

/** Settings page: change the admin's display name and sign-in email. Returns an error message or null. */
function update_admin_profile(int $adminId, string $displayName, string $username): ?string
{
    $displayName = trim($displayName);
    $username = strtolower(trim($username));
    if (mb_strlen($displayName) < 2 || mb_strlen($displayName) > 100) {
        return 'Name must be 2–100 characters.';
    }
    if (strlen($username) > 50 || filter_var($username, FILTER_VALIDATE_EMAIL) === false) {
        return 'Enter a valid email address.';
    }
    if (db_one('SELECT id FROM admins WHERE username = ? AND id <> ?', 'si', [$username, $adminId]) !== null) {
        return 'That email is already used by another admin.';
    }
    db_run('UPDATE admins SET display_name = ?, username = ? WHERE id = ?', 'ssi', [$displayName, $username, $adminId]);
    return null;
}

/** Settings page: needs the current password before setting a new one. Returns an error message or null. */
function change_admin_password(int $adminId, string $current, string $new): ?string
{
    $row = db_one('SELECT password_hash FROM admins WHERE id = ?', 'i', [$adminId]);
    if ($row === null || !password_verify($current, $row['password_hash'])) {
        return 'Your current password is wrong.';
    }
    if (strlen($new) < 8) {
        return 'Use at least 8 characters for the new password.';
    }
    db_run('UPDATE admins SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?', 'si',
        [password_hash($new, PASSWORD_DEFAULT), $adminId]);
    return null;
}
