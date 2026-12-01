# Lagalag Reservations and Admin Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the static Lagalag promotional site into a working reservation system with an admin console. The system runs on XAMPP.

**Architecture:** Plain PHP pages rendered on the server. Each page is thin: it calls functions in `includes/*.php` and those functions do the work. Pure logic (dates, prices, overlap, calendar, CSV) lives in files with no DB access, so it is unit-tested directly. DB functions are tested against a throwaway `lagalag_test` database. The public pages keep the current Tailwind look. The admin console ports the AICS admin layout, recoloured emerald.

**Tech Stack:**
- PHP 8.0.30 and MariaDB 10.4 (XAMPP), `mysqli` with prepared statements
- Tailwind CDN on the public pages; Plus Jakarta Sans and Font Awesome 6.5 in the admin
- Codex CLI (`gpt-6.1-sol`, `xhigh`) for the logo
- Plain PHP test scripts, plus `curl` smoke tests

**Spec:** `docs/superpowers/specs/2026-11-29-lagalag-reservations-design.md`. Read it before any task. The plan does not repeat its rules.

## Global Constraints

- **PHP version.** Run every PHP command with `/c/xampp/php/php.exe` (8.0.30). The `php` on PATH is 8.5 and hides 8.0 incompatibilities. In this plan, `PHP` means `/c/xampp/php/php.exe`.
- **No PHP 8.1+ features:** no enums, readonly properties, `never` return type, first-class callables, `new` in initializers, or pure intersection types.
- **No new dependencies:** no Composer and no framework. Only the `mysqli`, `fileinfo` and `openssl` extensions, which are already loaded.
- **DB connection:** host `localhost`, user `root`, password `''`, charset `utf8mb4`. The DB name is `lagalag`, or `lagalag_test` when the constant `LAGALAG_DB` is defined.
- **Row values are strings.** Keep the `mysqli` default, where rows come back as strings, e.g. `'1130.00'` and `'1'`. Do not enable `MYSQLI_OPT_INT_AND_FLOAT_NATIVE`, because the tests compare against strings.
- **Site URL:** `http://localhost/lagalag/`, served through the junction `C:\xampp\htdocs\lagalag` that points at the project folder.
- **Output and requests:** escape all output with `h()`. Every POST calls `csrf_check()`. A GET never changes data.
- **Dates and money:**
  - Dates are `Y-m-d` strings, and `end_date` is exclusive.
  - `$today` is passed in as a parameter, never read inside pure functions.
  - Money is a float rounded to 2 places and shown with `money()` as `₱1,250.00`.
- **Booking codes:** reference format `LMR-` plus the id padded to 4 digits, e.g. `LMR-0007`. Token is `bin2hex(random_bytes(16))`.
- **Status values:** `pending`, `confirmed`, `declined`. Gallery categories: `nature`, `activities`, `accommodations`.
- **Upload rules:** max 5 MB; `jpg`, `png` or `webp` only; files go to `uploads/units/` or `uploads/gallery/` under a random name.
- **Admin colours:** `--brand: #047857; --brand-strong: #065f46; --brand-soft: #ecfdf5; --focus: 0 0 0 3px rgba(4,120,87,.32)`.
- **Git.** The folder has no git repo. Commit steps apply only if the user agrees to `git init` at the start of execution. Otherwise, skip them.
- **Tests:** a task is done when `bash tests/run.sh` passes and that task's `tests/smoke.sh` lines pass. XAMPP Apache and MySQL must be running.

## Review Focus

1. **Guest refreshes or re-submits the Review step** (F5, back button, double click). Expect exactly one reservation. A second submit with no draft goes back to step 1 with a "Start a new booking" message. *Test: Task 7 smoke.*
2. **Malformed or tampered dates in the POST** (`2026-13-45`, `''`, end before start, a cottage with a 3-day range). Expect field errors and no PHP warning or SQL error. *Test: Task 2 `booking_errors` cases.*
3. **Admin approves twice, or approves a declined request** (double click, stale tab). Expect the second call to return "Only pending requests can be approved" and change nothing. *Test: Task 3.*
4. **Names and messages with Unicode or HTML** (`Peña 🌄 <b>`). Expect the text to be stored exactly as typed (utf8mb4) and shown escaped. *Tests: Task 3 round trip, Task 6 smoke.*
5. **Upload larger than `post_max_size` (40M), or no file chosen.** In both cases `$_FILES` is empty. Expect the error "Choose an image up to 5 MB" and no PHP notice. *Test: Task 10 `store_image` with `UPLOAD_ERR_NO_FILE`; page check on `CONTENT_LENGTH`.*

---

## File Structure

```
database/lagalag.sql          schema + seed (no CREATE DATABASE / USE)
database/install.php          install_database(); CLI creates `lagalag`, refuses if it exists
database/create-admin.php     CLI: create-admin.php <username> <password> [display name]
includes/db.php               db()
includes/helpers.php          h, start_session, csrf_*, redirect, flash, take_flash, money
includes/booking.php          PURE: stay_days, ranges_overlap, booking_errors, guest_errors,
                              booking_quote, calendar_weeks, reference_code
includes/units.php            units + entrance fee queries, unit_errors (pure)
includes/reservations.php     create/approve/decline/search/dashboard queries
includes/content.php          messages + gallery queries, message_errors (pure)
includes/uploads.php          detect_image_ext, store_image
includes/auth.php             check_admin_login, create_admin, require_admin
includes/reports.php          monthly_counts, export_reservations, csv_cell (pure)
includes/public_header.php    public_header(), public_footer()
html/services.php, gallery.php, contact.php, book.php, status.php
admin/_layout.php, login.php, logout.php, dashboard.php, reservations.php,
admin/reservation.php, accommodations.php, gallery.php, messages.php, reports.php, export.php
admin/assets/admin.css, admin/assets/admin.js
uploads/.htaccess, uploads/units/.gitkeep, uploads/gallery/.gitkeep
images/logo.svg, images/logo-mark.svg
tests/bootstrap.php, tests/db_bootstrap.php, tests/*_test.php, tests/run.sh, tests/smoke.sh
.vercelignore
```

Deleted after rename: `html/services.html`, `html/gallery.html`, `html/contact.html`.

---

### Task 1: Local setup, database, shared helpers, test harness

**Files:**
- Create: `database/lagalag.sql`, `database/install.php`, `includes/db.php`, `includes/helpers.php`
- Create: `tests/bootstrap.php`, `tests/db_bootstrap.php`, `tests/setup_test.php`, `tests/run.sh`, `tests/smoke.sh`
- Modify: the 14 `src="/images/...` paths in `index.html` (lines 164, 306, 315) and in `html/about.html`, `html/activities.html`, `html/gallery.html` and `html/services.html`

**Interfaces:**
- Produces:
  - `db(): mysqli` (singleton)
  - `install_database(mysqli $server, string $name): void` (creates the DB, selects it, runs `lagalag.sql` with `multi_query`, drains results)
  - `h(?string $s): string`
  - `start_session(): void` (session name `LAGALAGSESS`; cookie `httponly`, `samesite=Lax`; safe to call twice)
  - `csrf_token(): string` (64 hex characters)
  - `csrf_field(): string` (returns `<input type="hidden" name="csrf" value="...">`)
  - `csrf_check(): void` (`hash_equals`; on mismatch sends HTTP 400 "Session expired. Go back and try again." and exits)
  - `redirect(string $url): void` (exits)
  - `flash(string $type, string $msg): void` (`$type` is `success` or `error`)
  - `take_flash(): ?array` (returns `['type'=>..., 'msg'=>...]` once)
  - `money(float $amount): string`
