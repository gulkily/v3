Cycle: `v3/pending_approved_in_place`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/pending_approved_in_place`; host ledger [pending_approved_in_place.md](../effort_ledger/pending_approved_in_place.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: "It would be nice if when I was approving I could see the whole approved list that I just did" (ilyag, https://zenmemes.com/threads/thread-20261128185913-2e2f90f3). Feedback item: PF-20261128-F01 (new).

Authorization: the maintainer pasted the thread on 2026-11-28 with "Please help make a pr". Under [thread to pull request](../../agents/thread_to_pr.md) that authorizes a one-shot through to an open PR and a thread reply. Not merging or deploying.

Outcome and work type: application change. On the pending approvals pages (Users › Waiting at `/users/pending` and Tools › User Access › Pending approvals), approving someone no longer deletes their row. The row stays where it was and its Approve button becomes an Approved chip, so everyone approved in this visit stays visible as a list. The Waiting (N) count still counts only the rows still waiting; "No one is waiting." appears once none are left, above the approved rows.

Approach and risks:
- Considered: (A) mark the row approved in place; (B) move approved rows into a separate "Approved" card. Chose A: no new component, and rows no longer shift up under the next tap when approving several in a row on a phone (removal moved the next Approve button under the finger).
- The success feedback line ("Approved user X.") becomes redundant with the chip and is hidden on success, per the UI copy rule. Progress ("Preparing and signing approval...") and errors still show.
- Not kept across a reload: the page is rendered from the waiting list. A server-side "recently approved" list is a possible follow-up, not built.
- Risk: low; client-only change in one script.

Reuse decisions: `public/assets/pending_approvals.js` changes in place; the Approved chip is the existing `chip chip--approved` (site.css, used on username pages); `templates/pages/users_pending.php` keeps its markup. No new CSS component.

Completion conditions: approving from either pending page leaves the row with an Approved chip and no button; the count and empty state update; a failed approval keeps the button enabled for retry as before. Deploy with Deploy now; no schema change.

Concepts touched: none.

Verification and recovery plan: update `tests/browser/approval_review.mjs` (pending-row part) to assert the row stays with an Approved chip, the button is gone and the waiting count/empty state update; run it plus `./v3 test --smoke`. Recovery: revert the script.

Starting revisions and branch: `feat/pending-approved-in-place` from `origin/main` `1d98d94b7`.

Planning commit: `09786213d` (plan only, before any implementation).

Debug log: [pending_approved_in_place_debug_log.md](pending_approved_in_place_debug_log.md)

Study history:
- 2026-11-28 UTC, intake and execution entry: **0.15**, recorded after reading the pending page script and template (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-28: plan written and committed (`09786213d`).
- 2026-11-28: `pending_approvals.js` marks the approved row with `data-approved` and swaps its Approve button for `<span class="chip chip--approved">Approved</span>`; the Waiting (N) tab counts `tr:not([data-approved])`; the empty state shows once that reaches 0 (the table stays). Success hides the feedback line instead of saying "Approved user X." Unused table/card lookups removed.
- 2026-11-28: `tests/browser/approval_review.mjs` now uses two pending rows and checks the approved row stays with a chip and no button, the count goes 2 → 1 → 0, feedback hides on success, and the empty state appears only at 0. Confirmed the new assertions fail against the old script.
- 2026-11-28: feedback item PF-20261128-F01 created (no matching item found).

Study history, when enrolled:
- 2026-11-28 UTC, closeout: retrospective scope assessment **0.10**. Delivered as planned. Claude, single exposed rater. Maintainer judgment pending; measured time unknown.

Outcome: delivered. Approved rows stay on both pending pages, marked Approved. Not kept across a reload (possible follow-up: a server-side "recently approved" list).

Verification:
- `node tests/browser/approval_review.mjs` (system Chrome, desktop and 390px): PASS. Fails on the old script.
- `./v3 test --smoke`: 497 run, 497 passed. The full suite was not run.
- Screenshots of the pending table with site.css and pending-approvals.css in Gloss at 390px and 1100px: chip sits in the Approve column, rows unchanged in height on desktop; on a phone the chip replaces the full-width button.
- Not checked: the live page with a signed-in approver end to end (signing is mocked in the browser test); other themes beyond Gloss (the chip is an existing component already themed).

Final review: the diff touches `pending_approvals.js`, `approval_review.mjs`, the feedback item and index, the ledger and this record. No new component, CSS, dependency or schema change. Deploy now is enough.

Commit/merge/publication status: completion commit pending at time of writing; branch `feat/pending-approved-in-place`; not merged.

Attribution: Claude · 2026-11-28 UTC · Model: claude-opus-5-5
