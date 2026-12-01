# Admin and Booker Notifications Implementation Plan

> Execute with the user-requested agy Hydrogen XHigh. Work after the message reply implementation finishes so shared schema/header hooks are edited sequentially.

**Goal:** Give admins and verified bookers an owned notification bell, unread count, history and relevant booking/inquiry/reply alerts.

**Architecture:** MySQL notification rows and event helpers, shared scoped bell/center rendering and assets, role-specific authenticated page controllers. Existing post-success events call non-throwing alert helpers.

**Tech Stack:** PHP 8.0, MySQL/InnoDB, vanilla JavaScript and CSS; no dependencies.

- [x] Confirm in-app bells for both roles and inspect their existing headers and event boundaries.
- [x] Add failing service and HTTP tests for ownership, event recipients, duplicates, read states, safe targets and schema idempotency.
- [ ] Implement notification schema/service, event hooks, bell/center UI and admin/guest controllers with agy.
- [ ] Verify existing email/reply/booking flows are preserved; failed alert storage cannot invalidate saved changes.
- [ ] Run full tests sequentially, PHP/JS lint and review; apply additive local migrations without sending live mail.
- [ ] Inspect admin and booker bell/center plus the reply composer when available, then document coverage and remaining limits.
