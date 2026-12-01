# Lagalag Mountain Resort: Reservations and Admin, Design

Date: 2026-11-29
Status: draft, waiting for approval

## Intent

The Lagalag site is a static promotional site (Tailwind CDN, six HTML pages). For the WS101 final project it should show a real working system. The demo flow is:

1. A guest picks a room or cottage and dates, then sends a booking request.
2. The admin confirms it.
3. Those dates show as booked, and nobody can book a conflicting stay.

The demo runs on the student's laptop with XAMPP. It does not need to run on the live Vercel link.

## Goals

Guest side (keeps the current emerald and cream look):

- Accommodation cards built from the database, with photo, price, capacity icon, amenities and a View Details button.
- Booking in three steps: Choose, then Enter details, then Review.
- An availability calendar per unit that shows booked dates.
- A price breakdown before the guest submits.
- A private status link for each booking.
- The contact form saves messages for the admin.
- Gallery photos come from the database, with the existing filters (nature, activities, accommodations).
- A Reserve button on mobile that is easy to reach.
- A new logo.

Admin side (copies the AICS admin layout, recoloured emerald):

- Login.
- Dashboard: new requests, unread messages, upcoming confirmed arrivals.
- Reservations: search, filter by status and date, approve or decline.
- Accommodations: rates, capacity, photos, active on/off, entrance fees.
- Gallery: upload, caption, category, delete, with photo previews.
- Messages: read and delete.
- Reports: reservation counts by month, and booking export to CSV.

## Non-goals

These are left out on purpose. They are stretch work for later:

- Promos and packages
- Guest reviews
- Announcements
- Resort guide page
- Activity history log
- Online payment
- Email notifications
- Several admin roles
- Blocking dates for maintenance
- Deploying the PHP version to Vercel

## Anti-goals

The build fails if any of these happen, even if it technically works:

- Two confirmed bookings overlap on the same unit.
- A guest can see another guest's booking.
- An uploaded file can run as PHP.
- The public pages lose their current look.
- A demo step needs a manual database edit.

## Constraints

- **XAMPP stack.** Apache, PHP **8.0.30** and MariaDB 10.4 are already installed in `C:\xampp`. Code must run on PHP 8.0, so no enums, readonly properties, `never` type or first-class callable syntax. No Composer and no framework.
- **Serving.** The project stays in its current folder. A directory junction makes it available at `http://localhost/lagalag/`:
  `mklink /J C:\xampp\htdocs\lagalag "<project folder>"`
  The htdocs `<Directory>` already has `AllowOverride All` and `FollowSymLinks`, so `.htaccess` files work.
- **Paths.** Fourteen `src="/images/..."` paths break under `/lagalag/`. Make them relative (`images/...` in `index.html`, `../images/...` in `html/`). Relative paths also still work on Vercel.
- **Upload limits.** XAMPP allows 40M uploads. The app sets its own limit of 5 MB per image.
- **No git repo.** The project folder is a Google Drive download.

## Approaches considered

| Approach | Trade-off | Verdict |
|---|---|---|
| **Plain PHP pages rendered on the server, AICS pattern** | Same stack and style the student already used in AICS. No build step. Breaks the Vercel brochure for pages that become `.php`. | **Chosen** |
| Keep `.html` pages and add a JS/JSON API | More JavaScript and an extra API layer. Vercel still can't run the backend, so there is no gain. | Dropped |
| Laravel | Too heavy for this project. Current versions need PHP 8.1+, and XAMPP has 8.0. | Dropped |
| Leave prices hardcoded in HTML | Prices go stale once the admin edits rates. | Dropped |

Database access uses `mysqli` with prepared statements, like AICS `config/database.php`.

## File layout

