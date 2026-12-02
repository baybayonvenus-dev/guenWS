<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/booking.php';
require_once __DIR__ . '/units.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/notifications.php';

const RESERVATIONS_PER_PAGE = 20;

// Pending rows get the id of a confirmed stay that overlaps them on the same unit.
const CONFLICT_ID_SQL = "CASE WHEN r.status = 'pending' THEN (SELECT c.id FROM reservations c
    WHERE c.unit_id = r.unit_id AND c.status = 'confirmed' AND c.start_date < r.end_date AND r.start_date < c.end_date
    ORDER BY c.id LIMIT 1) END";

function confirmed_ranges(int $unitId, string $today): array
{
    return db_all("SELECT id, start_date, end_date FROM reservations
        WHERE unit_id = ? AND status = 'confirmed' AND end_date > ? ORDER BY start_date", 'is', [$unitId, $today]);
}

function confirmed_conflict(int $unitId, string $start, string $end): ?array
{
    return db_one("SELECT id, start_date, end_date FROM reservations
        WHERE unit_id = ? AND status = 'confirmed' AND start_date < ? AND ? < end_date ORDER BY start_date LIMIT 1",
        'iss', [$unitId, $end, $start]);
}

/** @return array{errors: array<string,string>, token: ?string} */
function create_reservation(array $in, string $today): array
{
    $unit = find_unit((int) ($in['unit_id'] ?? 0));
    if ($unit === null) {
        return ['errors' => ['unit' => 'Pick an accommodation.'], 'token' => null];
    }
    $start = (string) ($in['start_date'] ?? '');
    $end = (string) ($in['end_date'] ?? '');
    $adults = (int) ($in['adults'] ?? 0);
    $kids = (int) ($in['kids'] ?? 0);

    $errors = booking_errors($unit, $start, $end, $adults, $kids, $today) + guest_errors($in);
    if (!isset($errors['start']) && !isset($errors['end'])) {
        $conflict = confirmed_conflict((int) $unit['id'], $start, $end);
        if ($conflict !== null) {
            $errors['start'] = 'Booked from ' . date('M j', strtotime($conflict['start_date'])) . ' to '
                . date('M j', strtotime($conflict['end_date'])) . '. Pick other dates.';
        }
    }
    if ($errors !== []) {
        return ['errors' => $errors, 'token' => null];
    }

    $quote = booking_quote($unit, $start, $end, $adults, $kids, entrance_fees());
    $token = bin2hex(random_bytes(16));
    $unitId = (int) $unit['id'];
    $name = trim((string) $in['guest_name']);
    $email = trim((string) $in['email']);
    $phone = trim((string) $in['phone']);
    $notes = trim((string) ($in['notes'] ?? ''));
    $notes = $notes === '' ? null : $notes;
    $guestId = isset($in['guest_id']) ? (int) $in['guest_id'] : null;
    db_run('INSERT INTO reservations (token, unit_id, guest_id, guest_name, email, phone, start_date, end_date, adults, kids, notes,
            unit_total, entrance_total, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        'siisssssiisddd',
        [$token, $unitId, $guestId, $name, $email, $phone, $start, $end, $adults, $kids, $notes,
            $quote['unit_total'], $quote['entrance_total'], $quote['total']]);
    notify_reservation_status((int) db()->lastInsertId());
    return ['errors' => [], 'token' => $token];
}

/** Sends a persisted reservation status email and records the in-app notification without throwing or altering the saved booking state. */
function notify_reservation_status(int $id): void
{
    try {
        $reservation = find_reservation($id);
        if ($reservation === null) {
            error_log('Lagalag booking notification skipped: reservation ' . $id . ' not found.');
            return;
        }
        if (!send_booking_email($reservation)) {
            error_log('Lagalag booking notification failed for ' . reference_code($id) . ' (' . ($reservation['status'] ?? 'unknown') . ').');
        }
    } catch (Throwable $e) {
        error_log('Lagalag booking notification error for reservation ' . $id . ': ' . $e->getMessage());
    }
    notify_booking_event($id);
}

function reservation_by_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }
    return db_one('SELECT r.*, u.name AS unit_name, u.type AS unit_type, u.photo AS unit_photo FROM reservations r
        JOIN units u ON u.id = r.unit_id WHERE r.token = ?', 's', [$token]);
}

