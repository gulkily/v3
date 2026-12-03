> **Feature plan:** [Step 1](./user_access_merge_step1_solution_assessment.md) · [Step 2](./user_access_merge_step2_feature_description.md) · [Step 3](./user_access_merge_step3_development_plan.md) · [Step 4](./user_access_merge_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/user_access_merge`; host ledger [user_access_merge.md](../effort_ledger/user_access_merge.md). Standing P2 enrollment.

Extended estimates: enabled. Stage work figures cover each stage only; they are not summed into the cycle estimate.

Cycle estimate: 0.45

Step 2 approved 2026-12-02, commit `a24fd378`.

## Concepts touched

Users directory (Members, Waiting), User Access tool, approval queue, private access, replaced keys, access history, Tools launcher, operator cockpit. No inventory changes.

## Completion Contract

- Normal entry: Users › Waiting, the Tools launcher's User Access tile, the cockpit Keys module, the "User Access" links on Activity and Forte activity, and old `/tools/user-access/` and `/tools/user-access/pending/` links.
- End-to-end: an approved member approves a key in place on Waiting; an operator confirms private access on the same page and sees the change in Access history.
- Recovery: an unapproved visitor on an old link reaches Waiting's existing "Only approved users…" message; approval and confirmation failures keep their inline message with Details; an operator whose session needs resuming gets the existing sign-in card on Waiting and returns there.
- Deployment: no schema or rebuild; Deploy now only. `/users/pending` already bypasses static serving.
- Release: merged PR, deployed, and the Waiting page checked on zenmemes.com by the maintainer.

## Key Risks

- **Narrower visibility.** Cards move from a public page to an approved-only one. Validation: search templates, docs and agent docs for links to `/tools/user-access/` in Stage 1. Mitigation: detail pages unchanged.
- **Scripts on a new page.** Private-access Confirm and access-history sign-in scripts have only run under Tools. Validation: Stage 1 browser check, signed in as operator and as plain member. Mitigation: load the same asset list the Tools page uses.
- **Icons keyed by URL.** Changing the launcher href without every icon set drops the icon. Validation: `NavIconSetsTest` and a look in each theme in Stage 3.

## Stage 1

**Estimate: 0.15**

- Goal: Users › Waiting shows the queue plus the three access cards, with their scripts.
- Dependencies: approved Step 3.
- Expected changes: move the Replaced keys, Waiting for private access and Access history cards out of `user_access.php` into partials; one controller method builds the Waiting page with the queue data and the card data (the current `UserAccessController::index` card gathering, reused); the Waiting template renders the cards below the queue, each only when it has items or, for history, when the viewer can review or resume; the sign-in card's return address becomes `/users/pending#access-history`. Search all links to the Tools pages and list them for Stage 3.
- Verification approach: `UserAccessTest`, `PrivateAccessConfirmationTest`, smoke set; browser check of Confirm and the sign-in card on Waiting at desktop and phone widths.
- Estimate details: driver: moving cards and their script loading; uncertainty: resume-session flow on a non-Tools page.
- Risks or open questions:
  - Impact: a card that silently fails to confirm.
  - Early warning / validation: the browser check above.
  - Mitigation: keep the existing scripts and error Details unchanged.
- Canonical components/API contracts touched: `templates/pages/users_pending.php`, `partials/private_access_waiting.php`, `access_history_auth.php`, `access_history_event.php`, `UserAccessController`, `ProfilePageController::pendingDirectory`, `private_access_confirm.js`, `access_history_auth.js`.

## Stage 2

**Estimate: 0.10**

- Goal: one queue; the Tools User Access pages redirect.
- Dependencies: Stage 1.
- Expected changes: `/tools/user-access/` and `/tools/user-access/pending/` answer with a permanent redirect to `/users/pending`, using the existing redirect helper as the Inbox → Unread move did; remove `user_access.php`, the Waiting template's Tools variant (`accessManagement`) and its Tools link, and the Tools branch in `pending_approvals.js`; drop the routes from the live-route list where only the redirect remains. Account and profile detail routes stay.
- Verification approach: `UserAccessTest`, `RootApprovalPageTest`, `ApprovalSeedCommandTest`, `UrlHintsTest`, the affected `LocalAppSmokeTest` and `WriteApiSmokeTest` cases updated from the Tools queue to `/users/pending`; redirect status and target asserted.
- Estimate details: driver: test updates across smoke files; uncertainty: low.
- Risks or open questions:
  - Impact: a stale test or caller still expecting the Tools queue.
  - Early warning / validation: grep for the old paths returns only redirects, detail pages and plan history.
  - Mitigation: update callers in this stage.
- Canonical components/API contracts touched: `Application` routing and `sendRedirect`, `FrontController` static bypass, `pending_approvals.js`.

## Stage 3

**Estimate: 0.10**

- Goal: every entry point leads to Waiting.
- Dependencies: Stage 2.
- Expected changes: Tools launcher User Access entry becomes a standalone link to `/users/pending`; icon mappings for that href in every icon set (pixel art, smooth lines, Bubblegum), launcher and Tools subnavigation; cockpit Keys module link; usage-report page names; "User Access" links on Activity, Forte activity and the access-history sign-in page; platform docs and agent docs that name the old pages.
- Verification approach: `NavIconSetsTest`, `OperatorCockpitTest`, `UsageNamesTest`, `UsagePageKindTest`, smoke set; screenshots of the Tools launcher in Word97, Gloss and Bubblegum.
- Estimate details: driver: icon CSS across sets; uncertainty: low.
- Risks or open questions: missing icon in one theme; validated by the test and screenshots.
- Canonical components/API contracts touched: `ToolsPageSupport::navOptions`, `theme-nav-icons.css`, `Cockpit/StatusModules.php`, `UsageReports/UsageNames.php`.

## Stage 4

**Estimate: 0.05**

- Goal: end-to-end check and PR.
- Dependencies: Stages 1–3.
- Expected changes: none to code unless the check finds something; implementation summary; PR with a checkout snippet.
- Verification approach: local server walk-through: Tools → User Access → approve a key → confirm private access → Access history shows both; old URLs redirect; unapproved visitor sees the message. Final diff review. Full suite not run.
- Estimate details: driver: local signed approvals; uncertainty: low.
- Risks or open questions: none beyond the above.
- Canonical components/API contracts touched: none new.

## Study snapshot

2026-12-02 UTC. Rater: Claude (single, exposed). Scope v1, R1, P2, baseline `a24fd378`. Projection **0.45** reaffirmed; four stages (stage work 0.15, 0.10, 0.10, 0.05, not summed).

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
