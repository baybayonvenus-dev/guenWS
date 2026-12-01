# Booker Email Implementation Plan

> Execute through `agy` with Hydrogen XHigh and xhigh effort. This is separate from the concurrently running UI popup task; keep their application file sets disjoint.

**Goal:** Give account emails a matching design and notify bookers after successful booking lifecycle changes.

**Architecture:** Pure HTML/text builders in `includes/mailer.php` or a focused `includes/email_templates.php`; existing `send_mail` transport and non-throwing delivery wrapper; lifecycle hooks in `includes/reservations.php`. Preserve PHP8.0, transaction locks, guards, all account behavior and private mail configuration. Optional trusted site URL only.

- [x] Inspect mailer/account/reservation flow without reading secrets.
- [x] Ensure every DB test defines `MAIL_OUTBOX` before loading application files and cleans it at exit.
- [x] Write meaningful event, template escaping, purpose and delivery-failure regressions in `tests/booking_emails_test.php`.
- [x] Run the new tests and record expected missing-feature failures.
- [x] Back up the mailer, reservation implementation and public mail example.
- [x] Have Antigravity implement shared email templates, compatible transport handling and post-success lifecycle notifications.
- [x] Keep pure template functions testable and guarantee no notifications for rejected/repeated transitions.
- [x] Document optional absolute `site_url` configuration and local/demo limits without changing secrets.
- [x] Run new tests, PHP lint, all tests sequentially, and an independent code review; verify synthetic email HTML/text templates without sending live mail.
