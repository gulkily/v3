> **Feature plan:** [Step 1](./cockpit_readable_status_step1_solution_assessment.md) · Step 2 · Step 3 · Step 4

Status: Step 1 written 2026-12-09; awaiting approval (brought to main from branch `plans/cockpit-readable-status` on 2026-12-13)

Cycle: `v3/cockpit_readable_status`; Mode: staged; epic [operator cockpit checklist](../operator_cockpit_checklist.md) item 1a; predecessor one-shot [cockpit_plain_cards](../cockpit_plain_cards/cockpit_plain_cards_one_shot.md) (PR #615)
Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/cockpit_readable_status`; host ledger [cockpit_readable_status.md](../effort_ledger/cockpit_readable_status.md). Standing P2 enrollment; parent `v3/operator_cockpit`.
Extended estimates: enabled
**Cycle estimate: 0.55** (Option A, revised)
Feedback: PF-20261208-F06 (items 4–6), PF-20261208-F15

# Step 1: Solution Assessment — Cockpit: what to do next

## Original Query

this is hard to read and inconsistent across the modules. can we please talk about improving it?

(2026-12-08, on a screenshot of the Tools cockpit, [thread](https://zenmemes.com/threads/thread-20261208040259-e18e9f49).) Then, 2026-12-08: "the site dashboard should be one line with indicator lights that expands to the current view." Then, 2026-12-09, on the merged six-item plan: "please begin epic".

## Revised Direction

2026-12-09, after mockups of the first version (strip, lit look, stale tag) and a proposed rewrite of every value's wording: "a lot of the problems are with the text and the format/content of data presented", then "the now version is much better, what i'm lookking for is what to do next, logs, any other actionables, not text changes".

So the values keep today's wording (after PR #615). This cycle is about what the cockpit lets the operator do: a list of what to do next, the log behind each module, and actionables that live outside the ten checks. The one-line strip (PF-20261208-F15) becomes a later cycle.

## Problem Statement

The cockpit says what is wrong but not what to do about it, where the evidence is, or what else is waiting on the operator.

## Concepts touched

- [Status check](../../concepts/status_check.md): changed (each result can carry an action and a log).
- Runbooks (`docs/runbooks/`): linked, unchanged.
- Feedback items and backlog (`docs/feedback/items/`): read, unchanged, in Options A and C.

## Option A — "Next up" list plus one Logs page

**Estimate: 0.55** · driver: gathering four logs into one page; uncertainty: how much of each log is safe to show to non-operators.

Above the board, a short "Next up" list, most urgent first, one line and one button each: "Approve 2 keys", "Deploy 3 waiting changes", "Look at 15 failing tests", "Fix 1 staged post", "Triage 6 new feedback items". It draws on the lit modules plus untriaged feedback items. Every module gets a "Log" link into one new Logs page with a tab each for status history, deploy and update log, failed background tasks with their errors, and latest test failures. A lit module also links its runbook when one exists (`operator_recovery.md`, `production_deploy.md`).

- Pro: answers all three asks: next steps, logs, other actionables.
- Pro: the logs already exist as files and tables; nothing new is recorded.
- Con: a new page, and the Logs page must stay operator-only (error text can hold paths).

Storage changes: none

## Option B — "Next up" list only

**Estimate: 0.25** · driver: one list built from lit modules; uncertainty: low.

The list from A, from lit modules only, each linking to the page that exists today. No Logs page; failing tests and failed tasks still have nowhere to show their detail.

- Pro: small, ships first.
- Con: two of the most useful logs (test failures, task errors) stay invisible.

Storage changes: none

## Option C — A plus actionables from outside the site

**Estimate: 0.90** · driver: open PRs and claimed backlog items need GitHub and claim data; uncertainty: the host's outbound network.

As A, plus open v3 pull requests waiting for review and backlog items claimed but untouched for a week.

- Pro: one place for everything that waits on him.
- Con: GitHub calls from the production host are slow and may be blocked; better as its own cycle.

Storage changes: none

## Recommendation

Option A. Open PRs (C) and the one-line strip (PF-20261208-F15) follow as their own cycles.

Questions for the maintainer (they shape Step 2, not the choice):
1. Any other actionables you check by hand that should be in Next up?
2. Logs operator-only, or everyone, like the board?

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5*
*— Revised by Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (direction: next steps, logs, actionables; no text changes)*
