> **Feature plan:** [Step 1](./meditate_first_paint_step1_solution_assessment.md) · [Step 2](./meditate_first_paint_step2_feature_description.md) · [Step 3](./meditate_first_paint_step3_development_plan.md) · Step 4 (not written)

# Step 1: Solution Assessment — "Meditate…" paints first

Cycle: `v3/meditate_first_paint`; Mode: staged, because the approach needs a choice. Follows [meditate_indicator](../meditate_indicator/meditate_indicator_one_shot.md).
Debug mode: enabled — [debug log](./meditate_first_paint_debug_log.md)
Effort study: `railspike-effort` / `v3/meditate_first_paint`; host ledger [meditate_first_paint.md](../effort_ledger/meditate_first_paint.md). Standing P2 enrollment.
Extended estimates: enabled. Each figure is that option's whole cycle; do not add them.
**Cycle estimate: 0.80** (Options B + C)
Storage changes: none, in every option.
Status: Step 1 approved 2026-12-28 ("Approved step 1"): Options B + C; on a tap, the old page stays

## Original Query

> New feature request for v3 is that if the meditate indicator is enabled on the site, then it should be the first thing that paints, and it needs to paint very, very quickly, and then anything else can happen after that. And it doesn't matter how long the wait is.

## Problem Statement

A visitor opening a page sees a blank screen until the server has built the whole page and the stylesheets have loaded; only then does "Meditate…" appear.

## What happens now

Measured on zenmemes.com from this workspace, 2026-12-28, signed out. The flag is on there.

| Address | First byte |
| --- | --- |
| `/` (4 tries) | 5.4 to 8.0 s |
| `/threads/` | 8.8 s |
| `/users/` | 5.1 s |
| `/calendar/` | 3.9 s |
| `/welcome`, which does almost no work | 0.7 to 2.1 s |

- **The server wait.** `FrontController.php` sends nothing until the page is complete.
- **The stylesheet wait.** `templates/layout.php` draws the label after the stylesheets in the head, and those block painting.
- **Taps inside the site are already quick.** The label shows on the old page about 7 ms after the tap. The gap is a page opened from outside: a typed address, a shared link, a new tab.

Prototype in desktop Chrome, with a 3 s server wait and 0.6 s stylesheets:

| Approach | First paint |
| --- | --- |
| Today's order | 3.6 s |
| Label before the stylesheets (A) | 3.0 s |
| Server sends the label first (B) | 0.01 to 0.02 s |
| Label kept on the device (C) | 0.02 to 0.03 s |
| Small page that fetches the real one (D) | 0.01 to 0.03 s |

The prototype has no network delay. On the real site B and D also wait for the connection and for PHP to start. C does not.

## Concepts touched

- [Loading label](../../concepts/loading_indicator.md): every option.
- Service worker (`public/service_worker.js`): C.
- [Busy page](../../concepts/busy_page.md): B and C, because a wait page can follow the label.

## Shared by every option

- It works only while **Meditate while loading** is on. With it off, pages are sent as today.
- The label comes first in the page, with its own few style rules, ahead of every stylesheet and script.
- The label keeps its look and its "Ready." ending.

## Option A — Move the label ahead of the stylesheets

**Estimate: 0.25**

The page is still sent whole, but the label comes first in it. This removes the stylesheet wait only.

- Pro: small, and it helps pages Apache serves as files.
- Con: the server wait stays, so it does not meet the request on its own.

## Option B — The server sends the label first

**Estimate: 0.55**

PHP sends the label at once, then builds the page and sends the rest in the same answer. It includes A.

- Pro: works on a first visit and without JavaScript.
- Con: the status, cookies and redirects are normally decided after the page is built, and cannot change once the label is sent. Only page loads by browsers get the early label. Agents and API calls keep today's exact answers. Redirects and errors after the label need their own handling.
- Con: an unchanged page is sent again in full instead of "not changed".
- **Risk: DreamHost may hold the early bytes back.** FastCGI and gzip can both collect output before sending. This needs a small test on the live host before the rest is built.

## Option C — The device paints the label

**Estimate: 0.50**

The service worker, already installed on repeat visitors' devices, answers with the label at once and adds the real page as it arrives. It includes A.

- Pro: the only option that does not wait for the network, so it is the fastest. It also does not depend on DreamHost.
- Con: not on a first visit, without JavaScript, or over plain HTTP.
- Con: the worker already has several ways to answer (kept copies, offline pages, Still loading). Each needs to keep working after the label.
- Risk: iPhone Safari is not tested. It needs a try on the phone.

## Option D — A small page that fetches the real one

**Estimate: 0.60**

Every address first answers with a tiny page holding the label, and a script then fetches the real page. Pollyanna's placeholder page works this way.

- Pro: does not depend on early bytes getting through.
- Con: a second request on every opening, about a second more on zenmemes.com today.
- Con: without JavaScript the visitor needs a redirect to a second address, which strains two principles: basic reading without JavaScript, and plain URLs.

## Recommendation

**B + C, estimate 0.80.** C makes repeat visits as fast as they can be. B covers first visits. They share the same label markup.

Order of work: the DreamHost test, then B, then C. If DreamHost holds the bytes back, C still ships and first visits get A. D stays the fallback for first visits, and would come back for your approval.

This fits one cycle, and B is a usable slice by itself. None of this makes the page arrive sooner; that stays with the [page serving epic](../page_serving_checklist.md).

## Open question (answered)

"When you tap a link inside the site, should the old page stay with the label over it, or clear at once to only the label?"

Recommended: the old page stays, as today. The label is already instant there, and you can keep reading during a 5 second wait. The early label would then apply only to pages opened from outside the site.

Answer, 2026-12-28: "Stays".

## Study checkpoint

2026-12-28 UTC, Step 1 handoff: projected total **0.80**, scope v1 (B + C), starting revision `4e8b957`, R1/P2; R1 hashes not re-verified. Options 0.25 / 0.55 / 0.50 / 0.60. Single exposed Claude rater; the source was read before rating, so a pristine intake is missing. Drivers: answers that change after the label is sent, and the service worker's existing paths. Uncertainty: DreamHost buffering and iPhone Safari.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
