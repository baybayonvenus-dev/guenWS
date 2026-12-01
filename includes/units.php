<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/uploads.php';

function active_units(): array
{
    return db_all('SELECT * FROM units WHERE is_active = 1 ORDER BY sort_order, id');
}

function all_units(): array
{
    return db_all('SELECT * FROM units ORDER BY sort_order, id');
}

function find_unit(int $id): ?array
{
    return db_one('SELECT * FROM units WHERE id = ?', 'i', [$id]);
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
        $sort = (int) db_one('SELECT COALESCE(MAX(sort_order), 0) + 1 AS n FROM units')['n'];
        db_run('INSERT INTO units (name, type, rate, rate_basis, capacity, description, amenities, photo, is_active, sort_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'ssdsisssii',
            [$name, $type, $rate, $basis, $capacity, $description, $amenities, $photo, $active, $sort]);
        return (int) db()->lastInsertId();
    }
    db_run('UPDATE units SET name = ?, type = ?, rate = ?, rate_basis = ?, capacity = ?, description = ?,
        amenities = ?, photo = ?, is_active = ? WHERE id = ?', 'ssdsisssii',
        [$name, $type, $rate, $basis, $capacity, $description, $amenities, $photo, $active, $id]);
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
    $db->beginTransaction();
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
        if ($stmt->rowCount() !== 1) {
            $db->rollback();
            return $linkedMessage;
        }

        $db->commit();
    } catch (PDOException $e) {
        $db->rollback();
        // Foreign key still in use: MySQL errors 1217/1451, PostgreSQL SQLSTATE 23503.
        if (in_array($e->errorInfo[1] ?? null, [1217, 1451], true) || $e->getCode() === '23503') {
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
    $rows = db_all("SELECT name, value FROM settings WHERE name IN ('entrance_adult', 'entrance_kid')");
    $map = array_column($rows, 'value', 'name');
    return ['entrance_adult' => (float) ($map['entrance_adult'] ?? 0), 'entrance_kid' => (float) ($map['entrance_kid'] ?? 0)];
}

function save_entrance_fees(float $adult, float $kid): void
{
    foreach (['entrance_adult' => $adult, 'entrance_kid' => $kid] as $name => $value) {
        $text = (string) round($value, 2);
        // Update, or insert when the row is missing (MySQL REPLACE and PostgreSQL upserts differ, so neither is used).
        if (db_run('UPDATE settings SET value = ? WHERE name = ?', 'ss', [$text, $name])->rowCount() === 0) {
            db_run('INSERT INTO settings (name, value) VALUES (?, ?)', 'ss', [$name, $text]);
        }
    }
}
