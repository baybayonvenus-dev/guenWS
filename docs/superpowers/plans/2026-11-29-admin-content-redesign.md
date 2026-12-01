# Admin Content Redesign Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans inline, with the user-requested Antigravity CLI as implementer. Steps use checkbox syntax for tracking. The user explicitly requested execution now with `agy` and Hydrogen extra-high; no further execution-choice prompt is needed.

**Goal:** Upgrade content inside Dashboard, Reports, Reservations, Accommodations, Gallery, and Messages while retaining the existing sidebar.

**Architecture:** Keep the server-rendered PHP pages and their existing action/data contracts. Apply a shared content design system and page-specific layouts through the six approved prompts in `docs/uiux/2026-11-29-admin-content-prompts.md`. Execute through `agy --model gemini-4-hydrogen-xhigh --effort xhigh --mode auto`, then inspect the resulting files independently.

**Tech Stack:** PHP 8.0.30, MariaDB, existing CSS, Font Awesome, vanilla JavaScript. No new dependencies or build step.

## Global Constraints

- The sidebar, topbar, public website, authentication screens, database, and booking business rules retain their current behavior and appearance.
- Preserve CSRF fields, authentication checks, escaping, POST names, GET filters, pagination, conflict checks, routes, upload limits, and PHP 8.0 compatibility.
- Use actual existing data; do not invent analytics.
- Server-rendered forms and navigation remain usable without JavaScript; previews and confirmation dialogs keep their existing JavaScript dependency.
- Improve keyboard focus, error associations, responsive layouts, and reduced-motion support.
- Work in this downloaded folder. Git/worktrees/commits do not apply because there is no Git repository. Original admin files and a hash manifest are backed up at `C:\Users\janna\AppData\Local\Temp\lagalag-admin-before-ceda71e7`.
- The existing eight test files (85 checks) and 12 admin PHP syntax checks passed before implementation. Use those tests and meaningful rendering/behavior checks; do not add tests that only mirror decorative markup.
- Never read or output mail configuration, secrets, email outboxes, or actual private guest records in CLI logs.

## File responsibilities

| File | Responsibility |
| --- | --- |
| `admin/_layout.php` | Content helpers only: optional links on stats, optional empty-state action. Keep `admin_page_start()` and shell intact. |
| `admin/assets/admin.css` | Consolidated, content-scoped visual system, page layouts, responsive rules, focus and motion. Preserve shell/login rules. |
| `admin/assets/admin.js` | Existing sidebar behavior, submitter-aware confirmation, and safe image-preview URL cleanup. |
| `admin/dashboard.php` | Actual summary counts and request/arrival queues. |
| `admin/reports.php` | Accessible chart and exact table from actual monthly counts; CSV form. |
| `admin/reservations.php`, `admin/reservation.php` | Search/status/date controls, worklist, guest/stay/pricing decision content. |
| `admin/accommodations.php` | Inventory, editor, upload preview, validation associations, fees. |
| `admin/gallery.php` | Upload and photo library, visible accessible validation. |
| `admin/messages.php` | Inbox and message reader; existing read-on-open/mailto/delete behavior. |

## Task 1: Apply shared content contract and Dashboard

**Consumes:** Existing `admin_page_head()`, `admin_stat()`, `admin_empty()`, `$stats`, `$pending`, `$arrivals`.
**Produces:** Content-scoped CSS and backward-compatible optional helper arguments:

```php
function admin_stat(string $icon, string $label, string $value, string $tone, string $hint = '', string $href = ''): void
function admin_empty(string $icon, string $title, string $hint = '', string $actionHtml = ''): void
```

- [ ] Have Antigravity read the approved spec and prompt pack and execute the shared contract followed by Prompt 1.
- [ ] Render optional stat links using escaped `href` and preserve existing unlinked call sites; use `admin_stat('fa-envelope', 'Unread messages', (string) $stats['unread'], 'brand', 'From the contact form', 'messages.php')` as the interface contract.
- [ ] Inspect Dashboard layout, actual links, empty states, scoped CSS, and unchanged shell.

## Task 2: Implement Reports

**Files:** `admin/reports.php`, `admin/assets/admin.css`. **Consumes:** Existing `$months`, `$max`, `$totals`. **Produces:** Server-rendered chart/table and existing CSV form.

- [ ] Execute Prompt 2. Chart segment scale uses `round($count / $max * 100, 1)` against one common baseline; zero-count months stay truthful.
- [ ] Keep `GET export.php`, inputs `from`/`to`, and actual reservation-count labels. Check chart/table agreement and internal overflow.

## Task 3: Implement Reservations list/detail

**Files:** `admin/reservations.php`, `admin/reservation.php`, content CSS and confirmation JS. **Consumes:** Existing search results, filter query helper, reservation record. **Produces:** Structured filters/worklist and decision view, preserving all action contracts.

- [ ] Execute Prompt 3. Preserve `q,status,from,to,page`, `csrf,id,return,action,note` and disabled approval for conflicts.
- [ ] Keep confirmation at form submission, selecting `event.submitter?.dataset.confirm || form.dataset.confirm`; only cancel submission when confirmation returns false. Preserve each submitter's action value.
- [ ] Verify empty filtered state, Details links, conflict explanation, and guest status route.

## Task 4: Implement Accommodations

**Files:** `admin/accommodations.php`, content CSS and preview JS. **Consumes:** `$units`, `$form`, `$errors`, `$fees`, existing POST handlers. **Produces:** Inventory, editor and fee content.

- [ ] Execute Prompt 4. Preserve `?edit=id#unit-form`, all existing field names and form encodings.
- [ ] For every actual field error render `id="err-field"` and connect the associated control using `aria-invalid="true" aria-describedby="err-field"`; never duplicate IDs.
- [ ] Preserve image preview as progressive enhancement; revoke replaced object URLs. Confirm entrance-fee explanatory copy against existing price behavior.

## Task 5: Implement Gallery and Messages

**Files:** `admin/gallery.php`, `admin/messages.php`, content CSS. **Consumes:** Actual photos/categories, messages/open-message state. **Produces:** Responsive media studio and inbox/reader.

- [ ] Execute Prompt 5. Preserve native file input, upload/delete actions, MAX_FILE_SIZE, CSRF, caption alt text and all validation messages.
- [ ] Execute Prompt 6. Keep server-side read-on-open and existing mailto reply; derive displayed unread count from `$messages` only.
- [ ] Check reader-first stacking on smaller screens and all empty states.

## Task 6: Independent verification and completion

- [ ] Compare modified files with the backup using `git diff --no-index <backup-file> <current-file>` (exit 1 indicates differences, not a test failure). Check that all changes are within the approved file set and that `admin_page_start()` is identical.
- [ ] Run `C:\xampp\php\php.exe -l` on all admin PHP files; expect 12 syntax passes.
- [ ] Run each `tests/*_test.php` sequentially using `C:\xampp\php\php.exe`; expect all existing 85 checks to pass. Database tests use the separate `lagalag_test` database.
- [ ] Run `node --check admin/assets/admin.js`; expect exit 0.
- [ ] Use local HTTP rendering with a test session to verify all six pages plus detail/edit/open states without creating or deleting actual guest records.
- [ ] Use the available browser/native UI to inspect desktop and narrow screens if accessible. Report visual limits accurately if the browser host remains unavailable.
- [ ] Request a read-only code review against the original backup, fix material findings, and rerun only checks affected by fixes.
- [ ] Mark this plan/spec complete and report the result with verification evidence and any remaining limit.
