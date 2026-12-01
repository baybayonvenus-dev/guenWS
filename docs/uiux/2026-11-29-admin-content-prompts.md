# Lagalag Admin Console — Content-Only UI/UX Redesign Specification & Implementation Prompts

## 1. Exact Scope and Architectural Boundaries

This specification governs a content-only UI/UX upgrade inside the six existing tabs of the Lagalag Mountain Resort admin console, based on docs/uiux/2026-11-29-admin-content-brief.md.

**In scope (inside `.content-wrap` only):**
- admin/dashboard.php
- admin/reports.php
- admin/reservations.php and admin/reservation.php
- admin/accommodations.php
- admin/gallery.php
- admin/messages.php
- Content-only helpers in admin/_layout.php, `.content-wrap`-scoped styles in admin/assets/admin.css, and progressive enhancements in admin/assets/admin.js.

**Explicitly unchanged:**
- `admin_page_start()` shell markup (`aside.sidebar`, `header.top-nav`, `#overlay`, `.top-crumbs`, `.top-nav-right`) and all sidebar/topbar styles, grouping (`Monitor`, `Manage`, `Site`), badges, collapse behavior, and widths.
- Login screens (`.admin-login-page`), public website pages (`html/`), PHP includes/queries, database schema, mail config, CSRF/auth checks, POST/GET parameter contracts, and PHP 8.0 compatibility.

**Shared Content Helper Changes (admin/_layout.php):**
Keep `admin_page_start()`, `admin_page_end()`, `status_badge()`, and `stay_label()` functionally identical. Make the following backward-compatible content helper adjustments below `admin_page_start()`:
1. `admin_stat(string $icon, string $label, string $value, string $tone, string $hint = '', string $href = '')`: when `$href !== ''`, render the stat card as an interactive `<a class="adm-stat adm-stat-link tone-...">` with a subtle trailing arrow icon so Dashboard triage counts link directly to their queues without JavaScript.
2. `admin_empty(string $icon, string $title, string $hint = '', string $actionHtml = '')`: optional action slot (e.g., `Clear filters` when search results are empty).
3. Style `admin_page_head()` calmly via CSS (quiet icon badge + bottom hairline rule instead of a loud 52px emerald block).

---

## 2. Shared Content-Only Visual Contract

**Design Thesis:** An operational editorial workspace—warm off-white stone surfaces, dark slate-forest typography, thin dividers, restrained emerald actions matching the sidebar (`#047857`), and purpose-built layouts per tab. No marketing hero banners, no dashboard bento mosaics, no fabricated trends, and no fake interactive controls.

**CSS Scoping & Consolidation (admin/assets/admin.css):**
- Preserve existing login, shell, sidebar, topbar, and their responsive rules exactly. Locate rules by selectors and semantic sections rather than line numbers.
- Consolidate the Lagalag content rules, including `.adm-board`, `.adm-user-table`, and `.dashboard-tab-*` leftovers only after verifying whether they are used. Replace inline page styles with explicit content classes.
- Scope all new tokens and layout rules strictly under `.admin-app-page .content-wrap` and page wrapper classes (`.adm-dash`, `.adm-reports`, `.adm-reservations`, `.adm-res-detail`, `.adm-accom`, `.adm-gallery`, `.adm-messages`).
- To apply a warm off-white backdrop inside `.content-wrap` without editing `.main-content` or `admin_page_start()`, set:
  `max-width: none; width: 100%; min-height: calc(100svh - var(--header-height)); align-content: start; background: var(--cw-canvas); padding: 24px max(24px, calc((100% - 1392px) / 2));` Preserve the shell's actual header height and use responsive padding on phones.