```
index.html                  stays HTML; nav and Book Now links updated; logo swap
html/about.html             stays HTML; links, paths, logo
html/activities.html        stays HTML; links, paths, logo
html/services.php           was services.html; cards built from units table
html/gallery.php            was gallery.html; photos from gallery_photos table
html/contact.php            was contact.html; form saves to messages table
html/book.php               new; 3-step booking flow and calendar
html/status.php             new; private booking status page
includes/db.php             mysqli connection (XAMPP defaults: localhost, root, '', lagalag)
includes/helpers.php        h(), csrf_token()/csrf_check(), redirect(), flash messages
includes/booking.php        price and overlap functions (pure, unit tested)
includes/public_header.php  header markup copied from current pages (PHP pages only)
includes/public_footer.php  footer, back-to-top, mobile Reserve button
admin/login.php, logout.php
admin/dashboard.php, reservations.php, reservation.php (detail),
      accommodations.php, gallery.php, messages.php, reports.php, export.php
admin/_layout.php           AICS sidebar, top bar, page head, stat and empty helpers
admin/assets/admin.css      AICS admin-pages.css, admin-console section, recoloured
admin/assets/admin.js       sidebar toggle and confirm dialogs only
uploads/units/, uploads/gallery/   uploaded images
uploads/.htaccess           turns the PHP engine off; serves image types only
database/lagalag.sql        schema and seed data
database/create-admin.php   CLI: php database/create-admin.php <username> <password>
tests/booking_test.php      assert-based tests for includes/booking.php
images/logo.svg             new logo
.vercelignore               excludes includes/, admin/, database/, tests/
```

Every link to `services.html`, `gallery.html` and `contact.html` in every page becomes `.php`. Every Book Now link goes to `book.php`.

## Data model

```sql
admins(id, username UNIQUE, password_hash, display_name,
       failed_attempts INT DEFAULT 0, locked_until DATETIME NULL, created_at)

units(id, name, type ENUM('room','cottage'), rate DECIMAL(10,2),
      rate_basis ENUM('night','day'), capacity INT, description TEXT,
      amenities TEXT,            -- one per line
      photo VARCHAR(255) NULL,   -- path under uploads/ or images/
      is_active TINYINT(1) DEFAULT 1, sort_order INT DEFAULT 0)

settings(name VARCHAR(50) PRIMARY KEY, value VARCHAR(255))
      -- entrance_adult = 50, entrance_kid = 30

reservations(id, token CHAR(32) UNIQUE, unit_id FK,
      guest_name, email, phone, start_date DATE, end_date DATE,  -- end is exclusive
      adults INT, kids INT, notes TEXT NULL,
      unit_total DECIMAL(10,2), entrance_total DECIMAL(10,2), total DECIMAL(10,2),
      status ENUM('pending','confirmed','declined') DEFAULT 'pending',
      admin_note TEXT NULL, decided_at DATETIME NULL, created_at, updated_at)

messages(id, name, email, phone NULL, message TEXT, is_read TINYINT(1) DEFAULT 0, created_at)

gallery_photos(id, file_path, caption, category ENUM('nature','activities','accommodations'),
      sort_order INT DEFAULT 0, created_at)
```

Seed data:

- **Units.** Two rooms ("Wooden Room 1" and "Wooden Room 2": ₱500 per night, 4 pax, photo `woodencottage.webp`). Three open cottages ("Open Cottage A", "B" and "C": ₱200 per day, 10 pax, photo `cottage4.webp`). These are **placeholders**. The admin edits the real list.
- **Entrance fees.** As above.
- **Gallery.** The 12 photos currently hardcoded in `gallery.html`, with their existing captions and categories.
- **No admin row.** The admin account is created with `create-admin.php`, so there are no default credentials.

## Booking rules

These rules live in `includes/booking.php` and are covered by tests.

**Dates.** The stay covers `start_date` up to `end_date`, and `end_date` is not counted (it is exclusive).
- A room uses check-in and check-out dates, so nights = end − start, with at least 1.
- A cottage uses one date (day use), so end = start + 1 day.
- Start must be today or later, and no more than 365 days ahead.

