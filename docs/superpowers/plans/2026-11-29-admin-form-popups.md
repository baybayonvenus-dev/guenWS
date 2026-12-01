# Admin Form Popups Implementation Plan

> Execute inline through the user-requested `agy` CLI with `gemini-4-hydrogen-xhigh` and `xhigh` effort. User explicitly requested immediate implementation; no further approval is needed.

**Goal:** Turn Accommodation, Entrance Fees and CSV Export forms into matching popups and polish both tables.

**Architecture:** Reuse the existing `.adm-modal` markup and `[data-modal-open]`/`[data-modal-close]` JavaScript. Preserve the newer Gallery implementation, PHP 8.0, route/form contracts and all unrelated files. No dependencies or database changes.

- [x] Read the current implementation and Gallery pattern; back up current admin files; run baseline (99 passing checks).
- [x] Add focused regression tests to `tests/admin_ui_test.php` for dialog states, GET fallback, edit prefill, validation, CSV route and table totals.
- [x] Run the new tests and confirm expected failures before implementation.
- [x] Have Antigravity implement the approved design in `admin/accommodations.php`, `admin/reports.php`, `admin/assets/admin.css`, and `admin/assets/admin.js` only.
- [x] Keep ordinary form POSTs and dynamic edit data; preserve invalid values inside open dialogs. Keep `.adm-modal` under `.content-wrap` so scoped tokens remain available.
- [x] Make Add-after-edit safe, and add necessary initial focus/Tab containment/return-focus support without breaking existing Gallery popups.
- [x] Polish inventory rows and the full-width monthly table, using actual values and exact footer sums.
- [x] Run `C:\xampp\php\php.exe tests\admin_ui_test.php`, all existing `tests/*_test.php` sequentially, PHP lint on modified templates, and `node --check admin/assets/admin.js`.
- [x] Review exact changes against the fresh backup, inspect the popups in the browser when available, then document verified results.