**Tokens (defined on `.admin-app-page .content-wrap`):**
- **Surfaces:** `--cw-canvas: #f6f4ef` (warm paper backdrop); `--cw-surface: #fffefb` (panel/card); `--cw-surface-alt: #f1ede4` (table headers, inset wells, message body); `--cw-surface-hover: #f8f5ee`.
- **Borders:** `--cw-border: #e3ddd2`; `--cw-border-strong: #cfc7b8`.
- **Ink:** `--cw-ink: #16221d` (headings/values); `--cw-ink-2: #44504a` (labels/body); `--cw-ink-3: #64706a` (metadata/hints). Apply `font-variant-numeric: tabular-nums` to all KPIs, dates, counts, references, and money columns.
- **Restrained Actions & Semantic Status:** `--cw-brand: #047857`, `--cw-brand-strong: #065f46`, `--cw-brand-soft: #ecfdf5`; status tones (`--ok: #157f3d`, `--watch: #a15c07`, `--alert: #b42318` and soft tints) must always combine icon + text word + color.
- **Typography & Geometry:** Retain existing loaded `Plus Jakarta Sans` / `Inter`. Editorial page head: 38px soft-tinted `.adm-page-icon`, `clamp(21px, 2vw, 26px)` `h1`, 14px purpose subtitle, `padding-bottom: 16px`, `1px solid var(--cw-border)` bottom divider. Panel radius `14px`, control/table radius `10px`, pill radius `999px`.
- **Grid Fix:** `.panel-grid` currently lacks `display: grid` in `admin.css` (only `gap: 18px` exists), causing every multi-panel view to stack vertically. Define responsive grid templates per page so side-by-side workspaces actually work.
- **Zero-JS & Motion Rules:** Every view, form, filter, preview container, and detail flow must be completely usable without JavaScript. `admin.js` only progressively enhances confirmation dialogs (`[data-confirm]`) and image preview/filename feedback. Honor `@media (prefers-reduced-motion: reduce)` by disabling transitions/animations.
- **Responsive Targets:** `1440px` (full multi-column workspace), `1024px` (sidebar + 760px content; collapse cramped side-by-side splits where noted), `768px` and `390px` (single-column stack, >=40px tap targets, horizontal scroll constrained exclusively to `.table-wrap`).

---

## 3. Six UI/UX Implementation Prompts

### Prompt 1 — Dashboard (admin/dashboard.php)

> **Goal:** Upgrade the Dashboard inside `.content-wrap` into a focused daily triage desk using only existing PHP data (`$stats`, `$pending`, `$arrivals`).
>
> **Files to edit:** admin/dashboard.php, admin/_layout.php (`admin_stat` optional `$href`), admin/assets/admin.css.
>
> **Preserve exact data & routes:** Keep `$today = date('Y-m-d')`, `$stats = dashboard_stats($today)` (`pending`, `unread`, `arrivals`), `$pending = latest_pending(5)`, `$arrivals = upcoming_arrivals($today, 7)`, `reference_code((int) $r['id'])`, `stay_label($r)`, and links to `reservations.php?status=pending`, `reservations.php?status=confirmed`, `messages.php`, and `reservation.php?id=`. Do not invent a recent-messages feed or extra queries.
>
> **Layout & Information Hierarchy:**
> 1. Render `admin_page_head('fa-gauge-high', 'Dashboard', 'What needs your attention today', ...)` with the quiet editorial header and solid emerald `Review requests` CTA (`reservations.php?status=pending`).
> 2. Wrap the page in `<div class="adm-dash">`. Render the 3-up triage KPI row (`.adm-stat-grid`) using the enhanced `admin_stat(..., $href)` so each tile is a keyboard-accessible navigation card: `Pending requests` (`watch` when > 0 else `neutral`, links to `reservations.php?status=pending`), `Unread messages` (`brand` when > 0 else `neutral`, links to `messages.php`), and `Arrivals next 7 days` (`ok`, links to `reservations.php?status=confirmed`).
> 3. Implement an asymmetric two-column operational workspace (`.adm-dash-grid`: `minmax(0, 1.15fr) minmax(0, 1fr)` at `>= 1024px`, `align-items: start`):
>    - **Left panel — Newest requests (`$pending`):** Give the header a count badge when pending > 0 plus `See all`. Display each item as a scannable queue row linking to `reservation.php?id=...` showing guest name, monospace/tabular reference pill (`LMR-...`), unit name, and `stay_label($r)` with a clear trailing chevron/open cue.
>    - **Right panel — Upcoming arrivals (`$arrivals`):** Style distinctly as an arrival manifest (warm-alt date/guest count pill on the left or right, unit name, `stay_label($r)`, and total guest count `(int) $r['adults'] + (int) $r['kids']`).
>    - Keep existing `admin_empty()` calls for empty queues.
>
> **Responsive & Accessibility:** Stack `.adm-dash-grid` to 1 column at `<= 1023px`; on `390px` collapse `.adm-stat-grid` cleanly to 1 or 2 balanced columns without truncating numbers. Ensure linked `.adm-stat-link` cards have visible `:focus-visible` emerald outlines and descriptive text.
>
> **Acceptance Criteria:** (1) Sidebar/topbar untouched. (2) All 3 stat tiles link accurately with zero JS. (3) Pending queue and arrivals manifest render side-by-side at `1440px` and `1024px` and stack cleanly at `768px` and `390px`. (4) Zero fabricated counts or message snippets.

