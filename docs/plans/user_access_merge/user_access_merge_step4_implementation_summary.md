> **Feature plan:** [Step 1](./user_access_merge_step1_solution_assessment.md) · [Step 2](./user_access_merge_step2_feature_description.md) · [Step 3](./user_access_merge_step3_development_plan.md) · [Step 4](./user_access_merge_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/user_access_merge`; host ledger [user_access_merge.md](../effort_ledger/user_access_merge.md). Standing P2 enrollment.

Extended estimates: enabled.

Cycle estimate: 0.45

Planning commits: Step 1 `642137c6`, Step 2 `a24fd378`, Step 3 `5296d7dc`, all on `feat/user-access-merge`.

Step 4 entry (2026-12-02 UTC): projection **0.45** reaffirmed from Step 3. Stage originals copied from Step 3 (0.15, 0.10, 0.10, 0.05). Baseline smoke set: 513 run, 513 passed, including `UserAccessTest` and `PrivateAccessConfirmationTest`.

## Stage 1 - Cards on Users › Waiting

**Original estimate: 0.15**

**Retrospective stage work: 0.10**

- Changes:
  - Moved Replaced keys, Waiting for private access and Access history out of `templates/pages/user_access.php` into `templates/partials/user_access_cards.php`; both pages render the one partial. The history sign-in card now returns to `/users/pending#access-history`.
  - `UserAccessController::waiting()` serves `/users/pending` with the queue plus the cards; card data and scripts come from one `accessCards()` method shared with the Tools page. `ProfilePageController::pendingDirectory()` removed.
- Verification:
  - `./v3 test --smoke UserAccessTest PrivateAccessConfirmationTest RootApprovalPageTest`: one failure from my own new assertion (it expected an unfingerprinted script path); fixed, then `PrivateAccessConfirmationTest` 14/14 passed. The rest of that run passed (520 of 521).
  - New assertion: Waiting shows the private-access rows and loads the Confirm script.
- Notes:
  - Links to the old Tools pages found for Stage 3: `templates/pages/activity.php`, `forte_activity.php`, `access_history_auth.php`, `users_pending.php`, `Cockpit/StatusModules.php`, `ToolsPageSupport.php`, `theme-nav-icons.css`, `UsageNames.php`, tests listed in Stage 2.
  - Estimate details: original scope unchanged; no revisions.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

## Stage 2 - One queue, Tools addresses redirect

**Original estimate: 0.10**

**Retrospective stage work: 0.10**

- Changes:
  - `/tools/user-access`, `/tools/user-access/`, `/tools/user-access/pending` and `/tools/user-access/pending/` answer 301 to `/users/pending` through `RouteServices::sendRedirect`, as Inbox → Unread does.
  - Removed `templates/pages/user_access.php` (its Accounts list repeated Members), `UserAccessController::index()` and `pending()`, and the Waiting template's Tools variant. Queue rows now always link to `/profiles/…`.
  - `pending_approvals.js` kept unchanged: its Tools branch belongs to the key review page under `/tools/user-access/profiles/…`, which stays.
  - Tests moved from the Tools queue to `/users/pending/`: `UserAccessTest` (now asserts the 301s, including through the host), `PrivateAccessConfirmationTest`, `KeyBootstrapTest`, `ApprovalSeedCommandTest`, `LocalAppSmokeTest::testApplicationRendersCoreRoutes`, and the pending-directory and security-review cases in `WriteApiSmokeTest`.
- Verification:
  - `./v3 test --smoke` plus the classes and cases above: 549 run, 547 passed; the 2 failures expected the removed "Users Awaiting Approval" heading and the old forbidden message. Updated, then rerun: 2/2 passed. Five more pending-directory and approval cases: 5/5 passed.
- Notes:
  - `UrlHintsTest` uses `/tools/user-access/pending/` only as a sample URL for hint normalization; left as is.
  - Estimate details: original scope unchanged; no revisions.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

## Stage 3 - Every entry point leads to Waiting

**Original estimate: 0.10**

**Retrospective stage work: 0.20**

- Changes:
  - Tools launcher: User Access is now a standalone entry (↗) pointing at `/users/pending`; its icon mapping in `theme-nav-icons.css` follows the new href in every set (launcher and Tools subnavigation).
  - Cockpit Keys module, the "User Access" links on Activity, Forte activity and the access-history sign-in page now go to `/users/pending` (history links to `#access-history`).
  - Usage reports: `/users/pending` named "Users › Waiting" (it would otherwise take the launcher's "User Access" label).
  - `TemplateRenderer` page stylesheets: the Waiting page now loads `access-history.css` and `private_access.css`; the removed `user_access.php` entry is gone. Found in the browser walk-through: without it the history card rendered unstyled.
  - Concept and reference docs that said "Tools → User Access" now say Users › Waiting, or name the key page route: `replaced_key`, `private_key_access`, `operator_grant`, `status_check`, `v3_cli`, `authentication_modes`, `account_key_approval_safety`.
  - Tests: `UserAccessTest`, `OperatorCockpitTest`, `LocalAppSmokeTest` (launcher order, icon CSS); browser tests `access_history`, `account_key_approval`, `key_retirement` updated to the new addresses. New `tests/browser/user_access_waiting.mjs` covers the journey end to end.
- Verification:
  - `./v3 test --smoke UserAccessTest PrivateAccessConfirmationTest OperatorCockpitTest NavIconSetsTest UsageNamesTest UsagePageKindTest KeyBootstrapTest` plus the two `LocalAppSmokeTest` cases and the security-review `WriteApiSmokeTest` case: 541 run, 541 passed.
  - `node tests/browser/user_access_waiting.mjs`: passed (301s from both old addresses, launcher → Waiting, approve in place, Access history after reload, no horizontal overflow in Gloss, Word97 and Bubblegum at 390 and 1280, Activity's User Access link, no page errors). Screenshots inspected.
  - `node tests/browser/private_access_card.mjs`: passed.
- Notes:
  - **Pre-existing browser failures (baseline `5c3d8755`, reproduced in a clean worktree before any change):** `access_history.mjs` (the private-site sign-in failure state and Sign in button never appear), `account_key_approval.mjs` (expected an approval confirm dialog removed in `2fb6a546`; then expects Access history in Forte's filter tree, which hides it on purpose; then the security detail pane doesn't show its Acceptance receipt link), `key_retirement.mjs` (a Users row link is never visible to click). I fixed the two stale assertions in `account_key_approval.mjs` (no dialog; open the security view by address); the rest are outside this cycle's area and are raised for the maintainer to decide on, per the fix-baseline-failures rule.
  - Estimate details: stage work revised to 0.20 at completion (new understanding: page stylesheet map, docs sweep and baseline browser investigation). Cycle projection revised to **0.55**.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

## Stage 4 - End-to-end check and PR

**Original estimate: 0.05**

**Retrospective stage work: 0.05**

- Changes: none to code. Closeout of this summary, the ledger and the PR.
- Verification:
  - Local server journey in `tests/browser/user_access_waiting.mjs` (Stage 3) covers the Completion Contract's normal entry, approve-in-place, Access history and old-address recovery. The unapproved-visitor message on Waiting is covered by `UserAccessTest` and `WriteApiSmokeTest`.
  - Final diff review of `5c3d8755..HEAD`: `git diff --check` clean after trimming this file's trailing blank line; no dependency changes (`playwright-core` was installed locally with `--no-save` from the existing `package.json`); no schema or read-model changes.
  - Full suite not run (maintainer runs it).
- Notes: deployment is Deploy now only; production acceptance pending.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

## Closeout

- Completion Contract: met locally; production check pending the maintainer.
- Planning commits `642137c6`, `a24fd378`, `5296d7dc`; stage commits for Stages 1–3 and this closeout commit.
- Pending: decision on the three pre-existing browser failures listed under Stage 3.
- Retrospective scope assessment (not a measured actual): **0.55**. The delivered scope matches Step 3; the overrun came from the page stylesheet map, the docs sweep and investigating baseline browser failures. Maintainer comfortable-fit judgment: pending.
