Cycle: `v3/pending_approved_in_place`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/pending_approved_in_place`; host ledger [pending_approved_in_place.md](../effort_ledger/pending_approved_in_place.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: planned; next permitted action: implement.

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

Planning commit: pending before creation.

Study history:
- 2026-11-28 UTC, intake and execution entry: **0.15**, recorded after reading the pending page script and template (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-28: plan written.

Attribution: Claude · 2026-11-28 UTC · Model: claude-opus-5-5
