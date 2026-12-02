Cycle: `v3/pending_approve_in_row`; Mode: one-shot; Record/index: [plans index](../README.md). Predecessor: [pending_approved_in_place](../pending_approved_in_place/pending_approved_in_place_one_shot.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/pending_approve_in_row`; host ledger [pending_approve_in_row.md](../effort_ledger/pending_approve_in_row.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.15**

Status: implemented and committed (PR #533); next permitted action: maintainer review.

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

Planning commit: `4527ccd` (plan only, before any implementation).

Debug log: [pending_approve_in_row_debug_log.md](pending_approve_in_row_debug_log.md)

Study history:
- 2026-12-02 UTC, intake and execution entry: **0.15**, recorded after reviewing the recording and reading `pending_approvals.js`, the template and `submitSignedApproval` (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-02: plan written and committed (`4527ccd`).
- 2026-12-02: `pending_approvals.js`: the click handler keeps each row's state in the row. The button's box is locked to its Approve size, it gets `aria-busy` and reads "Signing…" (first tried "Approving…", which is wider than the button and spilled past the card edge in the local check). Success swaps in the Approved chip at the button's size; failure inserts an error row right under that row with the message, a closed Details disclosure (step, error, technical, waited_ms, target, page, online, browser, at) and Copy, and restores Approve. The feedback card is only used when signing is missing on the page. The waiting count is recomputed from `tr[data-username]:not([data-approved])` after each success, so out-of-order finishes stay correct. `approveUser` carries the server's technical details on the error.
- 2026-12-02: `pending-approvals.css`: busy look (`cursor: progress`, opacity, 1px press, side padding given to the label inside the locked box, clipped), chip box, error row and Details styles, phone layout.
- 2026-12-02: `browser_signing.js`: `submitSignedApproval` runs each step (identity, prepare, sign, create) through `approvalStep`, which reports the step name to an optional `onStep`, enforces a per-step time limit (30 s, create 60 s; overridable through `stepLimitsMs`), aborts the request when it runs out and tags errors with `step` and `waitedMs`. `submitUrlEncoded` takes an optional `AbortSignal`. Concurrent approvals share one in-flight `ensureActionIdentity` call. `pageHasSignedActionSurfaces` now includes `[data-pending-approvals-root]` and `[data-signed-approval-form]`, so OpenPGP and the key warm while the page is idle.
- 2026-12-02: correction during verification: a cleanup replacement also changed `bindProfileApproval` (dropped `const result =`), which broke the profile page's Approve ("result is not defined"). `account_key_approval.mjs` caught it; restored, and that function is now byte-identical to base.
- 2026-12-02: pre-existing failures fixed (both failed on the base commit too, per the standing rule): `account_key_approval.mjs` waited for the Acceptance receipt link inside an access history entry that is now a closed disclosure (opens it first), and required a selected filter-tree item in the security view, which by design is not in the tree (the check now applies only when an item is selected). `access_history.mjs` expected the quiet sign-in on load to show its failure; quiet in-place sign-in stays silent by design, so the test now presses Sign in to see the failure. The same test also caught a real bug: after a quiet sign-in succeeded on load, the access history page kept showing the Sign in prompt. `access_history_auth.js` now reloads once on `forum:authenticated-in-place` while the prompt is shown, guarded so the load that reload produces (same address, within 10 s) can't reload again.

Reuse decisions confirmed: as planned. One addition: `access_history_auth.js` listens to the existing `forum:authenticated-in-place` event (as `inbox_unread.js` and `private_message_unread.js` do).

Enhancement requests: none beyond the authorized scope. The access history reload is a correction found by a pre-existing failing test, made under the maintainer's standing rule to fix such tests in the same work.

Verification:
- `node tests/browser/approval_review.mjs` (system Chrome, 1280px and 390px): PASS. It fails against the base `pending_approvals.js` / `pending-approvals.css`. It covers: step time limit naming `approval: create`; a signing failure shown in the row with closed Details naming `approval: sign`; busy state (`aria-busy`, disabled, "Signing…", label fits); row positions identical before, while busy, after success; three concurrent approvals finishing out of order; the chip keeping the button box; waiting count and empty state.
- `node tests/browser/account_key_approval.mjs`: PASS (failed on base at the receipt wait).
- `node tests/browser/access_history.mjs`: PASS (failed on base at the failure-status wait).
- `./v3 test --smoke LocalAppSmokeTest BrowserSigningNormalizationTest ApprovalPolicyTest`: 594 run, 594 passed. The full suite was not run.
- Real local server (the `invite_browser_fixture.php` harness with `PHP_CLI_SERVER_WORKERS=6`, uncommitted script): eight real pending keys; three approved at once at 1280px and two at once at 390px with the create step held open to inspect the busy state; all five ended `Approved: yes` on the server, and the three left unclicked stayed unapproved; row positions identical before, during and after (at 390px every row shifted by the same amount because the page scrolled to reach the buttons; the gaps between rows were unchanged); a simulated 500 on create showed the message and Details in that row; no page errors.
- Every theme (24) at 1280px and 390px on the real page: no row moved, the busy label fits inside its button and the card, and the Approved chip keeps the button box. Zalgo's chip differs by about 1–2px from its deliberate jitter. Screenshots checked: plain, Gloss, Bubblegum, Word97, Ochre.
- Loop guard: a page whose prompt never clears reloads once, then stops.
- Not checked: production (zenmemes.com on DreamHost FastCGI); Safari and Firefox; a real network timeout (time limits are tested with a held request and a 50 ms limit).

Outcome: delivered. Approve reacts in its own row and the list no longer moves; several approvals can run at once; every approval step has a named time limit; the pending and profile approval pages warm signing while idle. Remaining from the reviewed plan, not built: timing each approval phase and the server-side speedups (plan part C), to follow once timings are measured.

Final review: diff touches `pending_approvals.js`, `pending-approvals.css`, `browser_signing.js` (approval steps, request signal, prewarm selector), `access_history_auth.js`, three browser tests, the feedback item, this record, its ledger, debug log and the plans index. No template, dependency or schema change. Deploy now is enough.

Commit/merge/publication status: completion commit `d8f256b` on branch `feat/pending-approve-in-row`; PR #533 opened 2026-12-02; not merged.

Study history, closeout:
- 2026-12-02 UTC, closeout: retrospective scope assessment **0.25**. The planned scope landed as estimated; the two pre-existing test failures and the access history reload fix added work. Claude, single exposed rater. Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