function find_reservation(int $id): ?array
{
    return db_one('SELECT r.*, u.name AS unit_name, u.type AS unit_type, u.photo AS unit_photo, u.capacity AS unit_capacity, ' . CONFLICT_ID_SQL . ' AS conflict_id
        FROM reservations r JOIN units u ON u.id = r.unit_id WHERE r.id = ?', 'i', [$id]);
}

function approve_reservation(int $id, string $note): ?string
{
    $db = db();
    $db->beginTransaction();
    try {
        $row = db_one('SELECT id, unit_id, start_date, end_date, status FROM reservations WHERE id = ? FOR UPDATE', 'i', [$id]);
        if ($row === null) {
            $db->rollback();
            return 'Reservation not found.';
        }
        if ($row['status'] !== 'pending') {
            $db->rollback();
            return 'Only pending requests can be approved.';
        }
        // Locking the unit row serializes approvals for the same unit.
        db_one('SELECT id FROM units WHERE id = ? FOR UPDATE', 'i', [(int) $row['unit_id']]);
        $conflict = confirmed_conflict((int) $row['unit_id'], $row['start_date'], $row['end_date']);
        if ($conflict !== null) {
            $db->rollback();
            return 'Conflicts with confirmed ' . reference_code((int) $conflict['id']) . '. Decline this request.';
        }
        $note = trim($note) === '' ? null : trim($note);
        db_run("UPDATE reservations SET status = 'confirmed', decided_at = ?, admin_note = ? WHERE id = ?", 'ssi', [date('Y-m-d H:i:s'), $note, $id]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    notify_reservation_status($id);
    return null;
}

function decline_reservation(int $id, string $note): ?string
{
    $note = trim($note) === '' ? null : trim($note);
    $stmt = db_run("UPDATE reservations SET status = 'declined', decided_at = ?, admin_note = ?
        WHERE id = ? AND status = 'pending'", 'ssi', [date('Y-m-d H:i:s'), $note, $id]);
    if ($stmt->rowCount() === 1) {
        notify_reservation_status($id);
        return null;
    }
    return db_one('SELECT id FROM reservations WHERE id = ?', 'i', [$id]) === null
        ? 'Reservation not found.'
        : 'Only pending requests can be declined.';
}

/** Permanently deletes declined reservations (one id, or all when $id is 0) and their notifications. Returns how many were deleted. */
function delete_declined_reservations(int $id = 0): int
{
    $rows = $id > 0
        ? db_all("SELECT id FROM reservations WHERE id = ? AND status = 'declined'", 'i', [$id])
        : db_all("SELECT id FROM reservations WHERE status = 'declined'");
    $db = db();
    $db->beginTransaction();
    try {
        foreach ($rows as $row) {
            db_run('DELETE FROM notifications WHERE event_key LIKE ?', 's', ['booking:' . (int) $row['id'] . ':%']);
            db_run("DELETE FROM reservations WHERE id = ? AND status = 'declined'", 'i', [(int) $row['id']]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    return count($rows);
}

/**
 * @param array{q?:string,status?:string,from?:string,to?:string} $f
 * @return array{rows: array, total: int}
 */
function search_reservations(array $f, int $page): array
{
    $where = [];
    $types = '';
    $params = [];
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        if (preg_match('/^LMR-?(\d+)$/i', $q, $m)) {
            $where[] = 'r.id = ?';
            $types .= 'i';
            $params[] = (int) $m[1];
        } else {
            $where[] = '(LOWER(r.guest_name) LIKE LOWER(?) OR LOWER(r.email) LIKE LOWER(?))'; // case-insensitive on MySQL and PostgreSQL
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $types .= 'ss';
            array_push($params, $like, $like);
        }
    }
    $status = (string) ($f['status'] ?? '');
    if (in_array($status, ['pending', 'confirmed', 'declined'], true)) {
        $where[] = 'r.status = ?';
        $types .= 's';
        $params[] = $status;
    }
    // Date filter keeps stays that overlap [from, to].
    $from = (string) ($f['from'] ?? '');
    if (parse_date($from) !== null) {
        $where[] = 'r.end_date > ?';
        $types .= 's';
        $params[] = $from;
    }
    $to = (string) ($f['to'] ?? '');
    if (parse_date($to) !== null) {
        $where[] = 'r.start_date <= ?';
        $types .= 's';
        $params[] = $to;
    }
    $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

    $total = (int) db_one("SELECT COUNT(*) AS n FROM reservations r $whereSql", $types, $params)['n'];
    $offset = (max(1, $page) - 1) * RESERVATIONS_PER_PAGE;
    $rows = db_all('SELECT r.*, u.name AS unit_name, u.type AS unit_type, u.photo AS unit_photo, ' . CONFLICT_ID_SQL . " AS conflict_id
        FROM reservations r JOIN units u ON u.id = r.unit_id $whereSql ORDER BY r.id DESC LIMIT ? OFFSET ?",
        $types . 'ii', array_merge($params, [RESERVATIONS_PER_PAGE, $offset]));
    return ['rows' => $rows, 'total' => $total];
}

/** @return array{pending:int, unread:int, arrivals:int} */
function dashboard_stats(string $today): array
{
    $weekEnd = date('Y-m-d', strtotime($today . ' +7 days'));
    $row = db_one("SELECT
        (SELECT COUNT(*) FROM reservations WHERE status = 'pending') AS pending,
        (SELECT COUNT(*) FROM messages WHERE is_read = 0) AS unread,
        (SELECT COUNT(*) FROM reservations WHERE status = 'confirmed' AND start_date >= ? AND start_date < ?) AS arrivals",
        'ss', [$today, $weekEnd]);
    return ['pending' => (int) $row['pending'], 'unread' => (int) $row['unread'], 'arrivals' => (int) $row['arrivals']];
}

function latest_pending(int $limit): array
{
    return db_all("SELECT r.*, u.name AS unit_name, u.type AS unit_type FROM reservations r JOIN units u ON u.id = r.unit_id
        WHERE r.status = 'pending' ORDER BY r.id DESC LIMIT ?", 'i', [$limit]);
}

function upcoming_arrivals(string $today, int $days): array
{
    $until = date('Y-m-d', strtotime($today . " +{$days} days"));
    return db_all("SELECT r.*, u.name AS unit_name, u.type AS unit_type FROM reservations r JOIN units u ON u.id = r.unit_id
        WHERE r.status = 'confirmed' AND r.start_date >= ? AND r.start_date < ? ORDER BY r.start_date", 'ss', [$today, $until]);
}
