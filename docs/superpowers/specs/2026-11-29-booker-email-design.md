# Branded booker emails and booking updates

Date: 2026-11-29
Status: user requested these changes while the approved admin popup work continues.

Use one polished emerald/ivory transactional email family for verification codes, password reset codes, booking request receipts, confirmed bookings and declined bookings. Messages go to the booker's existing reservation email, with the actual reference, accommodation, stay dates, guest count, persisted price breakdown and relevant admin note. Clearly distinguish Pending from Confirmed and Declined. Use a professional wordmark header, purpose/status label, readable content and simple footer; inline, table-based email-safe HTML, no external images required, plus a complete plain-text alternative.

Booking notifications happen only after a successful create/approve/decline. Repeated or rejected decisions send nothing. Preserve transaction/locking/conflict behavior; SMTP or demo-delivery failure must never roll back, hide or invalidate a successful booking decision. Catch delivery failures and log a concise error without credentials.

Keep existing Gmail SMTP and private mail config intact; do not read or edit `config/mail.php`, secrets or real outboxes. Use `MAIL_OUTBOX` for all tests, including old DB tests. Tests must never send real email. Keep the current plain-text outbox format compatible.

Template builders expose `build_code_email(array $guest, string $code, string $purpose): array` and `build_booking_email(array $reservation): array`, each returning `subject`, `html`, `text`. Escape all guest/admin/unit text. Code expiry follows `CODE_MINUTES` and purposes remain distinct. Booking prices come from the saved booking, not today's rates. Booking-state functions call a non-throwing mail notification helper after committed successful changes.

Only build a clickable booking-status link if a trusted absolute website base URL is explicitly configured (optional `site_url` in mail config or `LAGALAG_SITE_URL` environment variable). Do not derive outbound links from HTTP_HOST, guess a deployment, or send customers localhost links. Without a configured URL, provide the booking reference and a truthful instruction to open My bookings. Document this optional URL in `config/mail.example.php` and README without touching private config.

Verification: regression tests for event recipients/counts, repeat/conflict/invalid suppression, escaped templates, persisted totals, purpose/code expiry, and delivery-failure isolation. Run PHP8.0 lint and all existing tests sequentially. Save sample emails using synthetic test data for review; do not send live demonstration emails.