---

### Prompt 2 — Reports (admin/reports.php)

> **Goal:** Upgrade Reports into a truthful reservation-count ledger featuring a server-rendered accessible 12-month bar chart, the exact monthly breakdown table, and a clean CSV export panel.
>
> **Files to edit:** admin/reports.php, admin/assets/admin.css.
>
> **Preserve exact data & routes:** Keep `monthly_counts(date('Y-m-d'))` (`$months`: 5 back, current month, 6 ahead; keys `month`, `confirmed`, `pending`, `declined`), `$max`, `$totals`, and the `GET export.php` form (`from` defaulting to `date('Y-m-01')`, `to` defaulting to `date('Y-m-t')`). Label everything truthfully as **reservation counts by stay month**—never revenue, occupancy, or percentage growth.
>
> **Layout & Information Hierarchy:**
> 1. Render `admin_page_head('fa-chart-column', 'Reports', 'Monthly reservation counts and CSV export')`.
> 2. Summary row (`.adm-stat-grid`): retain the 3 status totals (`Confirmed`, `Pending`, `Declined`) for the 12-month window and add a fourth visibly derived neutral tile `Total in window` (`array_sum($totals)`).
> 3. **12-Month Accessible Chart Panel (full width, chronological `$months` order):** Build a pure HTML/CSS stacked vertical column chart inside a `<figure class="adm-chart-card">` with `<figcaption>` ("Reservation counts by stay start month — 5 months back, current month, 6 ahead"). Show an inline legend with shape/icon + label for `Confirmed` (`--ok`), `Pending` (`--watch`), and `Declined` (`--alert`). For each month `$m`, compute `$monthTotal = $m['confirmed'] + $m['pending'] + $m['declined']`, render stacked bar segments scaled proportionally to `$max` (using exact percentage heights `round($count / $max * 100, 1)%`), print the numeric `$monthTotal` above each bar, highlight `$m['month'] === date('Y-m')` with an `is-current` ring/label (`Now`), and include an `sr-only` text summary per column (`"Nov 2026: X confirmed, Y pending, Z declined"`). Zero JS required.
> 4. **Lower Split (`.adm-reports-grid`: `minmax(0, 1.45fr) minmax(290px, 0.9fr)` at `>= 1024px`):**
>    - Left: Exact monthly breakdown `<table>` inside `.table-wrap` (`array_reverse($months)` or chronological—keep exact numbers for `Month`, `Confirmed`, `Pending`, `Declined`, `Total` with `tabular-nums` and right-aligned numeric columns; mark current month with a compact `Current` pill).
>    - Right: `Export bookings` panel with warm-inset explanation (`Downloads every booking whose stay starts in the range as CSV`), labeled `From` (`#from`) and `To` (`#to`) inputs without inline CSS, and full-width emerald `Download CSV` submit button.
>
> **Responsive & Accessibility:** On `<= 767px`, allow the 12-column chart track to stay compact or scroll horizontally inside a local `.table-wrap` container while keeping legend and headers stationary. Every bar column and table row reads completely via screen reader without CSS bars alone.
>
> **Acceptance Criteria:** (1) Chart counts and table numbers match `$months` identically. (2) Zero JS required for chart, table, or CSV download. (3) No revenue/occupancy wording anywhere. (4) Clean layout across `1440`, `1024`, `768`, and `390px`.

---

### Prompt 3 — Reservations List & Detail (admin/reservations.php, admin/reservation.php)

