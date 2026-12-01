<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/uploads.php';

function active_units(): array
{
    return db()->query('SELECT * FROM units WHERE is_active = 1 ORDER BY sort_order, id')->fetch_all(MYSQLI_ASSOC);
}

function all_units(): array
{
    return db()->query('SELECT * FROM units ORDER BY sort_order, id')->fetch_all(MYSQLI_ASSOC);
}

function find_unit(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM units WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

/** @return array<string,string> */
function unit_errors(array $f): array
{
    $errors = [];
    $name = trim((string) ($f['name'] ?? ''));
    $type = (string) ($f['type'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
        $errors['name'] = 'Name must be 2–80 characters.';
    }
    if (!in_array($type, ['room', 'cottage'], true)) {
        $errors['type'] = 'Pick room or cottage.';
    }
    $rate = filter_var($f['rate'] ?? '', FILTER_VALIDATE_FLOAT);
    if ($rate === false || $rate <= 0 || $rate > 100000) {
        $errors['rate'] = 'Rate must be between ₱1 and ₱100,000.';
    }
    $expectedBasis = $type === 'cottage' ? 'day' : 'night';
    if (($f['rate_basis'] ?? '') !== $expectedBasis) {
        $errors['rate_basis'] = 'Rooms are priced per night, cottages per day.';
    }
    $capacity = filter_var($f['capacity'] ?? '', FILTER_VALIDATE_INT);
    if ($capacity === false || $capacity < 1 || $capacity > 50) {
        $errors['capacity'] = 'Capacity must be 1–50 guests.';
    }
    return $errors;
}

function save_unit(array $f, ?int $id): int
{
    $name = trim((string) $f['name']);
    $type = (string) $f['type'];
    $rate = (float) $f['rate'];
    $basis = (string) $f['rate_basis'];
    $capacity = (int) $f['capacity'];
    $description = trim((string) ($f['description'] ?? ''));
    $amenities = trim((string) ($f['amenities'] ?? ''));
    $photo = isset($f['photo']) && $f['photo'] !== '' ? (string) $f['photo'] : null;
    $active = empty($f['is_active']) ? 0 : 1;

    if ($id === null) {
        $sort = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM units')->fetch_row()[0];
        $stmt = db()->prepare('INSERT INTO units (name, type, rate, rate_basis, capacity, description, amenities, photo, is_active, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('ssdsisssii', $name, $type, $rate, $basis, $capacity, $description, $amenities, $photo, $active, $sort);
        $stmt->execute();
        return db()->insert_id;
    }
    $stmt = db()->prepare('UPDATE units SET name = ?, type = ?, rate = ?, rate_basis = ?, capacity = ?, description = ?,
        amenities = ?, photo = ?, is_active = ? WHERE id = ?');
    $stmt->bind_param('ssdsisssii', $name, $type, $rate, $basis, $capacity, $description, $amenities, $photo, $active, $id);
    $stmt->execute();
    return $id;
}

/**
 * Deletes an unused accommodation and removes its uploaded photo after commit.
 * Returns null on success, or an error message if missing or linked to reservations.
 */
function delete_unit(int $id): ?string
{
    if ($id <= 0) {
        return 'Accommodation not found.';
    }

    $linkedMessage = 'This accommodation has booking history and cannot be deleted. You can hide it instead by editing it and unchecking "Show to guests and accept bookings".';

    $db = db();
    $db->begin_transaction();
    $photo = null;
    try {
        $unit = db_one('SELECT id, photo FROM units WHERE id = ? FOR UPDATE', 'i', [$id]);
        if ($unit === null) {
            $db->rollback();
            return 'Accommodation not found.';
        }
        $photo = $unit['photo'] !== null ? (string) $unit['photo'] : null;

        $stmt = db_run(
            'DELETE FROM units WHERE id = ? AND NOT EXISTS (SELECT 1 FROM reservations WHERE unit_id = ?)',
            'ii',
            [$id, $id]
        );
        if ($stmt->affected_rows !== 1) {
            $db->rollback();
            return $linkedMessage;
        }

        $db->commit();
    } catch (mysqli_sql_exception $e) {
        $db->rollback();
        if (in_array((int) $e->getCode(), [1217, 1451], true)) {
            return $linkedMessage;
        }
        throw $e;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }

    delete_uploaded_file($photo);
    return null;
}

/** @return array{entrance_adult:float, entrance_kid:float} */
function entrance_fees(): array
{
    $rows = db()->query("SELECT name, value FROM settings WHERE name IN ('entrance_adult', 'entrance_kid')")->fetch_all(MYSQLI_ASSOC);
    $map = array_column($rows, 'value', 'name');
    return ['entrance_adult' => (float) ($map['entrance_adult'] ?? 0), 'entrance_kid' => (float) ($map['entrance_kid'] ?? 0)];
}

function save_entrance_fees(float $adult, float $kid): void
{
    $stmt = db()->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)');
    foreach (['entrance_adult' => $adult, 'entrance_kid' => $kid] as $name => $value) {
        $text = (string) round($value, 2);
        $stmt->bind_param('ss', $name, $text);
        $stmt->execute();
    }
}
