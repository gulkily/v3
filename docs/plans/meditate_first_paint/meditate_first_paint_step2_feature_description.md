> **Feature plan:** [Step 1](./meditate_first_paint_step1_solution_assessment.md) · [Step 2](./meditate_first_paint_step2_feature_description.md) · [Step 3](./meditate_first_paint_step3_development_plan.md) · Step 4 (not written)

# Step 2: Feature Description — "Meditate…" paints first

Cycle: `v3/meditate_first_paint`; Mode: staged. Follows [meditate_indicator](../meditate_indicator/meditate_indicator_one_shot.md).
Debug mode: enabled — [debug log](./meditate_first_paint_debug_log.md)
Effort study: `railspike-effort` / `v3/meditate_first_paint`; host ledger [meditate_first_paint.md](../effort_ledger/meditate_first_paint.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.80** (reaffirmed)
Storage changes: none
Status: Step 2 approved 2026-12-28 ("approved step 2")
Step 1 approval commit: `8b20c9f`

## Problem

A person who opens a v3 page from outside the site sees a blank screen until the server has built the page. On zenmemes.com that took 4 to 9 seconds on 2026-12-28. The label that should explain the wait arrives only when the wait is over.

## User stories

- As a first-time visitor, I want to see "Meditate…" almost at once, so that I know the site is there and working.
- As a returning visitor, I want it before the network answers, so that opening the site feels instant.
- As a reader, I want the page I am on to stay when I tap a link, so that I can keep reading.
- As an operator, I want this to follow the flag I already have, so that there is nothing new to set.

## Core requirements

- **The label is the first thing painted** when a page is opened from outside the site: a typed address, a bookmark, a link on another site, a new tab, or a reload. No page building or stylesheet comes before it.
- **It stays however long the wait is.** Today it goes after 20 seconds. On an opening page it now stays until the page arrives or the load fails.
- **Taps inside the site stay as they are.** The old page stays, with the label over it, until the new page answers.
- **Every answer still ends correctly.** A redirect, a missing page, a sign-in, a wait page or an error that follows the label reaches the visitor as it does today.
- **Agents, feeds, API calls and command-line clients get the same answers as today**, with the same status codes.

## Delivery scope

- Work type: application change.
- Included: the early label from the server, the early label from the device, the DreamHost test, and the concept page.
- Included for every page while the flag is on: the label comes before the stylesheets.
- Not included: making pages build faster, a new flag, and any change to the label's look or words.

## Completion boundary

- Entry: a person opens any page address while **Meditate while loading** is on.
- Outcome: the label paints first, the page replaces the wait, and the label says "Ready." and fades.
- Recovery: if the connection drops after the label, the visitor sees a short message with a way to retry, not an endless "Meditate…". Turning the flag off restores today's behavior, on devices too.
- Release: merged after the checks below. It takes effect at the next deploy, because the flag is already on at zenmemes.com.

## Known environment: iPhone and DreamHost

- Entry: the maintainer opens zenmemes.com on his iPhone, in Safari, Firefox and the installed app.
- Expected: "Meditate…" at once, then the page.
- If it stays blank: turn the flag off in the site's feature flags, and report which browser.
- Evidence: his try on the phone. Desktop Chrome does not count for this.

## Risks

1. **DreamHost holds the early bytes back.** Impact: first visits stay blank until the page is built. Earliest check: a small test page on the live host, before the rest is built. It needs one merge and deploy by the maintainer. Mitigation: ship the device label, and bring first visits back for a decision.
2. **The answer is already "OK" when the page turns out to be something else.** Impact: a wrong status, a lost redirect or a lost sign-in cookie. Early check: list every page address that redirects or sets a cookie. Mitigation: decide what is quick to know before the label; keep today's path for any address that cannot be made safe.
3. **The service worker breaks a path that works now**, such as offline pages, kept copies or Still loading. Impact: the installed app gets worse. Mitigation: when the device already holds the page, it shows that page as today. The existing worker tests must pass.
4. **Content shows without its styles for a moment.** Checked in desktop Chrome on 2026-12-28: the content waited for the stylesheets, in 3 of 3 loads. Not checked in Safari or Firefox. Mitigation: hold the content until its styles are ready.

## Shared component inventory

| Existing | Decision |
| --- | --- |
| Label markup and script in `templates/layout.php` | Reuse. One source for the label, used by the page, the server and the device. |
| `public/assets/loading_indicator.js` | Extend: no 20-second limit on an opening page; it takes over the early label. |
| `.loading-indicator` in `site.css` | Reuse the look. The early label carries the few rules it needs. |
| `FrontController.php` | Extend: the one place every page passes through. |
| `public/service_worker.js` | Extend its page-load path; do not add a second one. |
| [Busy page](../../concepts/busy_page.md) | Reuse unchanged after the label. |
| [Failure details](../../concepts/failure_details.md) | Reuse for a load that fails after the label. |
| `FORUM_LOADING_INDICATOR_ENABLED` | Reuse. No new flag. |

## User flow

1. A visitor opens a link to a thread from another site.
2. "Meditate…" paints in the top left corner.
3. The server builds the page, for as long as it takes.
4. The page appears with its styles.
5. The label says "Ready." and fades.
6. The visitor taps another thread. The page stays, with "Meditate…" over it, until the next one answers.

## Success criteria

- With a 10-second server delay in a local test, the label paints within 100 ms on a first visit and on a repeat visit.
- On zenmemes.com, a first visit shows the label within half a second of what `/welcome` takes to answer.
- With a 60-second delay, the label is still there at 59 seconds.
- On a repeat visit with the server not answering, the label still paints within 100 ms.
- A redirect, a missing page, a members-only page, a wait page and an error each end where they do today.
- A command-line request for the same addresses returns the same status, headers and page as before.
- On a tap inside the site, the old page is still on screen while the server works.
- With the flag off, pages are unchanged.

## Concepts touched

- Changed: [loading label](../../concepts/loading_indicator.md).
- Used unchanged: [busy page](../../concepts/busy_page.md), [failure details](../../concepts/failure_details.md), [high-traffic mode](../../concepts/high_traffic_mode.md) (its saved pages are sent whole and already answer fast; they get the label-first order only).

## Study checkpoint

2026-12-28 UTC, Step 2 handoff: projected total **0.80**, reaffirmed, scope v1 plus the "old page stays" answer. Same rater, references and exposure as Step 1.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