- Test helpers:
  - `test(string $name, callable $fn): void` prints `PASS`/`FAIL name: message`. Any failure makes the process exit with code 1.
  - `eq($expected, $actual): void` throws with both values shown through `var_export`.
  - `tests/db_bootstrap.php` defines `LAGALAG_DB = 'lagalag_test'`, drops `lagalag_test` if it exists, and calls `install_database`.

- [ ] **Step 1: Create the junction and check that Apache serves the folder**

Run (PowerShell): `cmd /c mklink /J C:\xampp\htdocs\lagalag "C:\Users\janna\Downloads\Pachoco_WS101FinalProject-20261128T163238Z-1-001\Pachoco_WS101FinalProject"`
Then: `curl -s -o /dev/null -w "%{http_code}" http://localhost/lagalag/index.html`
Expected: `200`

- [ ] **Step 2: Write `tests/smoke.sh` with the first check, and run it to see it fail**

```bash
BASE=http://localhost/lagalag
code() { curl -s -o /dev/null -w "%{http_code}" "$1"; }
fail=0; expect() { [ "$2" = "$3" ] && echo "PASS $1" || { echo "FAIL $1 (got $3)"; fail=1; }; }
has() { grep -q "$1" && echo 1 || echo 0; }   # presence check: 1 if stdin contains $1
expect "hero image loads" 200 "$(code $BASE/images/webbr.webp)"
expect "about image path relative" 0 "$(grep -c 'src="/images/' html/about.html)"
exit $fail
```

Run: `bash tests/smoke.sh`
Expected: `FAIL about image path relative (got 1)`

- [ ] **Step 3: Make the image paths relative**

Use `images/...` in `index.html` and `../images/...` in `html/*.html`.

Run: `grep -rn 'src="/images/' index.html html/`
Expected: no output. Re-run `bash tests/smoke.sh`: all PASS.

- [ ] **Step 4: Write the failing `tests/setup_test.php`**

```php
require __DIR__ . '/db_bootstrap.php';
test('seed has 5 units', fn() => eq(5, (int) db()->query('SELECT COUNT(*) FROM units')->fetch_row()[0]));
test('seed has 12 gallery photos', fn() => eq(12, (int) db()->query('SELECT COUNT(*) FROM gallery_photos')->fetch_row()[0]));
test('entrance fees seeded', fn() => eq(['entrance_adult' => '50', 'entrance_kid' => '30'],
    array_column(db()->query("SELECT name, value FROM settings ORDER BY name")->fetch_all(MYSQLI_ASSOC), 'value', 'name')));
test('no admin seeded', fn() => eq(0, (int) db()->query('SELECT COUNT(*) FROM admins')->fetch_row()[0]));
test('utf8mb4 round trip', function () {
    db()->query("INSERT INTO messages (name,email,message) VALUES ('Peña 🌄','a@b.co','x')");
    eq('Peña 🌄', db()->query('SELECT name FROM messages ORDER BY id DESC LIMIT 1')->fetch_row()[0]);
});
test('money format', fn() => eq('₱1,250.00', money(1250)));
```

`tests/run.sh`:
```bash
PHP=/c/xampp/php/php.exe
for f in tests/*_test.php; do echo "== $f"; $PHP "$f" || exit 1; done
```

Run: `bash tests/run.sh`
Expected: FAIL, because `db_bootstrap.php`'s includes do not exist yet.

- [ ] **Step 5: Write `database/lagalag.sql`**

- Tables exactly as in the spec "Data model": `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`, FK `reservations.unit_id → units.id`, index `(unit_id, status, start_date, end_date)`.
- Seed: the 5 placeholder units from the spec, with photos `images/woodencottage.webp` and `images/cottage4.webp`; the 2 entrance fee settings.
- Seed: the 12 gallery rows. Copy `src` (made relative to the site root, e.g. `images/gallery1.webp`), the caption and the `data-category` from each card in `html/gallery.html`, in page order, with `sort_order` 1–12.

- [ ] **Step 6: Implement `includes/db.php`, `includes/helpers.php`, `database/install.php`, `tests/bootstrap.php` and `tests/db_bootstrap.php`**

When run from the CLI, `install.php` connects without a DB name. If `SHOW DATABASES LIKE 'lagalag'` returns a row, it prints `Database lagalag already exists. Drop it in phpMyAdmin first if you want a fresh install.` and exits with code 1. Otherwise it installs.

- [ ] **Step 7: Run the tests and install the real DB**

Run: `bash tests/run.sh`, then `$PHP database/install.php`
Expected: all PASS, then `Installed database lagalag.` Running the install a second time prints the "already exists" message.

- [ ] **Step 8: Commit** (only if git was opted in)

`git add -A && git commit -m "feat: local XAMPP setup, schema, helpers, test harness"`

---

### Task 2: Booking rules (pure)

**Files:**
- Create: `includes/booking.php`, `tests/booking_test.php`

**Interfaces:**
- Consumes: none (pure; no `db()`).
- Produces:
  - `stay_days(string $start, string $end): int`
  - `ranges_overlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool`
  - `booking_errors(array $unit, string $start, string $end, int $adults, int $kids, string $today): array`
    - Returns a field → message map. Keys: `unit`, `start`, `end`, `guests`.
    - `$unit` keys: `type`, `capacity`, `is_active`.
  - `guest_errors(array $in): array`
    - Keys: `guest_name` (2–100 chars), `email` (`FILTER_VALIDATE_EMAIL`, ≤150), `phone` (7–20 chars of `0-9 +-()`), `notes` (≤500).
  - `booking_quote(array $unit, string $start, string $end, int $adults, int $kids, array $fees): array`
    - Returns `['days'=>int, 'unit_total'=>float, 'entrance_total'=>float, 'total'=>float]`.
    - `$fees` is `['entrance_adult'=>float, 'entrance_kid'=>float]`.
  - `calendar_weeks(string $month, array $ranges): array`
    - `$month` is `YYYY-MM`. `$ranges` is a list of `['start_date','end_date']`.
    - Returns weeks of 7 cells, Sunday first. Each cell is `null` or `['date'=>'Y-m-d', 'day'=>int, 'booked'=>bool]`.
  - `reference_code(int $id): string`

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/bootstrap.php'; require __DIR__ . '/../includes/booking.php';
$room = ['type'=>'room','capacity'=>4,'is_active'=>1,'rate'=>'500.00'];
$cot  = ['type'=>'cottage','capacity'=>10,'is_active'=>1,'rate'=>'200.00'];
$fees = ['entrance_adult'=>50.0,'entrance_kid'=>30.0]; $today = '2026-11-29';
test('2 nights', fn() => eq(2, stay_days('2026-12-10','2026-12-12')));
test('turnover day does not overlap', fn() => eq(false, ranges_overlap('2026-12-10','2026-12-12','2026-12-12','2026-12-14')));
test('inside overlaps', fn() => eq(true, ranges_overlap('2026-12-10','2026-12-15','2026-12-11','2026-12-12')));
test('identical overlaps', fn() => eq(true, ranges_overlap('2026-12-10','2026-12-12','2026-12-10','2026-12-12')));
test('quote room', fn() => eq(['days'=>2,'unit_total'=>1000.0,'entrance_total'=>130.0,'total'=>1130.0],
    booking_quote($room,'2026-12-10','2026-12-12',2,1,$fees)));
