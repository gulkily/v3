Cycle: `v3/pending_approve_in_row`; Mode: one-shot; Record/index: [plans index](../README.md). Predecessor: [pending_approved_in_place](../pending_approved_in_place/pending_approved_in_place_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/pending_approve_in_row`; host ledger [pending_approve_in_row.md](../effort_ledger/pending_approve_in_row.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: planned; next permitted action: implementation on `feat/pending-approve-in-row`.

Original request (ilyag, 2026-12-02, in a Claude chat with a screen recording of /users/pending): "we've improved the /users/pending page and how it responds to clicks of approve, but it still has issues. can you please review this video and make a plan for improvement." After the review: "we don't need to undo. it's ok if we do multiple concurrently, it should keep up. the other issue is: the progress thing at the top pushes the whole list down and then it jumps again when the progress goes away". Then: "Please go ahead. Thank you. Work all the way up to a PR."

Feedback item: [PF-20261129-F10](../../feedback/items/PF-20261129-F10.txt) (Approve button reacts in its row; status line must not shift the list).

Authorization: the maintainer approved the reviewed plan (rev 2) and asked for the work through to an open PR, 2026-12-02. Scope: parts A and B of that plan plus the prewarm selector from C. Excluded: Undo (declined); timing every approval step and the server-side speedups (rest of C, later cycle after measuring); merge and deploy.

What the recording showed (11 s, Gloss, desktop): each Approve un-hides the feedback card above the table ("Preparing and signing approval..."), which pushes every row down about 37px; about 2 s later the card hides and the rows jump back. After the second click the pointer ended on the next row's Approve. The clicked button looked unchanged while signing.

Outcome and work type: application change. On Users › Waiting (`/users/pending`, the only page that loads this table):
- Approve shows its progress in its own row: the button reads "Approving…", looks pressed and busy, and keeps its size. Nothing above the table appears or disappears, so no row moves.
- Success swaps the button for the Approved chip in a box the same size as the button.
- A failure shows a short message under that row's button, with a closed Details disclosure (step, error, waited time, conditions) and Copy, and the button comes back for retry. A page-wide failure (signing script missing) still uses the feedback card, which only appears when something has gone wrong.
- Several rows can be approved at once. Each row keeps its own state; the waiting count is recomputed on each success. Concurrent approvals share one in-flight identity check.
- Every approval step has a time limit that names the step.
- The pending page counts as a signed-action page, so OpenPGP and the key are warmed while the page is idle instead of on the first click.

Approach and risks:
- Client only. Risk: concurrent `ensureActionIdentity` calls racing when the key isn't loaded yet; mitigated by sharing one in-flight promise for approvals. Server writes are already serialized under the execution lock (`LocalWriteService::executionLock`), so concurrent `create_prepared_approval` calls queue rather than collide.
- A request that times out on the client may still land on the server. The timeout message says so and suggests reloading to check, rather than claiming nothing happened.
- Prewarm selector change affects only pages with the pending table or the profile approval form.

Reuse decisions:
- `public/assets/pending_approvals.js` changes in place. `templates/pages/users_pending.php` keeps its markup (feedback card stays for page-wide failures).
- Approved chip: existing `chip chip--approved` (site.css), sized by a pending-page rule.
- Busy button: same pattern as `.deploy-prompt__button:disabled` and `[data-action="redeem-invitation"]:disabled` (`cursor: progress; opacity`), added in `pending-approvals.css`.
- Error details: same shape as `local_message_pull.js` `setStatus` (closed `<details>`, `Key: value` lines, Copy). There is no shared helper; extracting one is out of scope.
- Signing: `ForumBrowserSigning.submitSignedApproval` in `browser_signing.js`, extended with an optional `onStep` callback and a per-step time limit; existing callers are unaffected.
- Prewarm: existing `scheduleIdentityPrewarm` / `pageHasSignedActionSurfaces`; add the pending root and the profile approval form to its selector.

Completion conditions: on the pending page, clicking Approve changes only that row's button; no row's position changes before, during or after; success shows the chip, failure shows the message and Details in that row with Approve back; three rows approved in quick succession all end Approved with the right count. Recovery: revert the commit; no schema or data change. Deploy with Deploy now.

Concepts touched: none.

Verification plan: extend `tests/browser/approval_review.mjs` (row positions recorded before, while busy, after success and after a failure; three concurrent approvals; Details on failure; step timeout) at 1280px and 390px; run it plus `./v3 test --smoke` and `LocalAppSmokeTest` (asserts the pending page assets). Screenshot the pending page in Gloss at 1280px and 390px while busy, after success and after failure. Full suite not run.

Starting revisions and branch: `feat/pending-approve-in-row` from `origin/main` `9e65142`.

Planning commit: pending.

Debug log: [pending_approve_in_row_debug_log.md](pending_approve_in_row_debug_log.md)

Study history:
- 2026-12-02 UTC, intake and execution entry: **0.15**, recorded after reviewing the recording and reading `pending_approvals.js`, the template and `submitSignedApproval` (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-02: plan written.

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
