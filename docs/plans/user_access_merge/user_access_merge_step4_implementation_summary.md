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

