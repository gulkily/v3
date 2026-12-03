Cycle: `v3/tools_diagnostics_order`; Mode: one-shot; Record/index: [this record](./tools_diagnostics_order_one_shot.md) · [plans index](../README.md)
Debug mode: enabled ([log](./tools_diagnostics_order_debug_log.md))
Effort study: `railspike-effort` / `v3/tools_diagnostics_order`, protocol P2, reference R1 ([ledger](../effort_ledger/tools_diagnostics_order.md))
Extended estimates: enabled

**Cycle estimate: 0.03**

Status: implemented, PR open. Next permitted action: review and merge.

Follow-up to [`tools_diagnostics`](../tools_diagnostics/tools_diagnostics_one_shot.md) (PR #540, merged).

## Original request

"is there anything else that can go in that section? also, please move it above developer and operator" (2026-12-03)

## Authorization

Scope: move the Diagnostics group so it sits directly above Developer, on the Tools launcher and the Tools bar, and update the tests that fix the order. Excluded: adding tools to the group; the question about other candidates is answered in chat.

## Outcome and work type

Application. Group order becomes Your device, Reading, Community, Diagnostics, Developer, Operator. Reading: Diagnostics already sat above Developer and Operator (second, after Your device), so the request is taken as "directly above Developer".

## Approach and risks

Reorder `ToolsPageSupport::groups()` and move the two registry rows before Platform Docs. Risk: the registry test requires tools to be listed group by group in the groups' order; it catches a mismatch.

## Reuse decisions

`src/ForumRewrite/Tools/ToolsPageSupport.php` only; the launcher, the bar and the glyphs follow it.

## Completion conditions

Entry: Tools and the Tools bar. Result: Diagnostics directly above Developer in both. Handoff: PR open.

## Concepts touched

None.

## Verification and recovery plan

`ToolsRegistryTest`, `LocalAppSmokeTest::testApplicationRendersCoreRoutes`, the smoke set; a browser look at `/tools/`. The full suite is not run.

## Starting revisions and branch

Baseline `c36ca369` (`origin/main`); branch `feat/tools-diagnostics-more`.

Planning commit: `6f515921`.

## Dated execution history

- 2026-12-03: plan committed (`6f515921`); moved the group and its two rows; updated `ToolsRegistryTest`, the order check in `LocalAppSmokeTest` and the comment in `theme-nav-icons.css`.

## Outcome

Diagnostics sits directly above Developer on the launcher and the bar. Not deployed.

## Verification

- `./v3 test --smoke ToolsRegistryTest NavIconSetsTest`: 503 passed. The full suite was not run.
- Local server, `/tools/`: headings in the order device, reading, community, diagnostics, developer, operator. Passed.

## Commit/merge/publication status

Planning commit `6f515921`; completion commit `4c698ea1`; PR [#542](https://github.com/gulkily/v3/pull/542) open.

## Study history

- 2026-12-03 intake: **0.03**, single exposed Claude rater.
- 2026-12-03 closeout: retrospective **0.03**.

*— Claude · 2026-12-03 UTC · Model: claude-opus-5-5*
