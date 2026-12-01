# Lagalag: redesign the content of six admin tabs

Date: 2026-11-29
Status: approved by the user on 2026-11-29; implementation in progress
Design generated with: `agy --model gemini-4-hydrogen-xhigh --effort xhigh --mode plan`

## Scope

The user's screenshot identifies Dashboard, Reports, Reservations, Accommodations, Gallery, and Messages. Their final correction explicitly requests the **content inside these tabs**, rather than a sidebar redesign.

Only page content and shared content helpers/styles will change. The sidebar, topbar, public website, authentication screens, database, and booking business rules retain their current behavior and appearance.

## Recommended design

Use a calm operations workspace: warm ivory canvas, readable forest/slate typography, restrained emerald actions, thin dividers, consistent form controls, and practical spacing. Retain the existing fonts and PHP stack. Use meaningful layouts for each task:

| Tab | Content redesign |
| --- | --- |
| Dashboard | Three linked operational counts, newest-request queue, and upcoming-arrival manifest. |
| Reports | Actual twelve-month reservation counts in an accessible CSS chart and exact table, plus a date-range CSV export panel. |
| Reservations | Clearly labeled search/date filters and status controls, a more readable booking worklist, and a structured guest/stay/price decision view. |
| Accommodations | Room/cottage inventory with an active-edit indicator, grouped editor fields, image preview, and a separate entrance-fee form. |
| Gallery | A real upload form beside a responsive photo library, with accessible validation and confirmed delete actions. |
| Messages | An unread-aware inbox and opened-message reader, with existing mailto reply and confirmed deletion. |

A cosmetic refresh would leave the repetitive stacked-panel hierarchy intact. A frontend rebuild adds unnecessary disruption. The recommended approach keeps the current server-rendered pages and improves the content composition of each tab.

## Detailed prompts and implementation contract

The six reusable prompts and shared visual contract are in [the Antigravity prompt pack](../../uiux/2026-11-29-admin-content-prompts.md). The original task brief is [here](../../uiux/2026-11-29-admin-content-brief.md).

Preserve CSRF fields, authentication checks, escaping, POST names, GET filters, pagination, conflict checks, routes, upload limits, and PHP 8.0 compatibility. Use actual existing data; do not invent analytics. Server-rendered forms and navigation remain usable without JavaScript; previews and confirmation dialogs keep their existing JavaScript dependency. Improve keyboard focus, error associations, responsive layouts, and reduced-motion support.

## Verification

Before work: all 12 admin PHP files passed PHP 8.0 syntax checks; all 85 existing checks across eight test files passed. A copy of the original admin folder and SHA-256 manifest is retained outside the project for review and rollback.

After implementation: inspect differences against the backup, confirm the shared shell and business logic are intact, lint changed PHP, rerun existing relevant tests, verify page rendering and real controls, and inspect all six tabs at desktop/mobile sizes where browser access permits. The in-app browser host was unavailable during the initial preview attempt; that is a visual verification limit to resolve or report accurately.

## Work checklist

- [x] Explore app pages and local instructions.
- [x] Confirm six-tab, content-only scope from the user's corrections.
- [x] Compare implementation approaches and select a recommendation.
- [x] Generate per-tab prompts through Antigravity using Hydrogen XHigh.
- [x] Review prompts for scope, contradictions, unsupported features, and placeholders.
- [x] Save the reviewable design and prompt pack.
- [x] User reviews this design ("do it now").
- [x] Write the implementation plan.
- [ ] Apply the prompts through Antigravity using Hydrogen XHigh.
- [ ] Inspect actual changes and complete verification.

No Git commit was created because this downloaded project is not a Git repository.
