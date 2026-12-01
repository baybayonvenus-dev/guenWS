# Reply to contact messages inside the admin

Date: 2026-11-29. The user requested immediate implementation in the existing Messages UI, using their established agy/Hydrogen XHigh workflow. Continue without another design approval cycle.

Visual thesis: a calm emerald-and-ivory reply composer that belongs to the existing two-pane inbox. Keep the current sender profile, search/filter/read/delete controls and responsive layout. The existing footer reply action opens a matching accessible modal, with a read-only recipient, subject, message and one Send reply action. Use the shared modal transitions and restrained button/focus feedback.

Content plan: original guest inquiry, chronological outbound replies with admin name/date and honest delivery state, then a clear Reply action. Default subject is Re: your message to Lagalag Mountain Resort. GET `messages.php?id=<id>&reply=1` works without JavaScript. Invalid input or send failure opens the composer with its draft and field errors intact; successful submission redirects to that conversation.

Send from the existing resort SMTP account to the selected message's saved email. Never use a submitted recipient or From address. Use the shared branded HTML email shell with plain-text fallback and safely quoted original inquiry. Subject is 1–160 characters without control characters; body is 1–5000 characters. Only authenticated admins with valid CSRF can submit. No real emails are sent during development or tests.

Persist outbound replies in a new `message_replies` table: message/admin foreign keys, admin-name and recipient snapshots, subject/body, a unique 64-hex request token, status (sending, sent, failed, demo), creation and send timestamps. Message deletion cascades to its reply history; deleting an admin retains the history. Reserve a reply before SMTP, send outside DB transactions, then update status. Replaying the same token must never resend; tokens belong to one message/admin/payload. A new retry uses a fresh token. SMTP success means accepted by the configured server, not guaranteed inbox delivery; demo status must never claim an email was delivered.

Use additive, idempotent schema upgrade logic, update fresh installs and apply the upgrade to the existing local database after passing tests. Preserve all live rows, private mail configuration, uploads and other current UI changes. No new dependencies and PHP 8.0 compatibility.

Tests cover validation, escaping/plain text, trusted recipient, delivery states, duplicate replay, missing message/admin, failure retention/retry, migration idempotency, auth/CSRF, real HTTP submissions and rendering. Run the complete existing suite sequentially against lagalag_test and test outboxes, PHP/JS syntax checks, and a focused review and native browser inspection when available.
