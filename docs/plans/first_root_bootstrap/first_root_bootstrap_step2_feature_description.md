> **Feature plan:** [Step 1](./first_root_bootstrap_step1_solution_assessment.md) · [Step 2](./first_root_bootstrap_step2_feature_description.md) · [Step 3](./first_root_bootstrap_step3_development_plan.md) · [Step 4](./first_root_bootstrap_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./first_root_bootstrap_debug_log.md)

Effort study: `railspike-effort` / `v3/first_root_bootstrap`; host ledger [first_root_bootstrap.md](../effort_ledger/first_root_bootstrap.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.6**

Status: Step 2 approved 2026-12-26

Approved Step 2 (Ilya, 2026-12-26): "approved step 2", as written.

Epic: item 2 of the [fresh install checklist](../fresh_install_checklist.md). Feedback: PF-20261130-F09. Approved direction: Step 1 Option A (`26eba538f`). Branch `docs/first-root-bootstrap-step1` from `main` at `f99a502`.

# Step 2: Feature Description — First root bootstrap

## Problem

On a new local copy, the only ways to become an operator are the terminal (`./v3 approval seed`) or pulling messages from zenmemes.com.

## User stories

- As the person who just ran `./v3 start`, I want to become this copy's operator in a click or two, so I can use operator tools without the terminal.
- As that person, with no browser key yet, I want the same click to make one.
- As someone reading the welcome without script, I want to see the terminal command instead.
- As the operator later, I want to add more operators with "Make root…", as now.

## Core requirements

- "Become the operator" is the welcome's first step. It works only on the loopback dev server, behind the guard and token the Local development page already uses.
- It is offered only while no operator exists besides the demo seed. The server refuses the write otherwise, and doesn't just hide the button.
- One click makes a browser key if there is none, with the code reactions and invites already use, then writes one approval seed for it with the existing writer.
- Afterwards, that browser sees "You are the operator", linked to its key's root approval page. This is decided before paint. Other browsers don't see the step.
- Without script, while no operator exists, the step is one line naming `./v3 approval seed`. A failed write shows a short message with Details and Retry.

## Delivery scope

Work type: application change. It covers the welcome template, one new action behind the local guard, the page script for the click, tests, and the concept docs below. No read-model table, column or index changes. The write is one approval-seed record, the format local trust already writes.

## Completion boundary

- Normal entry: a fresh clone, `./v3 start`, then the printed address.
- End-to-end outcome: one click, then that browser's key is an approved root, and profiles show it "Make root…".
- Recovery: Retry after a failed write; the terminal command always works.
- Release condition: the PR is merged, Ilya checks `/` on a fresh clone and on an existing clone, and he records a comfortable-fit judgment.

## Known user and environment

Ilya's laptop, on a fresh clone and on his existing clone. An existing clone isn't fresh, so its `/` stays the board and nothing changes there; the check confirms that. On the fresh clone, if the click fails, he can retry it or run the terminal command shown in Details. He verifies the outcome on the key's root approval page. The evidence is a screenshot of each clone's `/` and of that page after the click.

## Risks

1. **The "first" rule miscounts.** If it counts the demo seed or misses a seed written by local trust, the button may never show or may show twice. Earliest check: a Step 3 test with each kind of seed present. Mitigation: count seeds by key and leave out only the demo key from `resources/local_seed/`.
2. **Another page claims first.** A page in another tab could post to the loopback server. Earliest check: Step 3's guard test. Mitigation: require the page token and same origin, as local trust does.
3. **The new operator doesn't show at once.** If the read model lags behind the seed, the key may not read as approved until a reload. Earliest check: the slice test in Step 3. Mitigation: use the writer's existing refresh, as local trust does.
4. **Basic-first item 8.** Hidden states could show at once in a basic browser. Earliest check: the welcome without styles. Mitigation: render only the state the server knows; the browser-specific "You are the operator" uses the "Make root…" toggle pattern.

## Shared component inventory

- Welcome: `templates/pages/getting_started.php`, `Application::renderGettingStarted`, `FreshLocalCopy`. Extend with the first step.
- Guard and token: `Support/LocalDevelopmentImport` (`enabled`, `token`, `authorize`). Reuse as is.
- Seed write: `LocalWriteService::seedApprovedIdentity`, as called by `LocalDevelopmentRemoteController::trust`. Reuse; no new writer.
- Operator rule: `ApprovalPolicy::isOperator` (a seed makes an operator). Reuse.
- Key making: `ForumBrowserSigning.ensureActionIdentity` in `public/assets/browser_signing.js`, which makes a key when an action needs one; Account's Continue uses the same file. Reuse, not a copy.
- Before-paint check: the localStorage fingerprint toggle in `templates/partials/operator_grant.php`. Same pattern.
- Done link: `RootApprovalPageController` (`root_approval.php`). Link to it.
- Ruled out: `TestingSelfApproval` and "Approve current account", which are test-only.

## Concepts touched

- [Fresh install welcome](../../concepts/fresh_install_welcome.md): gains the first step and the "first operator" rule.
- [Operator grant](../../concepts/operator_grant.md): a cross-link saying the first operator comes from the welcome.
- [Local development import](../../concepts/local_development_import.md): notes that its guard and token now also cover the first-operator action.

## User flow

1. Run `./v3 start` on a fresh clone and open the printed address.
2. The welcome's first step reads "Become the operator".
3. Click it. The browser makes a key if needed, and the copy writes a seed for it.
4. The step reads "You are the operator", linked to the key's root approval page.

## Success criteria

- On a fresh clone, one click makes the browser's key an operator, shown as approved without a reload.
- Once any operator exists besides the demo key, the server refuses the action, and the button is gone for every browser.
- Requests without the page token, or not from loopback, are refused.
- An existing clone's `/` is unchanged.
- Without script or styles, the welcome reads in order, with the terminal line.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-26 — Step 2 handoff. Projected total **0.6** reaffirmed for Option A. Starting revision `26eba538f` on `main` `f99a502`. Main's 674 new commits don't touch the reused code paths.