> **Goal:** Upgrade both the Reservations queue and the Reservation detail dossier for rapid, conflict-safe approval decisions.
>
> **Files to edit:** admin/reservations.php, admin/reservation.php, admin/_layout.php (`admin_empty` optional `$actionHtml`), admin/assets/admin.css, admin/assets/admin.js.
>
> **Preserve exact data & routes:** Keep all `GET` filter params (`q`, `status`, `from`, `to`, `page`), `$statuses` chips, `$returnUrl`, `RESERVATIONS_PER_PAGE`, `POST reservation.php` (`csrf_field()`, `id`, `return`, `action=approve|decline`, `note`), `conflict_id` disabled approval logic, and `../html/status.php?token=` link. Use only keys already accessed on each page.
>
> **Layout & Controls — List (admin/reservations.php):**
> 1. Replace the cramped filter bar with a structured two-tier toolbar: top row = status filter chips (`All`, `Pending`, `Confirmed`, `Declined` with `aria-current="true"`) + result count pill (`N bookings`); second row = `role="search"` form with wide search input (`q`), **visibly labeled** `From` and `To` date fields (eliminating ambiguous unlabeled date inputs), `Search` submit, and `Clear` link when active.
> 2. Bookings table inside `.table-wrap`: keep Reference (`LMR-...` + requested date), Guest (initials badge, `Account` chip when `guest_id !== null`, email), Stay (unit thumbnail, name, `stay_label($r)`, night/day count, guest count), Total (`tabular-nums`), Status (`status_badge` + `.adm-conflict-note` class replacing inline `style="..."` when `conflict_id !== null`), and Actions (pending rows show `Approve`—disabled with clear `title` if conflicting—confirmed `Decline`, plus a `Details` link to `reservation.php?id=...` so admins can inspect guest notes before deciding).
> 3. Empty filtered state passes a `Clear filters` button to `admin_empty()`. Keep `.adm-pager` footer intact.
>
> **Layout & Controls — Detail (admin/reservation.php):**
> 1. Enable true asymmetric 2-column `.adm-detail-grid-layout` (`minmax(0, 1.35fr) minmax(300px, 0.95fr)` at `>= 1024px`):
>    - **Left (`Guest and stay`):** Header with `status_badge`, prominent `.alert.alert-warning` banner when `conflict_id !== null` linking to the conflicting booking, clean bordered `<dl class="adm-detail-grid">` (`Guest`, `Contact` with `mailto:`/`tel:`, `Accommodation`, `Date(s)`, `Guests`, `Guest notes` in a warm-alt inset block, plus `Decided` and `Note to guest` when present), and `Open guest status page` secondary button.
>    - **Right (`Price & Decision`):** Clean pricing ledger table (`unit_total`, `entrance_total`, bold `Total` with `tabular-nums`), followed when `status === 'pending'` by the `Note to guest` textarea (`#note`, `maxlength="1000"`) and `Approve` / `Decline` buttons. When `conflict_id !== null`, keep `Approve` `disabled` and show an explicit explanatory hint underneath.
> 2. Replace the inline `onclick="return confirm(...)"` on the Decline button with `data-confirm="Decline <?= h($ref) ?>?"` and handle it through the form submit event's submitter in `admin.js`. Cover mouse and keyboard submission, preserve the clicked button's action value, avoid duplicate confirmations, and retain ordinary server-side submission without JS.
>
> **Responsive & Accessibility:** Stack detail panels and filter rows cleanly below `1024px`; ensure all buttons/chips meet `>= 40px` touch height; limit horizontal scrolling strictly to `.table-wrap`.
>
> **Acceptance Criteria:** (1) Filters, pagination, `return` redirect, approval/decline POSTs, and conflict locks work identically with and without JS. (2) Date inputs have visible `From`/`To` labels. (3) Inline styles and inline `onclick` removed.

---

### Prompt 4 — Accommodations (admin/accommodations.php)

