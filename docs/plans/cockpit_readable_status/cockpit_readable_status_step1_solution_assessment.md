> **Feature plan:** [Step 1](./cockpit_readable_status_step1_solution_assessment.md) · Step 2 · Step 3 · Step 4

Cycle: `v3/cockpit_readable_status`; Mode: staged; epic [operator cockpit checklist](../operator_cockpit_checklist.md) item 1a; predecessor one-shot [cockpit_plain_cards](../cockpit_plain_cards/cockpit_plain_cards_one_shot.md) (PR #615)
Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/cockpit_readable_status`; host ledger [cockpit_readable_status.md](../effort_ledger/cockpit_readable_status.md). Standing P2 enrollment; parent `v3/operator_cockpit`.
Extended estimates: enabled
**Cycle estimate: 0.45** (Option A)
Feedback: PF-20261208-F06 (items 4–6), PF-20261208-F15

# Step 1: Solution Assessment — Cockpit status you can read at a glance

## Original Query

this is hard to read and inconsistent across the modules. can we please talk about improving it?

(2026-12-08, on a screenshot of the Tools cockpit, [thread](https://zenmemes.com/threads/thread-20261208040259-e18e9f49).) Then, 2026-12-08: "the site dashboard should be one line with indicator lights that expands to the current view." Then, 2026-12-09, on the merged six-item plan: "please begin epic".

## Understood Intent

Items 1–3 (plain question and answer on each module, sources behind the π) shipped as PR #615. This cycle covers the rest: an operator should see in one glance whether anything needs him and where to go. Three parts: lit modules look different and carry one next step; old results look old; and the board collapses to one line of lights.

## Problem Statement

A lit module looks barely different from a quiet one and gives no next step, stale results look live, and the board takes a whole screen even when all is well.

## Concepts touched

- [Status check](../../concepts/status_check.md): changed in every option (lit look, next step, stale, strip).
- Header status (`operator_status.js`): its pill styling is reused for the strip in Options A and B, unchanged.
- Task queue: changed in Option B only (a new task kind).

## Option A — Strip, lit look, next steps, a read-only test results page

**Estimate: 0.45** · driver: four small pieces in one template; uncertainty: the strip's no-script fallback.

The annunciator becomes one line: a small light per module in its level colour plus a one-line summary ("All clear except Tests"). It opens into today's two rows (a details element, so it works without scripts). Lit modules get a coloured edge and one next-step link ("See failing tests", "Approve keys", "Deploy now"); quiet modules get lighter. Stale results get a visible "stale" tag beside their age. Tests gets somewhere to link: a small read-only Tools page listing the latest result per test, failing first.

- Pro: everything the six-item plan asked for except running tests from the site.
- Pro: no storage changes; the test page reads the existing history.
- Con: "Run again" stays a terminal step; the stale tag tells him, it doesn't fix it.

Storage changes: none

## Option B — Option A plus "Run again" from Tools

**Estimate: 0.80** · driver: running the smoke set through the task worker on the host; uncertainty: DreamHost's FastCGI time and process limits.

As A, plus a "Run again" button on stale or failing Tests that queues a smoke run on the server and records results into the same history.

- Pro: stale results fix themselves from a phone.
- Con: runs the test suite on the production host, which can be slow and touch the live install's files.
- Con: roughly twice the work; a security trade-off that wants its own feature flag.

Storage changes: none (a new task kind in the existing queue)

## Option C — Strip only (PF-20261208-F15)

**Estimate: 0.20** · driver: one template and its styles; uncertainty: low.

Only the one-line strip that opens into today's board. Lit look, next steps, stale tag and the test page wait for a later cycle.

- Pro: smallest, ships fastest, and is the part he asked for by name.
- Con: when the strip opens, the board still has the old problems.

Storage changes: none

## Recommendation

Option A as one vertical slice: the strip, lit look and next steps all live in `annunciator.php` and `tools.css`, and the test page is the missing link target. Option B's "Run again" is better as its own cycle with its own flag, after we see how often stale results actually bother him.

Questions for the maintainer (they shape Step 2, not the choice):
1. Should the strip remember being open in this browser, or always start closed?
2. Should a Warning light open the board by itself?

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5*
