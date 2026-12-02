> **Feature plan:** [Step 1](./user_access_merge_step1_solution_assessment.md) · [Step 2](./user_access_merge_step2_feature_description.md) · Step 3 (pending) · Step 4 (pending)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/user_access_merge`; host ledger [user_access_merge.md](../effort_ledger/user_access_merge.md). Standing P2 enrollment.

Extended estimates: enabled.

Cycle estimate: 0.45

Step 1 approved 2026-12-02 (Option B), commit `642137c6`.

## Problem

Users › Waiting and Tools › User Access › Pending approvals show the same queue. Tools › User Access also repeats the member list, and it holds the only private-access, replaced-key and access-history views on a page people rarely open.

## Concepts touched

Users directory (Members, Waiting), User Access tool, approval queue, private access, replaced keys, access history, Tools launcher, operator cockpit. No inventory additions; "User Access" becomes a name for the Users › Waiting page rather than a page of its own.

## User stories

- As an approved member, I want every key waiting on someone in one place, so I don't check two pages.
- As an operator, I want to confirm private access and see recent access changes where I already approve keys.
- As an operator, I want the cockpit's Keys module to open the queue it counts.
- As anyone with an old User Access link or bookmark, I want it to still land somewhere useful.

## Core requirements

- Users › Waiting keeps the approval queue first, unchanged, including approve-in-place.
- Below the queue, three cards appear only when they have something to show: Waiting for private access, Replaced keys, and Access history (recent items with "View all", or the sign-in card for an operator whose session needs resuming).
- `/tools/user-access/` and `/tools/user-access/pending/` redirect permanently to `/users/pending`. Account and key detail pages under `/tools/user-access/accounts/…` and `/profiles/…` keep their URLs and behaviour.
- The Accounts list is removed. Members is the directory, and each user page keeps its "Manage access" link.
- The Tools launcher's User Access entry, its icon in every icon set, and the cockpit Keys module point at `/users/pending`.

Assumed answer to the Step 1 open question: the Waiting tab count stays as it is (keys awaiting approval only). Private access shows as a card. Say so if you want it counted in the tab.

## Delivery scope

Application change. No schema, read-model or deployment changes. No new access powers: each card keeps its current gate (private-access Confirm stays operator-only; history stays security-review-gated).

## Completion boundary

- Normal entry: the Users nav → Waiting, the Tools launcher's User Access, the cockpit Keys module, or an old `/tools/user-access/` link.
- End-to-end: an approved member sees the queue and approves a key in place; an operator confirms a private-access key on the same page and sees it in Access history.
- Recovery: a visitor who is not approved, following an old link, gets the existing Waiting-page message that names the next step. A failed approval or confirmation shows the existing inline error with Details.
- Release: merged and deployed with the usual Deploy now; no rebuild needed.

## Risks

- **Narrower visibility.** The three cards become approved-only, as Waiting is. Today Tools › User Access shows them to anyone. Impact is small (nothing on them is needed by visitors). Validate in Step 3 that no other page or agent relies on the public page; mitigate by keeping detail pages unchanged.
- **Scripts moving pages.** The access-history sign-in and private-access Confirm scripts were only loaded under Tools. Validate early in a browser on the Waiting page, signed in and signed out.
- **Icon mapping by URL.** Icons are keyed on the launcher's href. Changing it without updating every icon set drops the icon; `NavIconSetsTest` plus a look in each theme covers it.
- **Stale links and tests.** Several tests, usage-report names and docs reference the Tools URLs. Update them in the same change so the redirect is the only path left.

## Shared component inventory

- `templates/pages/users_pending.php` + `public/assets/pending_approvals.js`: the queue. Reuse as is; drop its `accessManagement` Tools variant.
- `templates/pages/user_access.php`: source of the three cards. Move them into partials rather than copy them; `partials/private_access_waiting.php`, `access_history_auth.php` and `access_history_event.php` are reused.
- `public/assets/private_access_confirm.js`, `access_history_auth.js` and their signing loaders: reused, loaded on the Waiting page.
- `UserAccessController` (index/pending) and `ProfilePageController::pendingDirectory`: one controller ends up serving Waiting; the other's routes become redirects.
- `ToolsPageSupport::navOptions`: the User Access entry becomes a standalone link, like Activity.
- `public/assets/theme-nav-icons.css`, `Cockpit/StatusModules.php`, `UsageReports/UsageNames.php`: href updates.

## User flow

1. An operator opens Tools and taps User Access (or the lit Keys module).
2. Users › Waiting opens with the queue on top.
3. They approve two keys; the rows stay, marked Approved.
4. They scroll to Waiting for private access and tap Confirm on one key.
5. Access history below shows the new entries.

## Success criteria

- Exactly one page renders the approval queue; both Tools URLs answer with a redirect to it.
- Every card that was unique to User Access is reachable from Users › Waiting with the same gates.
- The Tools launcher, cockpit and every icon set point to the new address; `NavIconSetsTest` passes.
- Focused tests for user access, private access confirmation, root approval and the cockpit pass, with the smoke set.

## Enhancement Requests

None.

## Study snapshot

2026-12-02 UTC. Rater: Claude (single, exposed). Scope v1, R1, P2, baseline `642137c6`. Projection **0.45** reaffirmed: the defined outcome matches the Step 1 recommendation.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
