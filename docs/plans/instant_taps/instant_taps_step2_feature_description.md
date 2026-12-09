> **Feature plan:** [Step 1](./instant_taps_step1_solution_assessment.md) · [Step 2](./instant_taps_step2_feature_description.md) · [Step 3](./instant_taps_step3_development_plan.md) · Step 4

Debug mode: enabled
Effort study: railspike-effort / v3/instant_taps; [ledger](../effort_ledger/instant_taps.md); standing P2 enrollment
Extended estimates: enabled
Epic: [device-first reading](../device_first_checklist.md), cycle 1
Status: Step 2 approved 2026-12-08 22:05 Eastern ("approved step 2"). Step 1 approved (Option B, commit 41279a9, not yet pushed)

**Cycle estimate: 0.85**

Storage changes: none. Kept copies live in the browser's Cache Storage; no read-model column, table or index changes.

# Step 2: Feature Description — taps answered from the device

## Problem

A tap in the installed app waits 1.5–2 s on the server even when the phone already holds the page. Offline, most taps land on Safari's "can't open the page" error, which stays up after the connection returns.

## Concepts touched

[Navigation slots](../../concepts/navigation_slots.md) (used unchanged); [busy page](../../concepts/busy_page.md) (used unchanged); *kept page copies* (proposed: a page copy saved under its full address, served on a tap, refreshed in the background); *offline reader* (proposed: the reader shell and snapshot already in the worker); *not-on-device page* (proposed: the in-app page an offline tap gets when no copy exists).

## User stories

- As a member on my phone, I want a navbar or π-menu tap to show its page at once so that the site feels like an app, not a slow website.
- As a member, I want All/Liked and Newest/Oldest/Top to switch with no wait so that I can browse the way I want.
- As a member offline, I want every tap to stay inside the site, with its nav, so that I am never stuck on a browser error.
- As Ilya, I want the Offline Reading page to say when the worker is missing and how long taps take so that I can tell why a tap was slow.

## Core requirements

- A kept copy is saved under its full address, query string included. All/Liked, sort and paging addresses get copies like any other page.
- Every navbar and π-menu destination is listed. After launch, while idle, the worker fetches a copy of each listed page it doesn't hold.
- A tap on a page with a kept copy shows that copy at once. The fresh copy loads in the background and never swaps the page on screen; the existing new-version notice tells the member.
- On the Board and tag pages, All/Liked and the sort choices switch in the page with JavaScript. The address updates and Back works. Without JavaScript they stay links.
- Offline, any address with no copy gets the not-on-device page: the site nav, "Not on this device yet", links to what the device holds, and an automatic retry when the connection returns.
- The Offline Reading page shows whether a worker controls the page, and the last few tap-to-page times.

## Delivery scope

Work type: application change. Includes the concept entries above and `docs/plans/device_first_checklist.md`.

## Completion boundary

Entry: Ilya opens the installed app on his iPhone and taps Board, Calendar, Tools, then All on the Board. Outcome: each page appears without a blank frame; the All switch is instant. Recovery: offline, a page never visited shows the not-on-device page; reconnecting loads it with no reload. Release: smoke tests and the changed-area tests pass, and Ilya repeats the recording's taps on zenmemes.com and the Rap Club site after deploy.

## Known user or environment

Ilya's iPhone SE, installed app on zenmemes.com and the Rap Club site, Safari engine. Today: about 1.5–2 s per tap, and Safari's error offline. After: kept pages at once; offline taps land on the not-on-device page. If the app still opens offline to Safari's error, the Offline Reading page, once he is back online, says whether a worker was missing. Evidence: a new screen recording of the same taps, and the tap times on the Offline Reading page.

## Risks

- **Stale personal pages.** Unread or Messages may show an old copy. Validate with Unread before and after a new reply. Mitigation: never swap the page; the new-version notice appears within a few seconds.
- **Launch load.** Fetching every listed page after launch adds requests to DreamHost. Validate by counting requests in one launch. Mitigation: fetch only while idle, one at a time, and skip pages fetched in the last few minutes.
- **Safari drops the worker.** No fix in this cycle helps if Safari removed it. Validate early with the missing-worker report. Mitigation: report it now; a fix is an item for the epic.
- **Two copies of the list.** The in-page switch sends the second list in the page. Validate the Board page size before and after. Mitigation: cap it to the first page of each view; item 2 of the epic replaces it.

## Shared component inventory

- `public/service_worker.js` (`navCopyTarget`, `keepCopy`, `offlineFallback`, `supportsOfflineNavigation`) — extend for full addresses, idle fetches and the not-on-device page.
- `public/assets/nav_cached_copy.js` — extend its listed links to the π menu and view and sort links.
- `public/assets/pwa_registration.js` — extend to report a missing worker.
- `src/ForumRewrite/Http/BoardViewOptions.php`, `templates/partials/board_toolbar.php`, `templates/pages/board.php` — reuse the existing switch links; the script switches in the page.
- `/offline/` (Offline Reading page) — extend with the worker report and tap times; no new diagnostics page.
- Existing new-version notice — reuse; no new notice.

## User flow

1. Ilya opens the installed app; the worker fetches copies of listed pages while idle.
2. He taps Calendar, then Tools; each appears at once from its copy.
3. He taps All on the Board; the list switches in the page.
4. Offline, he taps Users, never visited; the not-on-device page appears.
5. The connection returns; Users loads with no reload.

## Success criteria

- A tap on a kept page paints in under 300 ms on the iPhone SE, measured on the Offline Reading page.
- All/Liked switches in under 100 ms with no network request.
- Offline, no tap on a listed page or link reaches Safari's error page.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Study snapshots

Step 2 handoff: 0.85 (v1/B; up from 0.80 for the missing-worker report and tap times). Single exposed rater; R1 hashes not re-verified in this session.

*— Claude (Opus 5.5) · 2026-12-09 UTC*