test('valid room has no errors', fn() => eq([], booking_errors($room,'2026-12-10','2026-12-12',2,1,$today)));
test('past start', fn() => eq(['start'], array_keys(booking_errors($room,'2026-11-28','2026-11-30',1,0,$today))));
test('over 365 days', fn() => eq(['start'], array_keys(booking_errors($room,'2027-11-30','2027-12-01',1,0,$today))));
test('end before start', fn() => eq(['end'], array_keys(booking_errors($room,'2026-12-12','2026-12-10',1,0,$today))));
test('malformed dates', fn() => eq(['start','end'], array_keys(booking_errors($room,'2026-13-45','',1,0,$today))));
test('cottage must be one day', fn() => eq(['end'], array_keys(booking_errors($cot,'2026-12-10','2026-12-13',2,0,$today))));
test('over capacity', fn() => eq(['guests'], array_keys(booking_errors($room,'2026-12-10','2026-12-11',4,1,$today))));
test('zero adults', fn() => eq(['guests'], array_keys(booking_errors($room,'2026-12-10','2026-12-11',0,2,$today))));
test('inactive unit', fn() => eq(['unit'], array_keys(booking_errors(['is_active'=>0]+$room,'2026-12-10','2026-12-11',1,0,$today))));
test('guest ok', fn() => eq([], guest_errors(['guest_name'=>'Peña 🌄','email'=>'a@b.co','phone'=>'+63 912 345 6789','notes'=>''])));
test('guest bad', fn() => eq(['guest_name','email','phone'], array_keys(guest_errors(['guest_name'=>'A','email'=>'x','phone'=>'12','notes'=>'']))));
test('Dec 2026 calendar', function () {
    $w = calendar_weeks('2026-12', [['start_date'=>'2026-12-10','end_date'=>'2026-12-12']]);
    eq(5, count($w)); eq(null, $w[0][0]); eq('2026-12-01', $w[0][2]['date']);   // Dec 1 2026 is a Tuesday
    eq([true, true, false], [$w[1][4]['booked'], $w[1][5]['booked'], $w[1][6]['booked']]); // 10, 11 booked; 12 free
});
test('reference', fn() => eq('LMR-0007', reference_code(7)));
```

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/booking_test.php`
Expected: fatal error "Call to undefined function stay_days()".

- [ ] **Step 3: Implement `includes/booking.php`**

- Parse dates with `DateTime::createFromFormat('!Y-m-d', $s)`, then check that the result formats back to the same string. That rejects `2026-13-45`.
- An invalid start skips the end-vs-start check, but an invalid end is still reported. That is why the malformed test expects `['start','end']`.
- Check order inside `booking_errors`: unit, start, end, guests. The result keeps that order.

- [ ] **Step 4: Run to verify pass**

Run: `bash tests/run.sh`
Expected: all PASS.

- [ ] **Step 5: Commit** (if opted in) with message `feat: booking rules with tests`

---

### Task 3: Units and reservations DB layer

**Files:**
- Create: `includes/units.php`, `includes/reservations.php`, `tests/reservations_test.php`

**Interfaces:**
- Consumes: `db()`; everything in `booking.php`.
- Produces (`units.php`):
  - `active_units(): array` (ordered by `sort_order, id`)
  - `all_units(): array`
  - `find_unit(int $id): ?array`
  - `unit_errors(array $f): array` (pure)
    - `name` 2–80 characters; `type` must be `room` or `cottage`; `rate` > 0 and ≤ 100000; `capacity` 1–50.
    - `rate_basis` must match the type: `room` → `night`, `cottage` → `day`.
  - `save_unit(array $f, ?int $id): int` (inserts when `$id === null`; returns the id)
  - `entrance_fees(): array` (`['entrance_adult'=>float, 'entrance_kid'=>float]`)
  - `save_entrance_fees(float $adult, float $kid): void`
- Produces (`reservations.php`):
  - `confirmed_ranges(int $unitId, string $today): array` (confirmed rows with `end_date > $today`)
  - `confirmed_conflict(int $unitId, string $start, string $end): ?array` (returns `id, start_date, end_date`)
  - `create_reservation(array $in, string $today): array` (returns `['errors'=>array, 'token'=>?string]`)
    - Runs `booking_errors` and `guest_errors`, then the conflict check. A conflict returns the `start` error `Booked from <M j> to <M j>. Pick other dates.`
    - The price is worked out here with `booking_quote` and `entrance_fees()`.
  - `reservation_by_token(string $token): ?array` (adds `unit_name`, `unit_type`)
  - `find_reservation(int $id): ?array` (adds `unit_name`, `unit_type`, `conflict_id`)
  - `approve_reservation(int $id, string $note): ?string` (returns an error message, or `null` on success)
    - Transaction per the spec: lock the reservation row and the unit row `FOR UPDATE`, require `pending`, re-check the conflict.
    - Errors: `Only pending requests can be approved.` and `Conflicts with confirmed LMR-000N. Decline this request.` (built with `reference_code`). `decline_reservation` uses `Only pending requests can be declined.`
  - `decline_reservation(int $id, string $note): ?string`
  - `search_reservations(array $f, int $page): array`
    - `$f` keys: `q`, `status`, `from`, `to` (`''` means any).
    - Returns `['rows'=>..., 'total'=>int]`, 20 per page, newest first.
    - Each row has `unit_name` and `conflict_id`. `conflict_id` is only set for pending rows.
    - `q` matches `guest_name`, `email`, or the `LMR-` reference.
  - `dashboard_stats(string $today): array` (`['pending'=>int, 'unread'=>int, 'arrivals'=>int]`; arrivals are confirmed stays with `start_date` in `[today, today+7)`)
  - `latest_pending(int $limit): array`
  - `upcoming_arrivals(string $today, int $days): array`

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/db_bootstrap.php';
$today = '2026-11-29';
$base = ['unit_id'=>1,'start_date'=>'2026-12-10','end_date'=>'2026-12-12','adults'=>2,'kids'=>1,
         'guest_name'=>'Peña 🌄 <b>','email'=>'g@example.com','phone'=>'09123456789','notes'=>''];