**Price.**
- `unit_total` = rate × nights (or days).
- `entrance_total` = adults × entrance_adult + kids × entrance_kid, counted once per booking.
- `total` = unit_total + entrance_total.
- The server works out the price when the guest submits. The browser's estimate is display only.
- Totals are saved on the reservation, so later rate changes do not change old bookings.

**Capacity.** Requires 1 ≤ adults, 0 ≤ kids, and adults + kids ≤ unit capacity.

**Overlap.** Two ranges overlap when `a.start < b.end AND b.start < a.end`.
- Only **confirmed** reservations block dates.
- When a guest submits, the request is rejected if it overlaps a confirmed booking. The error names the booked dates.
- Pending requests may overlap each other. The admin table marks a pending request "Conflicts with confirmed #N" when that happens.

**Approve.**
1. Start a transaction.
2. Lock the unit row with `SELECT ... FOR UPDATE`.
3. Check again for overlap with confirmed bookings.
4. Confirm, or refuse with an error message.

This check makes sure two confirmed bookings can never overlap.

**Decline.** Sets the status to declined, with an optional admin note that the guest sees on the status page.

**Inactive units** are hidden from the guest pages. New requests for them are rejected. Units are never deleted, because reservations point to them. The admin deactivates them instead.

**Reports and CSV** group and filter by `start_date` (the month of the stay), not by the date the request was made.

## Guest flow (`book.php`)

The flow is server-rendered. The draft is kept in `$_SESSION`. Every step is a POST with a CSRF token, followed by a redirect. It needs no JavaScript to work. A small script only updates the live price estimate.

**Step 1: Choose.**
- Pick a unit (a pre-selected `?unit=ID` comes from View Details).
- Shows the unit's photo, description, amenities and capacity.
- Shows a month calendar rendered in PHP. Confirmed dates are greyed. Prev and next links use `?month=YYYY-MM`.
- Date fields, plus adults and kids.

**Step 2: Details.** Name, email, phone and notes. All are validated, and lengths are capped.

**Step 3: Review.**
- Shows the unit, the dates and the price breakdown table.
- On submit: insert a pending reservation with a token from `bin2hex(random_bytes(16))`.
- Then redirect to `status.php?token=...`. That page shows the reference `LMR-<id padded to 4>`.
- A message tells the guest to save the link.

**Status page (`status.php`).**
- Shows the status badge, the dates, the breakdown and any admin note.
- An unknown token gets a plain "Booking not found" page.

**Visual style.** Steps show as a three-dot progress bar in emerald. Errors appear inline under each field, plus a summary at the top.

## Admin (AICS layout, emerald)

Copy the "Admin console (2026-10)" section of AICS `ADMIN/cssfiles/admin-pages.css` (from line 2284). Copy only the rules the new pages use, plus the sidebar, top bar and login rules. Change the brand tokens:

```
--brand: #047857   --brand-strong: #065f46   --brand-soft: #ecfdf5
--focus: 0 0 0 3px rgba(4,120,87,.32)
```

Keep `--ok`, `--watch` and `--alert`. Fonts are Plus Jakarta Sans and Font Awesome 6.5.

**Sidebar groups:**
- Monitor: Dashboard, Reports.
- Manage: Reservations (badge shows the pending count), Accommodations, Gallery, Messages (badge shows the unread count).

The top bar shows the breadcrumb, date and profile chip, as in AICS.

**Status badges** always show an icon plus a word:
- Pending: watch colour, clock icon.
- Confirmed: ok colour, check icon.
- Declined: alert colour, x icon.