> **Goal:** Upgrade Accommodations into a cohesive inventory catalog paired with a structured unit editor and entrance-fee card.
>
> **Files to edit:** admin/accommodations.php, admin/assets/admin.css, admin/assets/admin.js.
>
> **Preserve exact data & routes:** Keep `all_units()`, `entrance_fees()`, `?edit=<id>#unit-form`, `POST` actions `save` (`id`, `name`, `type`, `rate`, `capacity`, `description`, `amenities`, `photo`, `is_active`, `MAX_FILE_SIZE`) and `fees` (`entrance_adult`, `entrance_kid`), `csrf_field()`, `unit_errors()`, `admin_field_error()`, and `data-preview="photo-preview"`.
>
> **Layout & Information Hierarchy:**
> 1. **Top panel — Rooms and cottages (`$units`):** Keep semantic table inside `.table-wrap` with `Photo`, `Name` (and `Overnight room` / `Day-use cottage`), tabular `Rate`, `Capacity`, `Shown to guests` (`Active` / `Hidden` pill), and `Edit` link. When `$editId === (int) $u['id']`, apply `.is-editing` row highlight and show an `Editing` status indicator next to the button so admins always see which record is loaded below.
> 2. **Lower asymmetric 2-column workspace (`.adm-accom-grid`: `minmax(0, 1.45fr) minmax(290px, 0.85fr)` at `>= 1024px`, `align-items: start`):**
>    - **Left (`#unit-form`):** Organize fields cleanly into logical groups: (a) Name + Type + Rate + Capacity, (b) Description + Amenities (`one per line`), (c) Photo upload input paired beside a framed `.adm-preview-frame` showing `#photo-preview` (hidden when empty unless JS populates it or an existing photo is saved), (d) properly styled `.adm-checkbox` control (`Show to guests and accept bookings`—remove inline styles), and (e) sticky/clear primary submit + `Cancel` button when editing.
>    - **Right (`Entrance fees`):** Dedicated warm-accented settings card explaining `Charged once per booking, per guest. Changes apply to new bookings only`, with stacked `Adult (₱)` and `Kid (₱)` numeric inputs and `Save fees` button.
>
> **Accessibility & JS Enhancement:** Enhance `admin_field_error()` and input attributes so fields present in `$errors` include `aria-invalid="true"` and `aria-describedby="err-..."`. Enhance `admin.js` file-preview handler cleanly (revoke old `objectURL` and show optional filename metadata) while remaining 100% functional without JS.
>
> **Acceptance Criteria:** (1) Creating, editing, toggling `is_active`, uploading <= 5 MB photo, and saving entrance fees work identically with/without JS. (2) Active edit row is visibly highlighted. (3) Validation errors link programmatically via `aria-describedby`. (4) Clean stacking at `<= 1023px`, `768px`, and `390px`.

---

### Prompt 5 — Gallery (admin/gallery.php)

> **Goal:** Upgrade Gallery into a curated two-zone media studio separating the real upload form from the photo library grid.
>
> **Files to edit:** admin/gallery.php, admin/assets/admin.css.
>
> **Preserve exact data & routes:** Keep `GALLERY_CATEGORIES`, `$photos = gallery_photos()`, `POST` actions `upload` (`photo`, `caption`, `subtitle`, `category`, `MAX_FILE_SIZE`) and `delete` (`id`, `data-confirm="Delete this photo?"`), `$errors` (`photo`, `caption`, `subtitle`, `category`), `$old`, and `View gallery` header button (`../html/gallery.php`).
>
> **Layout & Information Hierarchy:**
> 1. Use a responsive studio layout (`.adm-gallery-studio`: `minmax(320px, 0.9fr) minmax(0, 1.75fr)` at `>= 1120px`, stacking `Upload a photo` above `Photos` at `<= 1119px` so `1024px`, `768px`, and `390px` remain spacious).
> 2. **Upload panel:** Remove inline grid/margin styles. Present the real native `<input type="file" id="photo" ... data-preview="gallery-preview">` inside a clean warm-bordered `.adm-upload-well` paired with `#gallery-preview` (no fake drag-and-drop JS box!). Display validation errors `<p class="adm-field-error">` consistently for ALL four `$errors` keys (`photo`, `caption`, `subtitle`, `category`—currently `subtitle` and `category` highlight the field without showing the error text) and bind `aria-invalid="true"` / `aria-describedby`.
> 3. **Photos grid:** Keep count pill (`N photos`) in `.panel-head`. Upgrade `.adm-gallery-grid` to `repeat(auto-fill, minmax(230px, 1fr))` with clean `3/2` framed thumbnails (`loading="lazy"`), clear caption hierarchy, optional subtitle, restrained category pill (`GALLERY_CATEGORIES`), and a subtle bottom hairline footer housing the confirmed `Delete` button.
>
> **Responsive & Accessibility:** On `390px`, gallery cards span full single-column width (`minmax(min(100%, 230px), 1fr)`). Ensure `alt="<?= h($p['caption']) ?>"` remains intact and Delete triggers native `confirm()` via `admin.js` `data-confirm`.
>
> **Acceptance Criteria:** (1) Upload works with zero JS; preview appears seamlessly with JS. (2) All 4 validation error keys display accessible messages. (3) Delete still confirms and removes photo. (4) No fake upload dropzone or pretend client-side category filters.

---

### Prompt 6 — Messages (admin/messages.php)