test('create stores pending with server price', function () use ($base, $today) {
    $r = create_reservation($base, $today); eq([], $r['errors']); eq(32, strlen($r['token']));
    $row = reservation_by_token($r['token']);
    eq(['pending', '1130.00', 'Peña 🌄 <b>'], [$row['status'], $row['total'], $row['guest_name']]);
});
test('unknown token', fn() => eq(null, reservation_by_token(str_repeat('0', 32))));
test('pending does not block; approve blocks overlap', function () use ($base, $today) {
    $a = create_reservation($base, $today);
    $b = create_reservation(['start_date'=>'2026-12-11','end_date'=>'2026-12-13'] + $base, $today);
    eq([], $b['errors']);
    $idA = reservation_by_token($a['token'])['id']; $idB = reservation_by_token($b['token'])['id'];
    eq(null, approve_reservation((int) $idA, ''));
    eq($idA, find_reservation((int) $idB)['conflict_id']);
    eq('Conflicts with confirmed ' . reference_code((int) $idA) . '. Decline this request.', approve_reservation((int) $idB, ''));
    eq(['start'], array_keys(create_reservation(['start_date'=>'2026-12-11','end_date'=>'2026-12-12'] + $base, $today)['errors']));
});
test('approve twice / approve declined', function () use ($base, $today) {
    $id = (int) reservation_by_token(create_reservation(['start_date'=>'2026-12-20','end_date'=>'2026-12-21'] + $base, $today)['token'])['id'];
    eq(null, approve_reservation($id, ''));
    eq('Only pending requests can be approved.', approve_reservation($id, ''));
    $id2 = (int) reservation_by_token(create_reservation(['start_date'=>'2026-12-24','end_date'=>'2026-12-25'] + $base, $today)['token'])['id'];
    eq(null, decline_reservation($id2, 'Fully booked for holidays'));
    eq('Only pending requests can be approved.', approve_reservation($id2, ''));
    eq('Fully booked for holidays', find_reservation($id2)['admin_note']);
});
test('inactive unit rejected', function () use ($base, $today) {
    save_unit(['is_active'=>0] + find_unit(2), 2);
    eq(['unit'], array_keys(create_reservation(['unit_id'=>2] + $base, $today)['errors']));
});
test('search by reference and status', function () {
    $res = search_reservations(['q'=>'LMR-0001','status'=>'','from'=>'','to'=>''], 1);
    eq(1, $res['total']);
    eq(true, search_reservations(['q'=>'','status'=>'confirmed','from'=>'','to'=>''], 1)['total'] >= 2);
});
test('dashboard stats', fn() => eq(['pending'=>2,'unread'=>0,'arrivals'=>0], dashboard_stats('2026-11-29')));
test('unit_errors', fn() => eq(['rate_basis'], array_keys(unit_errors(['name'=>'Room 9','type'=>'room','rate'=>'500','rate_basis'=>'day','capacity'=>'4']))));
test('fees round trip', function () { save_entrance_fees(60, 35); eq(['entrance_adult'=>60.0,'entrance_kid'=>35.0], entrance_fees()); });
```

(The `pending` count of 2 in the dashboard test comes from the first test plus request B from the overlap test. If a later step adds rows above it, update that number.)

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/reservations_test.php`
Expected: fatal error "Call to undefined function create_reservation()".

- [ ] **Step 3: Implement `includes/units.php` and `includes/reservations.php`**

- `conflict_id` comes from a correlated subquery:
  ```sql
  (SELECT c.id FROM reservations c
   WHERE c.unit_id = r.unit_id AND c.status = 'confirmed'
     AND c.start_date < r.end_date AND r.start_date < c.end_date
   LIMIT 1)
  ```
  It is only computed when `r.status = 'pending'`.
- `approve_reservation` calls `db()->begin_transaction()` and `commit()`. It calls `rollback()` on every error path.

- [ ] **Step 4: Run to verify pass**

Run: `bash tests/run.sh`
Expected: all PASS.

- [ ] **Step 5: Commit** (if opted in) with message `feat: reservation and unit data layer`

---

### Task 4: Logo with Codex

**Files:**
- Create: `images/logo.svg`, `images/logo-mark.svg`

**Interfaces:**
- Produces two files:
  - `images/logo-mark.svg`: square, cream rounded-square background, readable at 32 px. Used in the public headers and as the favicon.
  - `images/logo.svg`: transparent background, mark plus wordmark. Used in the admin sidebar and on the login card, both on white.

- [ ] **Step 1: Run Codex**

```bash
codex exec -m gpt-6.1-sol -c model_reasoning_effort="xhigh" --sandbox workspace-write --skip-git-repo-check \
  -C "C:\Users\janna\Downloads\Pachoco_WS101FinalProject-20261128T163238Z-1-001\Pachoco_WS101FinalProject" \
  "Create two SVG files for Lagalag Mountain Resort (Hamtic, Antique, Philippines). Only write these two files.
   1) images/logo-mark.svg: viewBox 0 0 64 64, rounded square (rx 14) filled #fdfbf5, flat emblem of layered
   mountain ridges in #047857 and #065f46 with a small sun or leaf accent in #34d399. Must read clearly at 32px.
   2) images/logo.svg: viewBox about 0 0 360 80, transparent background, the same emblem (without the cream
   square) at left, wordmark LAGALAG in bold serif and MOUNTAIN RESORT in small spaced caps below, both #065f46.
   Plain SVG shapes and paths only: no <image>, no external fonts, no scripts; text either converted to paths or
   using font-family Georgia, 'Times New Roman', serif. Keep each file under 15 KB."
```

Expected: both files exist and each is under 15 KB.

- [ ] **Step 2: Check the files are safe and self-contained**

Run: `grep -ciE '<script|<image|href="http|@import' images/logo.svg images/logo-mark.svg`
Expected: `0` for both files.

- [ ] **Step 3: Render and look at both files**

Run:
```powershell
& "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --headless --screenshot="$env:TEMP\logo.png" --window-size=400,120 "file:///<project>/images/logo.svg"
```
Do the same for `logo-mark.svg` at size 64,64. Open the PNGs.
Expected: the mountains read clearly and the text is legible. If not, re-run Step 1 with notes on what to fix (at most 2 retries). After that, report to the user.

- [ ] **Step 4: Commit** (if opted in) with message `feat: Lagalag logo (Codex gpt-6.1-sol)`

---

### Task 5: Public shell, Services page from the DB, link renames, mobile Reserve button

**Files:**
- Create: `includes/public_header.php`, `html/services.php` (from `html/services.html`, which is then deleted), `.vercelignore`
- Modify: `index.html`, `html/about.html`, `html/activities.html`
  - nav and footer links to `.php`; every "Book Now" or "Book Your Stay" link to `book.php`
  - arrow-icon box replaced with `logo-mark.svg`
  - favicon added
  - mobile Reserve button added
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `active_units()`, `entrance_fees()`, `money()`, `h()`.
- Produces:
  - `public_header(string $title, string $active): void`
    - `$active` is one of `home`, `about`, `gallery`, `services`, `contact`, `book`.
    - Outputs everything from `<!DOCTYPE html>` through the end of `</header>`, copied from the current `services.html` header (Tailwind CDN, fonts, Font Awesome).
    - Paths are relative to `html/`.
  - `public_footer(): void`
    - Footer markup copied from `services.html`, plus `#backToTop`, the mobile Reserve button and the shared scripts (reveal, mobile menu, header shade, back-to-top).
  - Mobile Reserve button:
    - `<a href="book.php" class="md:hidden fixed bottom-4 left-4 right-20 z-40 ... bg-emerald-700 text-white rounded-full py-3 text-center font-bold">Reserve</a>`
    - It sits left of `#backToTop`, which stays at the bottom right. In the static pages, use the `html/book.php` prefix from `index.html`.

- [ ] **Step 1: Add the failing smoke checks**

```bash
expect "services 200" 200 "$(code $BASE/html/services.php)"
expect "services lists seeded unit" 1 "$(curl -s $BASE/html/services.php | has 'Wooden Room 1')"
expect "old services.html gone" 404 "$(code $BASE/html/services.html)"
expect "no links to old pages" 0 "$(grep -rlE '(services|gallery|contact)\.html' index.html html/ includes/ | wc -l | tr -d ' ')"
```

Run: `bash tests/smoke.sh`
Expected: FAIL on all four.

- [ ] **Step 2: Build `includes/public_header.php` and `html/services.php`**

