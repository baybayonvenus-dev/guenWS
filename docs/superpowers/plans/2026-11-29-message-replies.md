# Message Replies Implementation Plan

> Execute inline via the user-requested agy CLI, gemini-4-hydrogen-xhigh with xhigh effort. No Git repository exists; preserve changes with a fresh backup instead of commits.

**Goal:** Send a branded email reply to the selected contact sender from inside Messages and retain honest reply history.

**Architecture:** Focused `includes/message_replies.php` service, shared `includes/email_templates.php` builder, additive `message_replies` table and idempotent upgrade helper, existing Messages modal and thread components.

**Tech Stack:** PHP 8.0, MySQL/InnoDB, PHPMailer 6, existing vanilla JavaScript/CSS.

- [x] Inspect current inbox, mail transport, schema and existing tests; back up current files.
- [x] Write and observe failing service, template, migration and HTTP regression tests before implementation.
- [x] Have agy implement schema/helper/service, branded email and integrated modal/history UI within the specified file scope.
- [x] Verify duplicate tokens cannot resend and recipient is derived from the stored message. Keep failed drafts; label demo/failed/sending states truthfully.
- [ ] Run focused tests and complete existing tests sequentially; lint PHP and JavaScript; review the change.
- [x] Apply additive schema upgrade to the local live database after verification and check it is idempotent without sending real mail.
- [ ] Inspect the composer in native Chrome when available, document coverage and report any remaining delivery-verification limits.
