# Lagalag admin content redesign: Antigravity brief

Date: 2026-11-29
Requested tool: `agy`
Requested model: `gemini-4-hydrogen-xhigh`
Reasoning effort: `xhigh`

## User scope

Upgrade the CONTENT inside these six existing admin tabs:

1. Dashboard
2. Reports
3. Reservations (including its reservation detail view)
4. Accommodations
5. Gallery
6. Messages (including its opened-message view)

The user explicitly corrected the scope: **do not redesign the sidebar**. Keep its appearance, grouping, links, icons, badges, collapse behavior, and widths. Keep the existing top navigation, public website, authentication screens, database, and PHP business rules. Improve the content under `.content-wrap` and its page-specific styling and interactions.

## Current implementation

Plain PHP 8.0-compatible pages with MariaDB, no framework or build step. Admin styling and vanilla JavaScript are `admin/assets/admin.css` and `admin/assets/admin.js`. `admin/_layout.php` contains the unchanged shell and reusable content helpers. There is no Git repository in this downloaded folder.

Existing behavior to preserve:

- Dashboard: pending requests, unread messages, seven-day arrivals, newest requests and upcoming arrivals.
- Reports: actual twelve-month reservation status counts (five months back, current month, six ahead) and date-range CSV export. These are reservation counts, not revenue or occupancy.
- Reservations: server-side status, guest/reference search and date filters, pagination, guest and stay details, pending approval/decline forms, conflict indicators and disabled approval for overlapping bookings.
- Accommodations: real room/cottage table, add/edit form, rate, capacity, description, amenities, image, active state, and entrance fee form. Edit state and validation must remain usable.
- Gallery: single-image upload, preview, caption, optional subtitle, existing category values, real photo grid, and confirmed deletion.
- Messages: actual inbox, unread state, open-message details, mailto reply link, and confirmed deletion. Opening a message marks it read according to the existing PHP logic.

## Design direction

Visual thesis: a calm, precise resort operations workspace with warm off-white surfaces, dark readable type, restrained emerald actions, thin dividers, and deliberate spacing.

Content plan: compact page heading and relevant primary action; useful summary or tools; the real working table, chart, collection, or editor; clear empty and validation states. Give each tab its own layout suited to its work.

Interaction thesis: restrained content entrance, crisp hover/focus feedback, and small functional transitions for filters or editor disclosure; respect reduced motion and keep all content visible without JavaScript.

Considered approaches:

1. **Recommended: operational editorial layout.** Shared type/spacing/control tokens with a different content composition for each tab. Strong improvement while retaining the PHP stack and familiar sidebar.
2. Cosmetic CSS refresh. Faster but keeps the current repetitive stacked panels and weak information hierarchy.
3. Full frontend rebuild. More disruption and no benefit for this bounded content upgrade.

## Required prompt output

Generate one practical UI/UX implementation prompt per tab, plus one shared-content design contract. Each prompt must identify the actual files, information hierarchy, layout, exact controls, responsive behavior, keyboard and screen reader needs, existing behavior to retain, and verifiable acceptance criteria. Prompts must be executable sequentially in the existing workspace and share one coherent content design system.

## Constraints

- Do not edit the sidebar, topbar, public pages, login, database, seed data, configuration, credentials, or business logic.
- Never read or print `config/mail.php`, secrets, email outboxes, or private guest records.
- No fabricated analytics, trends, percentages, revenue, occupancy, guests, or content. Derived numbers must follow visibly from the actual existing arrays.
- No dead buttons, pretend sorting, fake tabs, nonfunctional upload zones, or claims that email is sent inside the app.
- Do not add a framework, dependency, remote image requirement, or build step.
- Keep PHP 8.0 compatibility, existing escaping, CSRF fields, routes, POST names, query parameters, authentication and conflict checks.
- Keep destructive actions confirmed and approval unavailable for conflicting stays.
- Avoid a huge append-only CSS override; consolidate relevant existing content rules while preserving shell rules.
- Scope content styling under `.content-wrap` or explicit page classes so it does not alter the sidebar, topbar, public website, or admin login.
- Main layouts must work at 1440, 1024, 768, and 390 pixels; limit any necessary horizontal scrolling to table containers.
- Use visible labels, accessible focus, real semantic tables where appropriate, keyboard-accessible controls, and text alongside state colors.

## Review and verification

First return the design and per-tab prompts for review, without editing application code. After the design review, implement through `agy` using Hydrogen XHigh, then inspect the actual edits, lint changed PHP, run the existing relevant tests, and visually check each tab on desktop and mobile when the local environment permits.