- Keep every section of the old page.
- Replace the two hardcoded accommodation blocks with a grid of cards from `active_units()`. Each card shows:
  - the photo (`../` + `photo`)
  - the name and type label
  - the price: `money(rate)` / `Overnight` or `Day Use`
  - a capacity icon: `fa-users` with "Up to N guests"
  - amenities as check-list lines
  - **View Details** → `book.php?unit=ID`
- The "Transparent Rates" rows come from `entrance_fees()` plus one row per active unit.
- Empty state when there are no active units: "No accommodations available right now. Please check back soon or contact us."

- [ ] **Step 3: Update the static pages**

Run the link rename with `sed -i -E 's/(services|gallery|contact)\.html/\1.php/g'` on `index.html` and `html/*.html`. Then hand-edit the Book Now targets, the logo, the favicon (`<link rel="icon" type="image/svg+xml" href="...logo-mark.svg">`) and the Reserve button. Delete `html/services.html`.

- [ ] **Step 4: Write `.vercelignore`**

```
includes/
admin/
database/
tests/
docs/
uploads/
```

- [ ] **Step 5: Run the smoke and unit tests**

Run: `bash tests/smoke.sh && bash tests/run.sh`
Expected: all PASS. The "no links to old pages" check passes only after Task 6 renames gallery and contact, so for now it is expected to report only those two. Re-check it in Task 6.

- [ ] **Step 6: Look at it in a browser at 1280 px and 375 px**

Expected: same look as before, logo in the header, and Reserve does not cover back-to-top.

- [ ] **Step 7: Commit** (if opted in) with message `feat: DB-driven services page and shared public shell`

---

### Task 6: Gallery and Contact from the DB

**Files:**
- Create: `includes/content.php`, `html/gallery.php` (from `gallery.html`), `html/contact.php` (from `contact.html`), `tests/content_test.php`
- Delete: `html/gallery.html`, `html/contact.html`
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `db()`, `public_header()`, `public_footer()`, `csrf_field()`, `csrf_check()`, `flash()`, `take_flash()`.
- Produces:
  - `message_errors(array $in): array` (pure)
    - Keys: `name` (2–100), `email` (valid, ≤150), `phone` (optional; if present, 7–20 of `0-9 +-()`), `message` (5–2000).
    - The form's `firstname` and `lastname` are joined into `name`.
  - `save_message(array $in): void`
  - `list_messages(): array` (newest first)
  - `open_message(int $id): ?array` (also sets `is_read = 1`)
  - `delete_message(int $id): void`
  - `unread_count(): int`
  - `gallery_photos(): array` (ordered by `sort_order, id`)
  - `add_gallery_photo(string $path, string $caption, string $category): int`
  - `delete_gallery_photo(int $id): ?string` (returns the deleted `file_path`, or `null`)

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/db_bootstrap.php';
test('message ok', fn() => eq([], message_errors(['name'=>'Peña 🌄','email'=>'a@b.co','phone'=>'','message'=>'Hello there'])));
test('message bad', fn() => eq(['name','email','message'], array_keys(message_errors(['name'=>'','email'=>'no','phone'=>'','message'=>'hi']))));
test('save, unread, open marks read', function () {
    save_message(['name'=>'Peña <b>','email'=>'a@b.co','phone'=>'','message'=>'Hello there']);
    eq(1, unread_count());
    $m = open_message((int) list_messages()[0]['id']);
    eq(['Peña <b>', '1'], [$m['name'], $m['is_read']]);
    eq(0, unread_count());
});
test('gallery add/delete', function () {
    $id = add_gallery_photo('uploads/gallery/x.webp', 'Sunrise', 'nature');
    eq(13, count(gallery_photos()));
    eq('uploads/gallery/x.webp', delete_gallery_photo($id));
    eq(null, delete_gallery_photo($id));
});
```

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/content_test.php`
Expected: fatal error "Call to undefined function message_errors()".

- [ ] **Step 3: Implement `includes/content.php`, `html/gallery.php` and `html/contact.php`**

- **Gallery:** loop over `gallery_photos()` with the same card markup and `data-category`. Keep `filterGallery()`. Empty state: "No photos yet."
- **Contact:**
  - The form posts to itself with `csrf_field()`.
  - On errors, re-render with the old values and an inline message under each field.
  - On success, call `flash('success', ...)` and redirect to `contact.php#contact-form`.
  - The page shows the existing success modal when the flash is `success`. Keep the modal's name greeting by putting the first name in the flash.
  - Remove the old JS `submit` interception so the form really posts.

- [ ] **Step 4: Add the smoke checks and run everything**

```bash
expect "gallery 200" 200 "$(code $BASE/html/gallery.php)"
expect "gallery has 12 cards" 12 "$(curl -s $BASE/html/gallery.php | grep -c 'data-category=')"
expect "contact 200" 200 "$(code $BASE/html/contact.php)"
expect "contact rejects missing csrf" 400 "$(curl -s -o /dev/null -w '%{http_code}' -d 'firstname=a' $BASE/html/contact.php)"
```

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS, including "no links to old pages".

- [ ] **Step 5: Commit** (if opted in) with message `feat: DB-driven gallery and contact messages`

---

### Task 7: Booking flow and status page

**Files:**
- Create: `html/book.php`, `html/status.php`
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `active_units()`, `find_unit()`, `entrance_fees()`, `confirmed_ranges()`, `create_reservation()`, `reservation_by_token()`, `booking_errors()`, `guest_errors()`, `booking_quote()`, `calendar_weeks()`, `reference_code()`, `start_session()`, `csrf_*`, `money()`.
- Produces (pages only):
  - Session draft is `$_SESSION['booking']`, with keys `unit_id`, `start_date`, `end_date`, `adults`, `kids`, `guest_name`, `email`, `phone`, `notes`.
  - `book.php?step=1|2|3`. Step 1 also takes `&unit=ID&month=YYYY-MM`.
  - POST field `action`:
    - `choose`: validates with `booking_errors` plus `confirmed_conflict`, then goes to step 2.
    - `details`: validates with `guest_errors`, then goes to step 3.
    - `submit`: calls `create_reservation`, clears the draft, redirects to `status.php?token=...`.
    - `back`: goes back one step.

- [ ] **Step 1: Add the failing smoke flow**

```bash
J=$(mktemp); tok() { grep -oE 'name="csrf" value="[a-f0-9]{64}"' | grep -oE '[a-f0-9]{64}' | head -1; }
T=$(curl -s -c $J -b $J "$BASE/html/book.php?unit=1" | tok)
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=choose&unit_id=1&start_date=2027-01-10&end_date=2027-01-12&adults=2&kids=0" $BASE/html/book.php
curl -s -c $J -b $J -o /dev/null -d "csrf=$T&action=details&guest_name=Smoke+Test&email=smoke@example.com&phone=09123456789&notes=" $BASE/html/book.php
LOC=$(curl -s -c $J -b $J -o /dev/null -w '%{redirect_url}' -d "csrf=$T&action=submit" $BASE/html/book.php)
expect "submit redirects to status" 1 "$(echo "$LOC" | grep -c 'status.php?token=')"
expect "status shows pending" 1 "$(curl -s "$LOC" | has 'Pending')"
AGAIN=$(curl -s -c $J -b $J -o /dev/null -w '%{redirect_url}' -d "csrf=$T&action=submit" $BASE/html/book.php)
expect "resubmit goes to step 1" 1 "$(echo "$AGAIN" | grep -c 'step=1')"
COUNT=$(/c/xampp/php/php.exe -r "require 'includes/db.php'; echo db()->query(\"SELECT COUNT(*) FROM reservations WHERE email='smoke@example.com'\")->fetch_row()[0];")
expect "exactly one reservation" 1 "$COUNT"
expect "unknown token 404" 404 "$(code "$BASE/html/status.php?token=$(printf '0%.0s' {1..32})")"
expect "step 2 without draft goes to step 1" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/html/book.php?step=2" | grep -c 'step=1')"
/c/xampp/php/php.exe -r "require 'includes/db.php'; db()->query(\"DELETE FROM reservations WHERE email='smoke@example.com'\");"
rm -f $J
```

