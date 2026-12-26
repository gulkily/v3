> **Feature plan:** [Step 1](./first_root_bootstrap_step1_solution_assessment.md) · [Step 2](./first_root_bootstrap_step2_feature_description.md) · [Step 3](./first_root_bootstrap_step3_development_plan.md) · [Step 4](./first_root_bootstrap_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./first_root_bootstrap_debug_log.md)

Effort study: `railspike-effort` / `v3/first_root_bootstrap`; host ledger [first_root_bootstrap.md](../effort_ledger/first_root_bootstrap.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.7**

Status: Step 3 approved 2026-12-26

Approved Step 3 (Ilya, 2026-12-26): "approved step 3, Godspeed", as written.

Epic: item 2 of the [fresh install checklist](../fresh_install_checklist.md). Approved: Step 1 Option A (`26eba538f`), Step 2 as written (`bb1238107`). Branch `docs/first-root-bootstrap-step1` from `main` at `f99a502`; Step 4 implements on a new branch from it.

# Step 3: Development Plan — First root bootstrap

Storage changes: none to the read model; no table, column or index changes. A click writes the browser key's public key and identity records through the existing link path, then one approval seed through `seedApprovedIdentity`. Each write is committed by the writer as today.

## Completion Contract

- Normal entry: a fresh clone, `./v3 start`, the printed address, then the welcome's first step.
- End-to-end outcome: one click makes or reuses the browser key, publishes it to this copy and seeds it. The step then reads "You are the operator", linked to the key's root approval page, and stays that way after a reload.
- Required recovery: a failed click shows a short message with Details and Retry; Details names `./v3 approval seed`. A second claim is refused by the server.
- Deployment or external checks: none. The action exists only behind the loopback guard, so deployed servers are unaffected; a test confirms it.
- Release condition: PR merged; Ilya checks `/` on a fresh clone and on his existing clone; comfortable-fit judgment recorded.

## Key Risks

- **High risk: making a key ends the welcome.** A probe on 2026-12-26 found that linking a key adds a hidden bootstrap thread tagged `identity internal`, and `FreshLocalCopy` then says not fresh. Account's Continue probably does the same today when it publishes a key. Impact: the welcome would vanish mid-click. Early validation: Stage 1's test with a real link. Mitigation: Stage 1 makes the fresh rule ignore `internal` threads before any other work.
- **Two claims race.** Two tabs could both pass the check before either writes. Early validation: Stage 2's test. Mitigation: re-check and write under one lock.
- **Key making asks for a name.** `ensureActionIdentity` may open a name prompt on a new browser. Early validation: Stage 3 in a clean browser profile. Mitigation: use the option posting uses for a temporary name, so the click doesn't stop.

## Stage 1

**Estimate: 0.1**

- Goal: hidden identity bootstrap threads don't end the fresh state.
- Dependencies: none.
- Expected changes: `FreshLocalCopy::isFresh()` leaves out threads whose board tags include `internal`, alongside `root-001`. A `docs/concepts/fresh_install_welcome.md` "Fresh" line names the exception.
- Verification approach: extend `FreshLocalCopyTest` with an `identity internal` row, plus a test that links a real key to a seed-only copy and stays fresh. Run `./v3 test --smoke FreshLocalCopyTest LocalDevelopmentImportTest`.
- Estimate details: driver: one query and its tests; uncertainty: other `internal` threads that should end the fresh state (grep found only invitations).
- Risks or open questions:
  - Impact: an `internal` thread a person made by hand would be ignored.
  - Early warning / validation: grep writers of `internal`.
  - Mitigation: only identity bootstrap anchors and invitations write `internal` today, and neither is a thread anyone reads. The test names both.
- Canonical components/API contracts touched: `src/ForumRewrite/Support/FreshLocalCopy.php` (extend).

## Stage 2

**Estimate: 0.2**

- Goal: the server action that makes the first operator.
- Dependencies: Stage 1.
- Expected changes: a new `Support/FirstOperator` with `isOpen(string $repositoryRoot, string $seedRoot): bool`. It is true when no approval seed exists except the demo key's, read from `resources/local_seed/records/approval-seeds/`. A new `become_operator` action on `POST /local/` (`LocalDevelopmentPageController`), behind `LocalDevelopmentImport::authorize`. The action checks the key id format and that this copy knows the key's profile. Then, under one lock, it re-checks `isOpen` and calls `seedApprovedIdentity($id, 'First operator, from the welcome on this machine')`. It answers with `{status, identity_id}`, or 409 "This copy already has an operator."
- Verification approach: new `FirstOperatorTest`: demo seed only is open; a local-trust seed closes it; no token, a cross-site request or a non-loopback host is refused; a second claim gets 409; the key reads as an operator through `ApprovalPolicy::isOperator`.
- Estimate details: driver: the rule, the lock and guard tests; uncertainty: which lock the writer already holds.
- Risks or open questions:
  - Impact: a race could seed two keys.
  - Early warning / validation: the second-claim test.
  - Mitigation: a lock file next to the import token in `.git/`.
- Canonical components/API contracts touched: `LocalDevelopmentImport` (reuse), `LocalWriteService::seedApprovedIdentity` (reuse), `ApprovalPolicy::isOperator` (reuse), `LocalDevelopmentPageController` (extend with one action).

## Stage 3

**Estimate: 0.15**

- Goal: the welcome's first step.
- Dependencies: Stage 2.
- Expected changes: `renderGettingStarted` passes the token and either `firstOperatorOpen` or the list of operator keys. `getting_started.php` gains a first `<li>`. While open, it holds a "Become the operator" button and, for no script, a line with `./v3 approval seed`. Afterwards it holds "You are the operator", shown before paint only to a browser whose key is listed, as in `templates/partials/operator_grant.php`. A small `public/assets/first_operator.js` calls `ForumBrowserSigning.ensureActionIdentity` with published-identity checking on, posts `become_operator`, then shows the done state. A failure shows a short message with Details and Retry.
- Verification approach: render tests for open, closed-for-this-browser and closed-for-others; the welcome without styles reads in order. A clean Playwright profile clicks through without a name prompt.
- Estimate details: driver: three states and the reused key path; uncertainty: the name prompt.
- Risks or open questions:
  - Impact: a name prompt adds a step.
  - Early warning / validation: the clean-profile run.
  - Mitigation: the temporary-name option.
- Canonical components/API contracts touched: `templates/pages/getting_started.php`, `Application::renderGettingStarted` (extend); `ForumBrowserSigning.ensureActionIdentity` (reuse); the `operator_grant.php` toggle pattern (same pattern); `RootApprovalPageController` (link).

## Stage 4

**Estimate: 0.15**

- Goal: prove the slice end to end, and update the concepts.
- Dependencies: Stage 3.
- Expected changes: a browser test on a seed-only copy served by the local test server: click, done state, reload, root approval page lists the key as a root. A second browser sees no step and gets 409 if it posts. Concept updates: `fresh_install_welcome.md` (first step and rule), `operator_grant.md` (cross-link), `local_development_import.md` (the guard covers this action).
- Verification approach: run the new browser test, `FirstOperatorTest`, `FreshLocalCopyTest` and the smoke set. Review the final diff for duplication and scope.
- Estimate details: driver: browser test setup; uncertainty: reusing `FrontendTestServer` with a loopback guard.
- Risks or open questions:
  - Impact: a flaky browser test.
  - Early warning / validation: run it three times.
  - Mitigation: wait on the done state, not on time.
- Canonical components/API contracts touched: `tests/Support/FrontendTestServer.php` (reuse), concept docs (update).

## Stage 5

**Estimate: 0.05**

- Goal: replay Ilya's laptop check where Claude can, and hand off the rest.
- Dependencies: Stage 4.
- Expected changes: none to code. In the cloud workspace: a fresh clone, `./v3 start`, `/` before and after the click, the root approval page, and an existing copy with threads whose `/` stays the board. Screenshots go in the Step 4 summary.
- Verification approach: the screenshots and the server log. His own laptop check stays pending until he records it; a pass here doesn't replace it.
- Estimate details: driver: a real start on a fresh clone; uncertainty: the workspace's loopback differs from his.
- Risks or open questions: none beyond Stage 4's.
- Canonical components/API contracts touched: none.

## Stage 6 (revision 2026-12-26: enhancement request)

**Estimate: 0.1**

- Goal: the "Tidied list" look for the whole welcome, from the [design canvas](https://claude.ai/artifact/5QpgRRtgtYNrpgx6p2cXAq) (artboards "A — Tidied list" and "A — after the click").
- Dependencies: Stage 5.
- Expected changes:
  - A new `public/assets/getting-started.css`, loaded for `getting_started.php` through `TemplateRenderer::PAGE_STYLESHEET_PATHS`. It uses theme variables only (`--ink`, `--ink-soft`, `--line`, `--panel`, `--page-bg`), so it works in every theme and in dark mode.
  - In `getting_started.php`: numbered circles from CSS counters; step 1 filled, with a solid, normal-width button, and a check mark when done. The status line reads "Start here" until clicked. "Go to the board" and the "More to try" links move into one footer row in the same card; the separate "More to try" card goes. "First steps:" is dropped from the intro and logged as an over-verbalization data point.
  - Without styles it stays an ordered list read in order (basic-first item 8).
- Verification approach: `BoardListTest` and `FirstOperatorTest` updated; the browser check; screenshots in Plain at 1280 and 390 px, plus one other theme.
- Estimate details: driver: one stylesheet and one template; uncertainty: themes that restyle `button`.
- Risks or open questions: none beyond themes; checked in a second theme.
- Canonical components/API contracts touched: `templates/pages/getting_started.php`, `templates/partials/getting_started_links.php` (reuse), `TemplateRenderer` (one entry).

## Concepts touched

- [Fresh install welcome](../../concepts/fresh_install_welcome.md): the fresh rule ignores identity bootstrap threads; the first step. Stages 1 and 4.
- [Operator grant](../../concepts/operator_grant.md): a cross-link. Stage 4.
- [Local development import](../../concepts/local_development_import.md): its guard covers `become_operator`. Stage 4.

## Revision log

- 2026-12-26: Stage 6 added as an enhancement request during Step 4. Ilya chose the "Tidied list" mockup ("These are all great, I like tidied list the most."), then answered "go ahead and update it" when offered "add it to PR #767 as one more stage" or "a separate small cycle". Classified as changed scope, since the restyle goes past Stage 3's first step; his reply is the renewed approval. Projected total 0.7 → 0.8.

## Study checkpoint

2026-12-26 — Step 3 handoff. Projected total **0.7** for the approved scope, up from 0.6 because of Stage 1's fresh-rule fix. Stage annotations: 0.1, 0.2, 0.15, 0.15, 0.05, non-additive. Starting revision `bb1238107`.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*