> **Goal:** Upgrade Messages into an authentic master-detail inbox and reader workspace that preserves server-side read-on-open behavior.
>
> **Files to edit:** admin/messages.php, admin/assets/admin.css.
>
> **Preserve exact data & routes:** Keep `$openId = (int) ($_GET['id'] ?? 0)`, `open_message($openId)` (which marks the opened message read before listing), `$messages = list_messages()`, `POST action=delete` (`id`, `data-confirm="Delete this message?"`), and the `mailto:` reply link (`Re: your message to Lagalag Mountain Resort`). Never imply email is sent inside the app.
>
> **Layout & Information Hierarchy:**
> 1. Derive `$unreadCount` visibly from `$messages` (`count(array_filter($messages, static fn(array $m): bool => (int) $m['is_read'] === 0))`) to show alongside total messages in the Inbox header (`N unread · M total` when unread > 0).
> 2. **When no message is open (`$open === null`):** Render a clean full-width Inbox table inside `.table-wrap` (`From`, `Message`, `Received`, `Open`). Give unread rows (`is_read === 0`) a clear left emerald/warm indicator bar, soft warm tint, bold sender name, and `New` badge.
> 3. **When a message is open (`$open !== null`):** Wrap in `.adm-msg-split` (`minmax(320px, 0.95fr) minmax(0, 1.35fr)` at `>= 1100px`): place Inbox on the left (highlighting the row where `(int) $m['id'] === $openId` with `.is-active-msg` and `aria-current="true"` on its link) and the **Message Reader** sticky on the right. Below `1100px`, show the Message Reader first with its `All messages` link (`messages.php`), followed by the Inbox.
> 4. **Message Reader polish:** Replace inline styles on the body block with `.adm-msg-body` (warm `--cw-surface-alt` surface, `1px solid var(--cw-border)`, `white-space: pre-line`, comfortable `68ch` line measure). Group `Email` (`mailto:`), `Phone`, and `Received` in a compact metadata strip. Place `Reply by email` (`mailto:`) with a short truthful note (`Opens your email app`) alongside the confirmed `Delete` form.
>
> **Responsive & Accessibility:** Ensure horizontal table scrolling is bounded strictly inside `.table-wrap` on `390px`/`768px`, and `All messages`, `Open`, `Reply by email`, and `Delete` meet accessible focus and `>= 36–44px` target sizing.
>
> **Acceptance Criteria:** (1) Clicking `Open` reloads `messages.php?id=X`, marks read server-side, highlights the active thread, and updates sidebar/unread badge accurately. (2) `Reply by email` uses `mailto:` truthfully. (3) Delete confirms and removes the message. (4) Works identically without JS.

---

## 4. Implementation and Verification Checklist

1. **Sequential Execution Order:**
   - Step 1: Update admin/_layout.php content helpers, consolidate/scope content tokens and grid rules in admin/assets/admin.css, and add `[data-confirm]` button + clean preview support in admin/assets/admin.js.
   - Steps 2–7: Implement Prompts 1 through 6 sequentially (`dashboard.php` -> `reports.php` -> `reservations.php` & `reservation.php` -> `accommodations.php` -> `gallery.php` -> `messages.php`).
2. **Code & Syntax Verification:**
   - Run `php -l` on every modified PHP file (`_layout.php`, `dashboard.php`, `reports.php`, `reservations.php`, `reservation.php`, `accommodations.php`, `gallery.php`, `messages.php`).
   - Confirm zero edits to `admin_page_start()` HTML, sidebar/topbar CSS, login CSS, `includes/`, `config/`, or public pages.
3. **Functional & Zero-JS Verification:**
   - Test with JavaScript **disabled**: Dashboard links, Reports chart + CSV export, Reservations filters/pagination/approve/decline, Accommodations add/edit/fees, Gallery upload/delete, Messages open-marks-read/mailto/delete.
   - Re-enable JavaScript and verify `data-confirm` dialogs (including Decline on `reservation.php`) and live image previews (`accommodations.php`, `gallery.php`).
4. **Responsive & Accessibility Verification:**
   - Visually inspect all six tabs (including `reservation.php?id=` and `messages.php?id=`) at `1440px`, `1024px`, `768px`, and `390px`.
   - Verify keyboard-only navigation (`Tab`, `Enter`, `Space`), visible `:focus-visible` outlines, icon+text status labels, `aria-invalid`/`aria-describedby` on form errors, `prefers-reduced-motion`, and zero horizontal overflow outside `.table-wrap`.
