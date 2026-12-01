<?php
declare(strict_types=1);

// Booker accounts, following the lharaws flow: sign up, prove the email with a 6-digit code, then sign in with a password.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';

const CODE_MINUTES = 10;
const CODE_MAX_TRIES = 5;
const CODE_RESEND_SECONDS = 60;
const GUEST_MAX_LOGIN_FAILS = 5;
const GUEST_LOCK_MINUTES = 15;

/** @return array<string,string> */
function register_errors(array $in): array
{
    $errors = [];
    $name = trim((string) ($in['name'] ?? ''));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $phone = trim((string) ($in['phone'] ?? ''));
    $password = (string) ($in['password'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Enter your full name.';
    }
    if ($email === '' || strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!preg_match('/^[0-9 +\-()]{7,20}$/', $phone)) {
        $errors['phone'] = 'Enter a valid phone number.';
    }
    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters for the password.';
    } elseif ($password !== (string) ($in['password_confirm'] ?? '')) {
        $errors['password_confirm'] = 'The passwords do not match.';
    }
    return $errors;
}

/** a***@gmail.com */
function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($local, 0, 1) . str_repeat('*', max(2, min(6, mb_strlen($local) - 1))) . '@' . $domain;
}

function find_guest(int $id): ?array
{
    return db_one('SELECT * FROM guests WHERE id = ?', 'i', [$id]);
}

function find_guest_by_email(string $email): ?array
{
    return db_one('SELECT * FROM guests WHERE email = ?', 's', [strtolower(trim($email))]);
}

/**
 * Creates the account, or refreshes an unverified one: whoever proves the inbox with the code owns it.
 * @return array{id: ?int, error: ?string}
 */
function save_unverified_guest(array $in): array
{
    $email = strtolower(trim((string) $in['email']));
    $existing = find_guest_by_email($email);
    if ($existing !== null && $existing['email_verified_at'] !== null) {
        return ['id' => null, 'error' => 'This email already has an account. Sign in instead.'];
    }
    $name = trim((string) $in['name']);
    $phone = trim((string) $in['phone']);
    $hash = password_hash((string) $in['password'], PASSWORD_DEFAULT);
    if ($existing !== null) {
        db_run('UPDATE guests SET name = ?, phone = ?, password_hash = ? WHERE id = ?', 'sssi', [$name, $phone, $hash, (int) $existing['id']]);
        return ['id' => (int) $existing['id'], 'error' => null];
    }
    db_run('INSERT INTO guests (name, email, phone, password_hash) VALUES (?, ?, ?, ?)', 'ssss', [$name, $email, $phone, $hash]);
    return ['id' => (int) db()->lastInsertId(), 'error' => null];
}

/** Stores a fresh 6-digit code (hashed) and returns it so it can be emailed. */
function issue_code(int $guestId, string $purpose): string
{
    $code = (string) random_int(100000, 999999);
    db_run('UPDATE guests SET otp_hash = ?, otp_purpose = ?, otp_expires_at = ?, otp_sent_at = ?, otp_attempts = 0 WHERE id = ?', 'ssssi',
        [password_hash($code, PASSWORD_DEFAULT), $purpose, date('Y-m-d H:i:s', time() + CODE_MINUTES * 60), date('Y-m-d H:i:s'), $guestId]);
    return $code;
}

/** '' when the code is right (and marks the email verified), otherwise the message to show. */
function check_code(int $guestId, string $code, string $purpose): string
{
    $row = db_one('SELECT otp_hash, otp_purpose, otp_expires_at, otp_attempts FROM guests WHERE id = ?', 'i', [$guestId]);
    if ($row === null || $row['otp_hash'] === null || $row['otp_purpose'] !== $purpose) {
        return 'Send a new code first.';
    }
    if ($row['otp_expires_at'] === null || strtotime($row['otp_expires_at']) <= time()) {
        return 'This code expired. Send a new one.';
    }
    if ((int) $row['otp_attempts'] >= CODE_MAX_TRIES) {
        return 'Too many wrong tries. Send a new code.';
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['otp_hash'])) {
        db_run('UPDATE guests SET otp_attempts = otp_attempts + 1 WHERE id = ?', 'i', [$guestId]);
        return 'Wrong code. Check your email and try again.';
    }
    db_run('UPDATE guests SET otp_hash = NULL, otp_purpose = NULL, otp_expires_at = NULL, otp_attempts = 0,
        email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', 'si', [date('Y-m-d H:i:s'), $guestId]);
    return '';
}

