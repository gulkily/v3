Cycle: `v3/pending_empty_on_reload`; Mode: one-shot; Record/index: [plans index](../README.md).

Status: implemented; next permitted action: maintainer review (PR).

Authorization: maintainer approved the plan on 2026-12-09 with "go ahead to pr, please."

Original request: "on the /users/pending page, if i'm approving from the list and all are approved, this dialog is displayed at the top of the page, which shifts the page downwards ... i think the best thing would be for this to not show up on an existing page unless it's reloaded" (ilyag, 2026-12-09).

Storage changes: none.

Outcome and work type: application change. On Users › Waiting (`/users/pending`), approving the last waiting person no longer reveals the "No one is waiting." card above the table, so nothing shifts down. The approved rows (with their Approved chips) stay where they are. The empty-state card still shows when the page is loaded or reloaded with nobody waiting (server-rendered, unchanged). The Waiting (N) tab still counts down in place, to Waiting (0).

Approach and risks:
- Change `public/assets/pending_approvals.js`: `updateWaitingCount()` stops un-hiding `[data-role="pending-approvals-empty"]`; drop the now-unused `emptyState` lookup. The template (`templates/pages/users_pending.php`) already decides the empty state at render time and stays as is.
- Considered: (A) never reveal the card in place (chosen; the tab count already says 0 and every row shows Approved); (B) reveal it below the table instead of above (still a layout change mid-task, and a new placement for no clear gain).
- Tools › User Access loads the same script but has no empty-state card, so it is unaffected.
- Risk: low; one client-side branch removed.

Reuse decisions: no new component, CSS or copy. Existing server-rendered empty state reused as the only path.

Completion conditions: approving every waiting row leaves the page layout unchanged (no card appears above the table), the tab reads Waiting (0), and a reload with nobody waiting shows "No one is waiting." as before.

Verification and recovery plan: update `tests/browser/approval_review.mjs` (currently asserts the empty card becomes visible at 0, around lines 144–146) to assert it stays hidden after the last approval and the table is still shown; confirm the new assertion fails on the old script. Run `node tests/browser/approval_review.mjs` plus `./v3 test --smoke` (not the full suite). Deploy with Deploy now. Recovery: revert the script.

Starting revisions and branch: `fix/pending-empty-on-reload` from `origin/main` `17da672ca`.

Planning commit: `a96d37c10` (plan only, before any implementation).

Dated execution history:
- 2026-12-09: `pending_approvals.js` no longer un-hides the empty-state card in `updateWaitingCount()`; the unused `emptyState` lookup is removed. Template unchanged.
- 2026-12-09: `tests/browser/approval_review.mjs` now asserts, after the last approval, Waiting (0), the empty card still hidden, the table visible and row positions unchanged. Confirmed it fails against the old script.

Outcome: delivered as planned.

Verification:
- `node tests/browser/approval_review.mjs` (Playwright Chromium, desktop and 390px): PASS. Fails on the old script.
- `./v3 test --smoke`: 507 run, 507 passed. The full suite was not run.
- Not checked: the live page with a signed-in approver end to end (signing is mocked in the browser test).

Final review: the diff touches `pending_approvals.js`, `approval_review.mjs` and this record. No new component, CSS, dependency or schema change. Deploy now is enough.

*Claude · 2026-12-09 UTC · Model: claude-opus-5-5*
