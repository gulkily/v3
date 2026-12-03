Cycle: `v3/pending_approve_queue_same_name`; Mode: one-shot; Record/index: [plans index](../README.md). Predecessor: [pending_approve_in_row](../pending_approve_in_row/pending_approve_in_row_one_shot.md) (PR #533, merged).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/pending_approve_queue_same_name`; host ledger [pending_approve_queue_same_name.md](../effort_ledger/pending_approve_queue_same_name.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.08**

Status: planned; next permitted action: implementation on `fix/pending-approve-queue-same-name`.

Original request (ilyag, 2026-12-02, Claude chat, after PR #533 was merged and tried): "when i click about 10 buttons in a row, i eventually get messages like this" — "Approval context changed. Refresh and review the account and key again before signing." with Details `step: approval: create`, target a guest key. After the cause was explained (two options offered: queue, auto-retry, or drop the count from the signed context): "yes, queue the same name, please."

Feedback item: [PF-20261129-F10](../../feedback/items/PF-20261129-F10.txt) (follow-up on the same item).

Cause: `LocalWriteService::finalizePreparedApproval` compares the context prepared for the approval with a fresh one. The context includes `existing_key_count`, the number of approved keys the target's username already has (`ApprovalPolicy::evaluate`). Approving one key for a username raises that count, so a second approval for the same username (guest, claude) that was prepared before the first finished is rejected. The count is also inside the signed record (`Approval-Context-SHA256`) and receipts are checked against that hash (`ApprovalAcceptance::validate`), so the server cannot just ignore it at finalize. Approvals for different usernames do not affect each other.

Authorization: the maintainer chose the queue option, 2026-12-02. Scope: queue same-name approvals on the pending page; a clearer server message when only the count changed. Excluded: auto-retry; changing the signed context format; merge and deploy.

Outcome and work type: application change. On Users › Waiting:
- Approvals for different usernames still run at once.
- A second approval for a username that already has one in flight waits: its button reads "Queued…" (busy, same box) and starts signing when the earlier one finishes, whether that one succeeded or failed.
- When the server rejects an approval because only the username's approved-key count changed (another approval, e.g. from another tab or operator, finished first), the message says that and asks to approve again, instead of asking to review the account and key. Any other context change keeps the existing message.

Approach and risks:
- Client: a map from lowercased `data-username` (the read model's `username_token` is the lowercased username) to the tail of that name's chain of approvals in `pending_approvals.js`. An empty username is not queued.
- Server: in `finalizePreparedApproval`, if the prepared and fresh contexts are equal apart from `existing_key_count`, throw "Approval context changed: another approval for this username finished first. Approve again." The classification moves from `new_account` when the count leaves 0, so a first key for a username still gets the review message.
- Risk: a queued approval waits up to the earlier one's step limits; acceptable, and each step still has its own limit once it starts.

Reuse decisions: same click handler, busy style and row error from `pending_approve_in_row`; `approvalStep`'s limits unchanged; server keeps the existing exception path (message text only).

Completion conditions: clicking Approve on several rows quickly, including several with the same name, ends with every row Approved and no "Approval context changed" error; different names still overlap. Recovery: revert; no schema, record-format or data change.

Concepts touched: none.

Verification plan: extend `tests/browser/approval_review.mjs` (two same-name rows: one create in flight, second "Queued…", then signs after release; different names still concurrent); `ApprovalPolicyTest` for the new message on a count-only change and the old one on a policy change; real local server with several keys of the same username clicked at once; `./v3 test --smoke ApprovalPolicyTest LocalAppSmokeTest`. Full suite not run.

Starting revisions and branch: `fix/pending-approve-queue-same-name` from `origin/main` `3564eaf`.

Planning commit: pending.

Debug log: [pending_approve_queue_same_name_debug_log.md](pending_approve_queue_same_name_debug_log.md)

Study history:
- 2026-12-02 UTC, intake and execution entry: **0.08**, recorded after diagnosing the cause in code (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-02: plan written.

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
