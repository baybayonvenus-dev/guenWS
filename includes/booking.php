<?php
declare(strict_types=1);

// Pure booking rules: no DB access, no clock. Dates are Y-m-d strings; end dates are exclusive.

const MAX_DAYS_AHEAD = 365;
const MAX_STAY_NIGHTS = 30;

function parse_date(string $s): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return null; // also keeps NUL bytes away from createFromFormat(), which throws on them
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($d !== false && $d->format('Y-m-d') === $s) ? $d : null;
}

function stay_days(string $start, string $end): int
{
    return (int) parse_date($start)->diff(parse_date($end))->format('%r%a');
}

function ranges_overlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
{
    return $aStart < $bEnd && $bStart < $aEnd;
}

/** @return array<string,string> field => message, in the order unit, start, end, guests */
function booking_errors(array $unit, string $start, string $end, int $adults, int $kids, string $today): array
{
    $errors = [];
    if (empty($unit['is_active'])) {
        $errors['unit'] = 'This accommodation is not available for booking.';
    }

    $startDate = parse_date($start);
    $endDate = parse_date($end);
    $todayDate = parse_date($today);
    if ($startDate === null) {
        $errors['start'] = 'Pick a valid date.';
    } elseif ($startDate < $todayDate) {
        $errors['start'] = 'The date cannot be in the past.';
    } elseif ($startDate > $todayDate->modify('+' . MAX_DAYS_AHEAD . ' days')) {
        $errors['start'] = 'Bookings open up to one year ahead.';
    }

    if ($endDate === null) {
        $errors['end'] = 'Pick a valid check-out date.';
    } elseif ($startDate !== null) {
        if ($endDate <= $startDate) {
            $errors['end'] = 'Check-out must be after check-in.';
        } elseif (($unit['type'] ?? '') === 'cottage' && stay_days($start, $end) !== 1) {
            $errors['end'] = 'Cottages are booked for one day at a time.';
        } elseif (stay_days($start, $end) > MAX_STAY_NIGHTS) {
            $errors['end'] = 'Stays can be up to ' . MAX_STAY_NIGHTS . ' nights.';
        }
    }

    if ($adults < 1 || $kids < 0) {
        $errors['guests'] = 'At least one adult is required.';
    } elseif ($adults + $kids > (int) ($unit['capacity'] ?? 0)) {
        $errors['guests'] = 'This accommodation fits up to ' . (int) ($unit['capacity'] ?? 0) . ' guests.';
    }
    return $errors;
}

/** @return array<string,string> */
function guest_errors(array $in): array
{
    $errors = [];
    $name = trim((string) ($in['guest_name'] ?? ''));
    $email = trim((string) ($in['email'] ?? ''));
    $phone = trim((string) ($in['phone'] ?? ''));
    $notes = trim((string) ($in['notes'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['guest_name'] = 'Enter your full name (2–100 characters).';
    }
    if ($email === '' || mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!preg_match('/^[0-9 +\-()]{7,20}$/', $phone)) {
        $errors['phone'] = 'Enter a valid phone number.';
    }
    if (mb_strlen($notes) > 500) {
        $errors['notes'] = 'Notes can be up to 500 characters.';
    }
    return $errors;
}

/** @return array{days:int, unit_total:float, entrance_total:float, total:float} */
function booking_quote(array $unit, string $start, string $end, int $adults, int $kids, array $fees): array
{
    $days = stay_days($start, $end);
    $unitTotal = round((float) $unit['rate'] * $days, 2);
    $entranceTotal = round($adults * (float) $fees['entrance_adult'] + $kids * (float) $fees['entrance_kid'], 2);
    return [
        'days' => $days,
        'unit_total' => $unitTotal,
        'entrance_total' => $entranceTotal,
        'total' => round($unitTotal + $entranceTotal, 2),
    ];
}

/**
 * Month grid, Sunday first. Each cell is null (padding) or ['date', 'day', 'booked'].
 * @param array<int,array{start_date:string,end_date:string}> $ranges
 */
function calendar_weeks(string $month, array $ranges): array
{
    $first = parse_date($month . '-01');
    $daysInMonth = (int) $first->format('t');
    $cells = array_fill(0, (int) $first->format('w'), null);
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $date = $first->format('Y-m-') . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
        $booked = false;
        foreach ($ranges as $r) {
            if ($date >= $r['start_date'] && $date < $r['end_date']) {
                $booked = true;
                break;
            }
        }
        $cells[] = ['date' => $date, 'day' => $day, 'booked' => $booked];
    }
    while (count($cells) % 7 !== 0) {
        $cells[] = null;
    }
    return array_chunk($cells, 7);
}

function reference_code(int $id): string
{
    return 'LMR-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

/** True for a real YYYY-MM month such as 2026-12. */
function valid_month(string $month): bool
{
    return preg_match('/^\d{4}-\d{2}$/', $month) === 1 && parse_date($month . '-01') !== null;
}

/**
 * Fingerprint of what the guest saw on the Review step (choice, details and price).
 * The submit is refused when it no longer matches, e.g. another tab changed the draft or a rate changed.
 */
function draft_signature(array $draft, array $quote): string
{
    $keys = ['unit_id', 'start_date', 'end_date', 'adults', 'kids', 'guest_name', 'email', 'phone', 'notes'];
    $parts = [];
    foreach ($keys as $key) {
        $parts[$key] = (string) ($draft[$key] ?? '');
    }
    $parts['total'] = number_format((float) $quote['total'], 2, '.', '');
    return hash('sha256', (string) json_encode($parts));
}