/** Seconds until another code may be sent. */
function code_wait(int $guestId): int
{
    $row = db_one('SELECT otp_sent_at FROM guests WHERE id = ? AND otp_sent_at IS NOT NULL', 'i', [$guestId]);
    return $row === null ? 0 : max(0, CODE_RESEND_SECONDS - (time() - strtotime($row['otp_sent_at'])));
}

/** @return array{guest?: array, unverified?: array, error?: string} */
function guest_login(string $email, string $password): array
{
    $db = db();
    $db->beginTransaction();
    try {
        $wrong = ['error' => 'Wrong email or password.'];
        $guest = db_one('SELECT * FROM guests WHERE email = ? FOR UPDATE', 's', [strtolower(trim($email))]);
        $lockLeft = $guest !== null && $guest['locked_until'] !== null ? strtotime($guest['locked_until']) - time() : 0;
        if ($guest === null) {
            password_verify($password, '$2y$10$llMY2MT5o0YLW7VCo/3oJ.bLjwHQ6eEr/LsuvMvnShPyJAJ/qz27q'); // dummy hash: same timing
            $result = $wrong;
        } elseif ($lockLeft > 0) {
            $result = ['error' => 'Too many attempts. Try again in ' . max(1, (int) ceil($lockLeft / 60)) . ' minutes.'];
        } elseif (!password_verify($password, $guest['password_hash'])) {
            if ((int) $guest['failed_attempts'] + 1 >= GUEST_MAX_LOGIN_FAILS) {
                db_run('UPDATE guests SET failed_attempts = 0, locked_until = ? WHERE id = ?', 'si',
                    [date('Y-m-d H:i:s', time() + GUEST_LOCK_MINUTES * 60), (int) $guest['id']]);
            } else {
                db_run('UPDATE guests SET failed_attempts = failed_attempts + 1 WHERE id = ?', 'i', [(int) $guest['id']]);
            }
            $result = $wrong;
        } else {
            db_run('UPDATE guests SET failed_attempts = 0, locked_until = NULL WHERE id = ?', 'i', [(int) $guest['id']]);
            // The email code is needed once, to prove the address. After that: password only.
            $result = $guest['email_verified_at'] !== null ? ['guest' => $guest] : ['unverified' => $guest];
        }
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function set_guest_password(int $guestId, string $password): void
{
    db_run('UPDATE guests SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?', 'si',
        [password_hash($password, PASSWORD_DEFAULT), $guestId]);
}

// ---------- Session helpers used by the pages ----------

function current_guest(): ?array
{
    start_session();
    $id = (int) ($_SESSION['guest_id'] ?? 0);
    return $id > 0 ? find_guest($id) : null;
}

function login_guest(int $guestId): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION['guest_id'] = $guestId;
    unset($_SESSION['pending_code']);
}

/** Only our own pages in html/ may be a "next" target, never another site. */
function safe_next(string $next, string $fallback): string
{
    return preg_match('/^[a-z0-9_-]+\.php(\?[a-z0-9_=&%.-]*)?$/i', $next) ? $next : $fallback;
}

function require_guest(string $next): array
{
    $guest = current_guest();
    if ($guest === null) {
        flash('error', 'Sign in or create an account to continue.');
        redirect('login.php?next=' . rawurlencode($next));
    }
    return $guest;
}

/** Sends a code (unless one went out under a minute ago) and moves to the code page. */
function start_code_flow(array $guest, string $purpose, string $next): void
{
    start_session();
    $_SESSION['pending_code'] = ['guest_id' => (int) $guest['id'], 'purpose' => $purpose, 'next' => $next];
    $where = $purpose === 'reset' ? 'reset.php' : 'verify.php';
    if (code_wait((int) $guest['id']) > 0) {
        flash('success', 'Use the code we just sent to ' . mask_email($guest['email']) . '.');
    } elseif (send_code_email($guest, issue_code((int) $guest['id'], $purpose), $purpose)) {
        flash('success', mail_is_configured()
            ? 'We sent a 6-digit code to ' . mask_email($guest['email']) . '.'
            : 'Demo mode: email is not set up yet, so the code was saved to storage/mail-outbox.log.');
    } else {
        flash('error', 'We could not send the email. Tap "Send new code" to try again.');
    }
    redirect($where);
}

function guest_reservations(int $guestId): array
{
    return db_all('SELECT r.*, u.name AS unit_name, u.type AS unit_type, u.photo AS unit_photo FROM reservations r
        JOIN units u ON u.id = r.unit_id WHERE r.guest_id = ? ORDER BY r.start_date DESC, r.id DESC', 'i', [$guestId]);
}