Run: `bash tests/smoke.sh`
Expected: FAIL from "submit redirects to status" onward.

- [ ] **Step 2: Implement `html/book.php`**

- **Progress bar:** three steps, Choose → Details → Review, using `public_header('Book Your Stay', 'book')`.
- **Step 1:**
  - Unit picker with radio cards for the active units.
  - The selected unit's photo, description, amenities and capacity.
  - Calendar from `calendar_weeks($month, confirmed_ranges($id, $today))`.
    - Booked cells are grey with a line-through, and carry `aria-label="Booked"`.
    - Prev/next links are limited to the current month through current+12.
  - Date inputs with `min=$today`. A cottage shows only one "Date" input, and the server sets `end = start + 1 day`.
  - Adults and kids number inputs.
  - A live estimate (small inline JS that reads the rate and fees from `data-` attributes). It is display only.
- **Step 2:** the guest fields, with inline errors.
- **Step 3:**
  - A summary table: unit, dates, nights or days, `rate × n`, entrance adults/kids lines, total. It comes from `booking_quote`.
  - A Submit Request button, plus a note that this is a request and the resort will confirm.
- **Any step:** a step above 1 with no valid draft, or `submit` with no draft, gets `flash('error', 'Start a new booking.')` and a redirect to `book.php?step=1`.

- [ ] **Step 3: Implement `html/status.php`**

- An unknown or malformed token gets `http_response_code(404)` and a "Booking not found" card linking to `book.php`.
- Otherwise the page shows:
  - the reference code and the status badge (Pending amber with `fa-clock`, Confirmed green with `fa-circle-check`, Declined red with `fa-circle-xmark`)
  - the unit, dates and breakdown
  - the admin note when there is one
  - the hint "Save this page's link to check your booking later." with a Copy Link button (`navigator.clipboard`)

- [ ] **Step 4: Run all tests**

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

- [ ] **Step 5: Look at it in a browser at 375 px**

Walk the three steps. Expected: buttons at least 44 px tall, and a booked date is visibly greyed.

- [ ] **Step 6: Commit** (if opted in) with message `feat: three-step booking flow and private status page`

---

### Task 8: Admin auth, AICS layout and Dashboard

**Files:**
- Create: `includes/auth.php`, `database/create-admin.php`, `admin/_layout.php`, `admin/login.php`, `admin/logout.php`, `admin/dashboard.php`, `admin/assets/admin.css`, `admin/assets/admin.js`, `tests/auth_test.php`
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `db()`, helpers, `dashboard_stats()`, `latest_pending()`, `upcoming_arrivals()`, `unread_count()`.
- Produces:
  - `create_admin(string $username, string $password, string $displayName): int` (password at least 8 characters, otherwise throws `InvalidArgumentException`)
  - `check_admin_login(string $username, string $password, string $now): array` (returns `['admin'=>row]` or `['error'=>msg]`)
    - Errors: `Wrong username or password.` and `Too many attempts. Try again in N minutes.`
  - `require_admin(): array` (starts the session; redirects to `login.php` when signed out; returns the admin row)
  - Layout functions, ported from AICS `admin-layout.php` with the same markup and class names:
    - `admin_page_start(string $title, string $active, array $admin): void`
    - `admin_page_end(): void`
    - `admin_page_head(string $icon, string $title, string $purpose, string $actionsHtml = ''): void`
    - `admin_stat(string $icon, string $label, string $value, string $tone, string $hint = ''): void`
    - `admin_empty(string $icon, string $title, string $hint = ''): void`
    - `status_badge(string $status): string`
  - Sidebar nav keys: `dashboard`, `reports`, `reservations`, `accommodations`, `gallery`, `messages`. Groups: Monitor (dashboard, reports) and Manage (the rest). Badges show `dashboard_stats()['pending']` and `unread_count()`.

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/db_bootstrap.php';
$now = '2026-11-29 10:00:00';
create_admin('owner', 'correct-horse', 'Resort Owner');
test('login ok', fn() => eq('owner', check_admin_login('owner', 'correct-horse', $now)['admin']['username']));
test('unknown user same message', fn() => eq(['error'=>'Wrong username or password.'], check_admin_login('nobody', 'x', $now)));
test('5 failures lock 15 min', function () use ($now) {
    for ($i = 0; $i < 5; $i++) check_admin_login('owner', 'bad', $now);
    eq(['error'=>'Too many attempts. Try again in 15 minutes.'], check_admin_login('owner', 'correct-horse', $now));
    eq('owner', check_admin_login('owner', 'correct-horse', '2026-11-29 10:15:01')['admin']['username']);
});
test('short password rejected', function () {
    try { create_admin('x', 'short', 'X'); eq('exception', 'none'); } catch (InvalidArgumentException $e) { eq(true, true); }
});
```

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/auth_test.php`
Expected: fatal error "Call to undefined function create_admin()".

- [ ] **Step 3: Implement `includes/auth.php` and `database/create-admin.php`**

- `create-admin.php`:
  - Usage line when arguments are missing.
  - Prints `Admin <username> created.`
  - On a duplicate username, prints `Username already exists.` and exits with code 1.
- Remaining minutes: `ceil((locked_until - now) / 60)`.

- [ ] **Step 4: Port the layout and CSS**

- Copy the AICS `ADMIN/cssfiles/admin-pages.css`:
  - the "Admin console (2026-10)" section (from line 2284 to the end)
  - the `.sidebar*`, `.top-nav*`, `.main-content`, `.content-wrap` and `.admin-login-page`/`.login-*`/`.field-wrap` rules it depends on
- Set the brand tokens from Global Constraints.
- Replace the remaining sky-blue literals (`#0369a1`, `#0284c7`, `#0ea5e9`, `rgba(2,132,199,…)`, `rgba(3,105,161,…)`) with the emerald tokens. Check with `grep -ciE '0369a1|0284c7|0ea5e9|2, ?132, ?199|3, ?105, ?161' admin/assets/admin.css`, which must give `0`.
- Port the sidebar toggle from AICS `admin-pages.js` into `admin.js`. Also add `data-confirm` handling: `confirm(el.dataset.confirm)` on submit of a form with that attribute.
- `admin_page_start` outputs `<link rel="icon" href="../images/logo-mark.svg">` and puts the `logo.svg` brand in the sidebar.

- [ ] **Step 5: Build `login.php`, `logout.php` and `dashboard.php`**

- **Login:** the AICS login card with `logo.svg`, username and password fields, and `csrf_field()`.
  - On success: `session_regenerate_id(true)`, set `$_SESSION['admin_id']`, redirect to the dashboard.
  - A signed-in admin who opens the login page is redirected to the dashboard.
