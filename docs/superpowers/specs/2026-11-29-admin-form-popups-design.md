# Accommodation and Reports popups

Date: 2026-11-29
Status: user requested immediate implementation using the established Gallery popup design.

## Approved direction

Keep the current emerald-and-ivory design. Replace the large inline Accommodation add/edit and Entrance Fees forms, plus the Reports CSV export form, with matching accessible popups. Keep each main page focused on its table. The user also requested more polished table styling. Sidebar/topbar, Gallery behavior, and reservation business rules stay intact.

The alternatives are another inline layout or a side drawer. Use the existing Gallery modal pattern because the user explicitly wants popups that match the other design.

## Behavior

- `accommodation-modal`: closed on the default list, opened from Add Accommodation, `?add=1`, `?edit=id`, or failed save validation. Editing keeps real server-loaded values; an Add action after closing an edit must open a blank create form, never the previous record.
- `entrance-fees-modal`: opened from Entrance Fees or `?fees=1`; rejected fees remain visible in the open dialog and do not update settings.
- `report-export-modal`: opened from Export CSV or `?export=1`; retains the real GET `export.php` form and default month dates.
- Existing server-rendered GET links keep the dialogs reachable without JS. Preserve escaping, CSRF, POST names, upload constraints and PHP 8.0 compatibility.
- Reuse current modal styles/animation, with Escape/backdrop/Cancel/close, focus on open, keyboard focus containment, return focus and body-scroll locking. Make small additive changes to the shared modal implementation; preserve the newer Gallery upload/lightbox/filter code.

## Tables

Accommodation inventory: combine thumbnail and name into one identity column, use a distinct type label, clear tabular price and rate basis, guest capacity, readable Active/Hidden badges, and an explicit Edit action. Keep true values and existing edit links. Display actual counts only.

Reports: make Monthly breakdown full width after removing the export card. Align status counts and totals, distinguish the current month, and add a footer whose counts equal the twelve displayed rows. Keep the existing chart and all real monthly data.

## Verification

New rendering regressions cover closed/open dialogs, GET entry points, edit prefill, validation preserving old values, unchanged invalid fees, the actual CSV endpoint and dates, and exact monthly footer sums. Run existing PHP tests sequentially against `lagalag_test`, PHP syntax checks, JS syntax checks, code review against the current backup, and native browser checks when available.

Current baseline: 99 passing checks. Original files are backed up at `C:\Users\janna\AppData\Local\Temp\lagalag-accommodation-before-c3a1699d`.
