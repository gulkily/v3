> **Feature plan:** [Step 1](./navigation_abort_errors_step1_solution_assessment.md) · [Step 2](./navigation_abort_errors_step2_feature_description.md) · [Step 3](./navigation_abort_errors_step3_development_plan.md) · [Step 4](./navigation_abort_errors_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/navigation_abort_errors; ledger `docs/plans/effort_ledger/navigation_abort_errors.md` (written at approval); standing P2 enrollment
Extended estimates: enabled
Status: Step 1 written 2026-12-14; approved 2026-12-14 ("approved step 1"), Option B with C's wrapper prepared (see Approved direction)

**Cycle estimate: 0.60** (approved direction; recommended Option B was 0.45)

# Step 1: Solution Assessment — errors flashed while leaving a Messages page

## Original Query

Ilya, 2026-12-13: "When I'm navigating the messaging pages, I get an error on the screen whenever I click something when a background request is not finished yet. Please diagnose the issue and write Step 1. Screenshots attached. Let me know if you need any help with diagnosing it, such as logging network requests."

Screenshots (Firefox): on the way to a conversation, the list shows "Couldn't check for new messages. Retry"; on the way back to `/messages`, the conversation shows "Couldn't mark this conversation as seen. Retry". In both, the address bar already shows the new URL and the stop (X) button shows the load is in progress.

## Understood Intent

Clicking away from a Messages page should never show an error for a background request the click itself cut off. Real failures should still show.

Problem: Firefox cancels the page's in-flight requests as soon as a navigation starts, and our scripts render that cancellation as a failure while the old page is still on screen.

## What we found

Read at `main` `b9cba1b`.

- Firefox fails a pending `fetch` ("NetworkError when attempting to fetch resource.") the moment a link click starts loading the next page. Chromium lets it run until the old page unloads, so this mostly shows in Firefox.
- Every Messages script ignores late results only after `pagehide` (`private_message_unread.js`, `private_message_seen.js`, `private_message_conversation.js`, `inbox_unread.js`). `pagehide` fires when the next page replaces the old one, which comes after the cancellation. So the `catch` runs with the page still current and shows the error.
- Both requests in the screenshots are background ones the user never asked for: the unread count (sent on page load and focus) and the seen mark (sent when the last message scrolls into view). The list load ("Couldn't load messages."), history loads and list previews ("Preview unavailable…") have the same gap.
- `failure_details.js` already recognises "no answer" failures (`network`) to reword them; it has no idea of a page that is leaving.
- The longer the next page takes to arrive, the longer the false error stays up. That wait is the [device-first](../device_first_checklist.md) epic's subject, not this cycle's.

## Concepts touched

[Failure details](../../concepts/failure_details.md) (extended in B and C); [caught-up mark](../../concepts/caught_up_mark.md) (used unchanged).

## Option A — Patch each Messages catch

**Estimate: 0.30**

Storage changes: none

Each Messages script also stops showing results once a link click or form submit starts leaving the page, and a background failure with no answer waits a moment before showing, so a page that is going away never shows it.

- Pros: smallest; no shared code.
- Cons: the same check copied into five scripts; `inbox_unread.js` and other pages keep the bug; the next script forgets it. Driver: five scripts. Uncertainty: none notable.

## Option B — One "page is leaving" check in failure details, used by Messages

**Estimate: 0.45**

Storage changes: none

`failure_details.js` (already on every page) learns when the page is leaving: a same-tab link click or form submit, cleared again if the page stays (a cancelled load, a click that opened a new tab, `pageshow`). It offers one call a script makes before showing a failure. Background requests (unread count, seen mark) retry once quietly before showing anything. Messages scripts and `inbox_unread.js` use it; other pages' background requests are listed for a later one-shot.

- Pros: fixes both screenshots and the three siblings; one tested place; reuses a concept every page loads; works without the Navigation API and without a `beforeunload` listener (which would stop Firefox's back/forward cache).
- Cons: other pages wait for the follow-up. Driver: telling a cancelled load from a real one. Uncertainty: does Firefox fire anything we can see when the user presses Stop?

## Option C — Site-wide background request wrapper

**Estimate: 0.90**

Storage changes: none

B's check plus a shared request helper every script uses for background requests, with quiet retry, the leaving check and failure details built in; every page's background request moves to it in this cycle.

- Pros: fixes the whole site; one way to make background requests.
- Cons: touches many unrelated pages (Open Beside, reply continuation, Tools); larger review; most pages have not shown the bug.

## Recommendation

Option B. It fixes what the screenshots show plus the same failures nearby, puts the rule where every page can use it, and leaves the rest of the site as a short, listed follow-up rather than a broad rewrite. C is B plus that follow-up, so nothing is lost by starting with B. At 0.45 it fits one cycle.

A network log isn't needed to choose, but a Firefox console capture during one repro (the request showing `NS_BINDING_ABORTED`) would confirm the cause before Step 3.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Approved direction

Ilya, 2026-12-14: "please do option b with preparation for option c (so make the site-wide wrapper, but only implement it in messaging stuff for now, and prepare a handoff for next)", then "approved step 1".

So: build Option C's shared background request wrapper (with B's leaving check and quiet retry inside it), loaded on every page, but move only the Messages scripts onto it in this cycle. Close with a handoff prompt for the next cycle, which moves the rest of the site.

**Estimate: 0.60** — B plus a general wrapper API, its tests, and the inventory and handoff for the rest of the site.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