- **Logout:** POST-only form in the sidebar footer, with CSRF. Destroys the session.
- **Dashboard:**
  - Three `admin_stat` cards:
    - Pending requests: tone `watch`, `fa-hourglass-half`
    - Unread messages: tone `brand`, `fa-envelope`
    - Arrivals next 7 days: tone `ok`, `fa-plane-arrival`
  - Two panels: the latest 5 pending requests (linked to the detail page) and upcoming arrivals. Each has an `admin_empty` state.

- [ ] **Step 6: Add the smoke checks and run everything**

```bash
expect "admin redirects to login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/dashboard.php | grep -c 'login.php')"
expect "login page 200" 200 "$(code $BASE/admin/login.php)"
```

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

Then run `$PHP database/create-admin.php admin <a password the user picks>` for the real DB. Ask the user for the password; never invent one and write it down. Sign in through the browser and check that the dashboard looks like AICS in emerald.

- [ ] **Step 7: Commit** (if opted in) with message `feat: admin login, AICS layout, dashboard`

---

### Task 9: Admin Reservations

**Files:**
- Create: `admin/reservations.php`, `admin/reservation.php`
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `require_admin()`, `search_reservations()`, `find_reservation()`, `approve_reservation()`, `decline_reservation()`, `reference_code()`, `status_badge()`, layout functions, `csrf_*`, `flash()`.
- Produces (pages only):
  - List: GET filters `q`, `status`, `from`, `to`, `page`.
  - Approve/decline: POST fields `action=approve|decline`, `id`, `note`, `return` (the list URL to go back to; must start with `reservations.php` or `reservation.php`, otherwise ignored).

- [ ] **Step 1: Add the failing smoke check**

```bash
expect "reservations requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' $BASE/admin/reservations.php | grep -c 'login.php')"
expect "reservation detail requires login" 1 "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/admin/reservation.php?id=1&action=approve" | grep -c 'login.php')"
```

Run: `bash tests/smoke.sh`
Expected: FAIL (404).

- [ ] **Step 2: Build `reservations.php`**

- `admin_page_head('fa-calendar-check', 'Reservations', 'Approve or decline guest requests')`.
- A filter bar (`.adm-filter-bar`, `.adm-search`) with search, a status select and from/to dates. The date filter matches stays that overlap the range.
- Table columns: Reference, Guest (name and email in `.adm-cell-main`/`.adm-cell-sub`), Unit, Dates, Total, Status (`status_badge`, plus a `watch` "Conflicts with confirmed LMR-…" line when `conflict_id` is set), Actions.
- Pending rows get Approve and Decline buttons as POST forms. Decline has `data-confirm`.
- Pagination: Prev/Next, plus "Showing a–b of N".
- Empty state: `fa-inbox` "No reservations match these filters." with the hint "Clear the search or pick another status."

- [ ] **Step 3: Build `reservation.php`**

- The detail view shows guest info, notes, the price breakdown from the stored totals, the status, and `decided_at`.
- For pending requests: an admin note textarea plus Approve and Decline buttons.
- The POST handler for both pages lives here. It calls approve or decline, sets a flash with the returned error or "Reservation LMR-0001 confirmed." / "... declined.", and redirects to `return`.

- [ ] **Step 4: Run all tests, then the browser demo**

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

Browser: book as a guest (Task 7 flow), approve in the admin, and confirm that the status page shows Confirmed and the guest calendar greys out the dates. Then make an overlapping request and check that Approve shows the conflict error.

- [ ] **Step 5: Commit** (if opted in) with message `feat: admin reservation management`

---

### Task 10: Admin Accommodations and image uploads

**Files:**
- Create: `includes/uploads.php`, `admin/accommodations.php`, `uploads/.htaccess`, `uploads/units/.gitkeep`, `uploads/gallery/.gitkeep`, `tests/uploads_test.php`
- Modify: `tests/smoke.sh`

**Interfaces:**
- Consumes: `all_units()`, `find_unit()`, `unit_errors()`, `save_unit()`, `entrance_fees()`, `save_entrance_fees()`, layout functions.
- Produces:
  - `detect_image_ext(string $path): ?string` (returns `jpg`, `png` or `webp`, or `null`; needs both the `finfo` MIME type and `getimagesize` to agree)
  - `store_image(array $file, string $subdir): array`
    - `$subdir` is `units` or `gallery`.
    - Returns `['path'=>'uploads/<subdir>/<32hex>.<ext>']` or `['error'=>msg]`.
    - Messages:
      - `UPLOAD_ERR_NO_FILE` → `Choose an image up to 5 MB.`
      - `UPLOAD_ERR_INI_SIZE`, `UPLOAD_ERR_FORM_SIZE`, or size > 5 MB → `Image is larger than 5 MB.`
      - Wrong type → `Only JPG, PNG or WEBP images are allowed.`
      - `move_uploaded_file` failure → `Upload failed. Try again.`

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/bootstrap.php'; require __DIR__ . '/../includes/uploads.php';
$tmp = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($tmp, "<?php echo 1;");
test('webp detected', fn() => eq('webp', detect_image_ext(__DIR__ . '/../images/pool.webp')));
test('php disguised rejected', fn() => eq(null, detect_image_ext($tmp)));
test('no file', fn() => eq(['error'=>'Choose an image up to 5 MB.'], store_image(['error'=>UPLOAD_ERR_NO_FILE,'size'=>0,'tmp_name'=>'','name'=>''], 'gallery')));
test('too big', fn() => eq(['error'=>'Image is larger than 5 MB.'], store_image(['error'=>UPLOAD_ERR_OK,'size'=>5*1024*1024+1,'tmp_name'=>$tmp,'name'=>'a.jpg'], 'gallery')));
test('wrong type', fn() => eq(['error'=>'Only JPG, PNG or WEBP images are allowed.'], store_image(['error'=>UPLOAD_ERR_OK,'size'=>20,'tmp_name'=>$tmp,'name'=>'a.jpg'], 'gallery')));
```

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/uploads_test.php`
Expected: fatal error "Call to undefined function detect_image_ext()".

- [ ] **Step 3: Implement `includes/uploads.php` and `uploads/.htaccess`**

`.htaccess`:
```apache
php_flag engine off
RemoveHandler .php .phtml .phar
Require all denied
<FilesMatch "(?i)^[a-f0-9]{32}\.(jpg|png|webp)$">
  Require all granted
</FilesMatch>
```

- [ ] **Step 4: Build `admin/accommodations.php`**

- `admin_page_head('fa-house-chimney', 'Accommodations', 'Rates, capacity, photos and availability')`.
- **Table:** a 56 px photo thumbnail, name, type, `money(rate)`/basis, capacity, and an Active/Hidden badge. Each row has an Edit link (`?edit=ID`).
- **Form** (add or edit):
  - name, type select (picking a type sets the basis: room → night, cottage → day; the server enforces it with `unit_errors`)
  - rate, capacity, description, amenities (textarea, one per line)
  - photo file with a live preview (`URL.createObjectURL`), plus the current photo
  - an Active checkbox
- **Entrance fees form:** two number inputs.
- **Oversize posts:** when `$_SERVER['REQUEST_METHOD']==='POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0`, call `flash('error','Image is larger than 5 MB.')` and redirect.
- **Replacing a photo:** when a new photo replaces one under `uploads/units/`, unlink the old file.

- [ ] **Step 5: Add the smoke checks and run everything**

