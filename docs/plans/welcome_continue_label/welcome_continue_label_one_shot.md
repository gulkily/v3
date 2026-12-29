# Welcome page button says Continue

Cycle: `v3/welcome_continue_label`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/welcome_continue_label.md)

Extended estimates: enabled

**Cycle estimate: 0.03**

Status: planned on `fix/welcome-continue-label`; next permitted action: planning commit, then implement and verify.

Storage changes: none.

## Original request

2026-12-28 (2026-12-29 UTC), after a status check on the universal welcome page (`v3/basic_first_welcome`): "please change Enter to Continue"

Predecessor: [basic_first_welcome](../basic_first_welcome/basic_first_welcome_step4_implementation_summary.md) (PR #768, merged into `main`).

Feedback items: none matches (searched `docs/feedback/items/` for welcome and IE6; `PF-20261129-F06` covers the broader IE6 theme request).

## Authorization

The user explicitly asked to change the welcome page button label from `Enter` to `Continue`. Scope is bounded to that button label, its tests, and a brief note in the basic-first checklist so later stages use `Continue`. Excluded: Stages 3 to 8 of `basic_first_welcome`, pushing, opening a PR, merging, or deployment.

## Outcome and work type

Application change. On `/welcome/`, a capable browser displays a `Continue` button instead of `Enter`, and pressing `Continue` opens `/home/`. Older browsers (IE6, IE7, IE8) and browsers without scripts remain unchanged.

## Approach and risks

Update the button caption and comment in `public/assets/welcome.js` while keeping pure ECMAScript 3 syntax for IE6 compatibility. Update `tests/WelcomePageTest.php` to assert `Continue`. Append a dated note in `docs/plans/basic_first_checklist.md` so Stages 3 to 8 use `Continue` without altering completed predecessor plans.

- **Risk: accidentally introducing non-ES3 syntax into `public/assets/welcome.js`.** Impact: IE6 stops with a script error before showing the under-construction message. Early validation: `WelcomePageTest::testScriptAvoidsSyntaxAndMethodsThatIe6Lacks` and `node` harness check. Mitigation: change only the caption string and comment; keep all `var` and ES3 DOM calls intact.
- **Risk: stale `Enter` reference in later `basic_first_welcome` stages.** Impact: Stage 4 or Stage 7 could reintroduce `Enter`. Early validation: inspect `docs/plans/basic_first_checklist.md`. Mitigation: record the label decision in the checklist.

## Reuse decisions

| File | Decision |
| --- | --- |
| `public/assets/welcome.js` | Extend in place: change button text from `Enter` to `Continue`. No new script or markup. |
| `templates/welcome.php` | Reuse unchanged: plain HTML markup has no `Enter` text. |
| `src/ForumRewrite/Host/WelcomePage.php` | Reuse unchanged: route and inlining already serve `welcome.js`. |
| `tests/WelcomePageTest.php` | Update the existing capable-browser test and comments to expect `Continue`. |
| `docs/plans/basic_first_checklist.md` | Append a dated decision note for Item 9 so future stages follow `Continue`. |

## Completion conditions

- Normal entry: a visitor opens `/welcome/` in a capable browser.
- End-to-end result: the page renders `Connection works`, `Browser works`, and a `Continue` button; clicking `Continue` navigates to `/home/`.
- Required recovery: with scripts disabled, the plain `Full site` link to `/home/` still works; in an old browser lacking `querySelector` or `addEventListener`, the page still shows `A version for this browser is under construction` with the `Full site` link.
- External verification: real IE6, IE7, and IE8 VM checks remain pending with the maintainer, as in `v3/basic_first_welcome`.
- Handoff condition: committed locally on `fix/welcome-continue-label`; no push or merge.

## Concepts touched

None. The welcome page concept entry is planned for Stage 8 of `v3/basic_first_welcome`.

## Verification and recovery plan

- Run `./v3 test --smoke WelcomePageTest HomeAddressTest DiagnosticsPageTest` (smoke set plus welcome/home/diagnostics tests; full suite not run).
- Render `/welcome/` in headless Google Chrome against a local PHP server at desktop and phone widths to verify `Continue` renders cleanly, has no overflow, and navigates to `/home/`; verify no-script rendering and old-browser simulation.
- Run `git diff --check` and inspect the full diff before committing.
- Inapplicable checks: database/read-model migrations (no storage changes), theme/icon checks (`/welcome/` is deliberately unstyled plain HTML outside the theme system).

## Starting revisions and branch

- Branch: `fix/welcome-continue-label` from `origin/main` `bfaa634e5`.
- Planning commit: pending.

## Study history

2026-12-29: intake and plan handoff **0.03**, scope v1, starting revision `bfaa634e5`, R1/P2. Single exposed rater: `public/assets/welcome.js` and `tests/WelcomePageTest.php` were inspected before rating, so a pristine intake is missing.

*— Antigravity · 2026-12-29 UTC*