**Pages:**
- **Dashboard.** Three stat cards: pending requests, unread messages, arrivals in the next 7 days. Below them, the five newest pending requests and the upcoming arrivals list.
- **Reservations.** A table with search (name, email, reference), status filter and date-range filter. Approve and Decline buttons on each row, sent by POST with CSRF. Paginate at 20 rows. Each row links to the detail page.
- **Accommodations.** A table of units with photo thumbnails. Add and edit form, active toggle, and an entrance fees form.
- **Gallery.** A grid of thumbnails, an upload form (file, caption, category) and a delete button with a confirm step.
- **Messages.** A list with unread rows in bold. Opening a message marks it read. Messages can be deleted.
- **Reports.** A table of the last 12 months: counts of pending, confirmed and declined bookings, each with a plain CSS bar. Export CSV sends the reservations in a date range through `fputcsv`.

Every list has an empty state (icon, title, hint). Every action ends in a flash message for success or error.

## Security (not optional)

- All SQL uses prepared statements.
- All output is escaped with `h()` (`htmlspecialchars`, `ENT_QUOTES`, UTF-8).
- Every POST checks a CSRF token. Admin actions are POST only; GET requests never change data.
- Login:
  - `password_verify`, then `session_regenerate_id(true)` after login.
  - Five failed attempts lock the account for 15 minutes (`failed_attempts`, `locked_until`).
  - Session cookie set to `HttpOnly` and `SameSite=Lax`.
- Every admin page except the login page checks for a session.
- Uploads:
  - Only `jpg`, `png` and `webp` are accepted, checked with `finfo` and `getimagesize`.
  - Max 5 MB.
  - Saved under a random name with an extension taken from the detected type.
  - `uploads/.htaccess` turns off PHP and denies every other file type.
- CSV export: cells that start with `= + - @` get a leading `'`, so spreadsheet apps don't run them as formulas.
- The status page looks up bookings by 128-bit token only, never by numeric id.

## Logo

Codex CLI is already configured with `gpt-6.1-sol` at `xhigh` reasoning. Run it once with a workspace sandbox:

```
codex exec -m gpt-6.1-sol -c model_reasoning_effort="xhigh" --sandbox workspace-write \
  -C "<project folder>" "<brief>"
```

**Brief.** Write `images/logo.svg`: a flat mark showing mountain ridges, with a sun or leaf accent, in emerald (#047857, #065f46) on cream (#fdfbf5). Next to it, the wordmark "LAGALAG" with a small "MOUNTAIN RESORT" line. Also write `images/logo-mark.svg` (the mark only, square, for the favicon and the collapsed sidebar). Use only plain SVG shapes: no embedded raster images and no external fonts (text converted to paths, or a system serif fallback).

**Where it is used:**
- It replaces the arrow icon in every public header.
- It goes in the admin sidebar and on the login card.
- The mark is the favicon on all pages.

The builder views the result before using it, and asks Codex for a second try if it looks wrong.

## Testing

- `tests/booking_test.php` is run with `C:\xampp\php\php.exe tests/booking_test.php`. It covers:
  - nights and days counts
  - price totals
  - capacity limits
  - overlap edge cases (same-day turnover is allowed, a stay inside another stay, identical ranges)
  - date limits
- Manual demo checklist, run at the end in a browser:
  1. A guest books Wooden Room 1 for Dec 10–12.
  2. The status link shows Pending.
  3. The admin approves it.
  4. The status shows Confirmed.
  5. The calendar greys out Dec 10–11.
  6. A second guest trying Dec 11–13 is rejected.
  7. A message, a gallery upload, a rate change and the CSV export all work.
- Check the pages at mobile width (375 px).

## Docs

`README.md` gets three additions:
- Local setup steps: junction, import SQL, `create-admin.php`, URL.
- A note that the Vercel link shows only the static brochure.
- A new entry in its AI-tools section for Claude Code (planning and build) and Codex (logo), to match the existing format.

## Left to the builder

- Exact copy, icons and spacing, within the styles above.
- How much of the AICS CSS to copy, as long as the result looks the same.
- Whether `public_header.php` takes the active page as a parameter.
- Calendar month range: from the current month up to 12 months ahead.