```bash
printf '<?php echo "pwned";' > uploads/gallery/evil.php
expect "php in uploads blocked" 403 "$(code $BASE/uploads/gallery/evil.php)"
rm -f uploads/gallery/evil.php
```

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

Browser: change Wooden Room 1's rate to 550. Check that `services.php` shows ₱550.00, and that old reservations still show their stored totals.

- [ ] **Step 6: Commit** (if opted in) with message `feat: accommodation management with safe image uploads`

---

### Task 11: Admin Gallery and Messages

**Files:**
- Create: `admin/gallery.php`, `admin/messages.php`

**Interfaces:**
- Consumes: `gallery_photos()`, `add_gallery_photo()`, `delete_gallery_photo()`, `store_image()`, `list_messages()`, `open_message()`, `delete_message()`, layout functions.
- Produces: pages only.

- [ ] **Step 1: Build `admin/gallery.php`**

- `admin_page_head('fa-images', 'Gallery', 'Photos shown on the public gallery page')`.
- Upload form: file with a preview, caption (2–120 characters), and a category select with the 3 categories.
- Responsive thumbnail grid with the caption, a category badge, and a Delete button (POST, `data-confirm="Delete this photo?"`).
- Deleting unlinks the file only when the path starts with `uploads/gallery/`. Seeded `images/...` files are kept on disk.
- Empty state: `fa-image` "No photos yet." with the hint "Upload the first one above."
- Same oversize-POST guard as Task 10.

- [ ] **Step 2: Build `admin/messages.php`**

- List: unread rows are bold and carry a `brand` "New" badge. Columns: name, email, a one-line message preview, date.
- `?id=N` opens the message (`open_message`) in a reading panel with a `mailto:` Reply link and a Delete button (POST, confirm).
- Empty state: `fa-envelope-open` "No messages yet."

- [ ] **Step 3: Run the tests, then check in the browser**

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

Browser:
1. Upload a JPG. It appears on `html/gallery.php` under its filter.
2. Delete it. The file is gone from `uploads/gallery/`.
3. Send a contact message. The sidebar badge shows 1. Opening the message clears the badge.

- [ ] **Step 4: Commit** (if opted in) with message `feat: admin gallery and messages`

---

### Task 12: Reports and CSV export

**Files:**
- Create: `includes/reports.php`, `admin/reports.php`, `admin/export.php`, `tests/reports_test.php`

**Interfaces:**
- Consumes: `db()`, `require_admin()`, layout functions, `reference_code()`.
- Produces:
  - `monthly_counts(string $today): array`
    - 12 rows, oldest first, ending with the month of `$today`.
    - Each row is `['month'=>'YYYY-MM', 'pending'=>int, 'confirmed'=>int, 'declined'=>int]`.
    - Grouped by `start_date`. Months with no bookings get zeros.
  - `export_reservations(string $from, string $to): array` (stays with `start_date` in `[from, to]`, ordered by `start_date`)
  - `csv_cell(string $v): string` (pure; adds a leading `'` when the value starts with `=`, `+`, `-` or `@`)

- [ ] **Step 1: Write the failing tests**

```php
require __DIR__ . '/db_bootstrap.php';
$base = ['unit_id'=>1,'adults'=>1,'kids'=>0,'guest_name'=>'=HYPERLINK("x")','email'=>'r@example.com','phone'=>'09123456789','notes'=>''];
create_reservation(['start_date'=>'2026-12-10','end_date'=>'2026-12-11'] + $base, '2026-11-29');
test('12 months ending Dec 2026', function () {
    $m = monthly_counts('2026-12-05');
    eq(12, count($m)); eq('2026-01', $m[0]['month']);
    eq(['month'=>'2026-12','pending'=>1,'confirmed'=>0,'declined'=>0], $m[11]);
});
test('export range', fn() => eq(1, count(export_reservations('2026-12-01', '2026-12-31'))));
test('csv injection guarded', fn() => eq(["'=HYPERLINK(\"x\")", "'-5", 'Peña'], [csv_cell('=HYPERLINK("x")'), csv_cell('-5'), csv_cell('Peña')]));
```

- [ ] **Step 2: Run to verify failure**

Run: `$PHP tests/reports_test.php`
Expected: fatal error "Call to undefined function monthly_counts()".

- [ ] **Step 3: Implement `includes/reports.php`, `admin/reports.php` and `admin/export.php`**

- **Reports page:**
  - `admin_page_head('fa-chart-column', 'Reports', 'Reservations by month and booking export')`.
  - A table of `monthly_counts`. Each row shows the counts with status icons and a CSS bar: `width: calc(confirmed / max * 100%)` in `--ok`.
  - Export form: from and to dates, defaulting to the first and last day of the current month. It is a GET to `export.php`, which is safe because export only reads.
- **`export.php`:**
  - Calls `require_admin()` and validates both dates with the same `Y-m-d` check used in `booking.php`.
  - Headers: `Content-Type: text/csv; charset=utf-8` and `Content-Disposition: attachment; filename="lagalag-bookings-<from>-to-<to>.csv"`.
  - Writes a UTF-8 BOM, then `fputcsv` to `php://output`.
  - Columns: Reference, Status, Unit, Guest, Email, Phone, Check-in, Check-out, Adults, Kids, Unit total, Entrance total, Total, Requested at.
  - Every string goes through `csv_cell`.

- [ ] **Step 4: Run the tests, then check in the browser**

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

Browser: export December. The CSV opens in Excel with ñ shown correctly.

- [ ] **Step 5: Commit** (if opted in) with message `feat: monthly reports and CSV export`

---

### Task 13: README, final demo and mobile pass

**Files:**
- Modify: `README.md`

- [ ] **Step 1: Update the README**

Append a `## Local Setup (XAMPP)` section:
1. Start Apache and MySQL in the XAMPP Control Panel.
2. `mklink /J C:\xampp\htdocs\lagalag "<project folder>"`
3. `C:\xampp\php\php.exe database\install.php`
4. `C:\xampp\php\php.exe database\create-admin.php admin <password>`
5. Open `http://localhost/lagalag/` and `http://localhost/lagalag/admin/login.php`.
6. Run the tests: `bash tests/run.sh` and `bash tests/smoke.sh`.

Add one line: the Vercel URL shows only the static brochure, because Vercel cannot run PHP.

Add a `## 5. Reservation System and Logo` entry in the existing AI-tools format:
- AI Tool Used: Claude Code (planning, PHP build, tests) and Codex CLI, `gpt-6.1-sol` at extra-high reasoning (logo).
- Purpose, the logo prompt from Task 4, and How I Used the Output.

The student fills in "How I Used the Output" in their own words. Leave a clear placeholder: `**How I Used the Output:** _(write in your own words)_`.

- [ ] **Step 2: Run the full spec demo checklist in the browser**

Run the "Manual demo checklist" from the spec's Testing section, steps 1–7, exactly as written. Expected: every step behaves as described.

- [ ] **Step 3: Mobile pass at 375 px**

Check every public page and the admin pages at 375 px. Expected:
- no horizontal scroll
- the sidebar collapses behind the toggle
- tables scroll inside their card
- the Reserve button is reachable and does not cover content at the page bottom (add bottom padding to `<body>` on mobile if it does)

- [ ] **Step 4: Run the final test suite**

Run: `bash tests/run.sh && bash tests/smoke.sh`
Expected: all PASS.

- [ ] **Step 5: Commit** (if opted in) with message `docs: XAMPP setup and AI usage notes`
