Cycle: `v3/cockpit_copy_trim`; Mode: one-shot; Record/index: this file, [plans index](../README.md); predecessor [operator_cockpit](../operator_cockpit/operator_cockpit_step4_implementation_summary.md) (PR #506, merged)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/cockpit_copy_trim`; host ledger [cockpit_copy_trim.md](../effort_ledger/cockpit_copy_trim.md). Standing P2 enrollment; parent `v3/operator_cockpit`.
Extended estimates: enabled
**Cycle estimate: 0.15**
Status: implemented and committed; next permitted action: push and PR (authorized), then the maintainer's review in production.

Original request (2026-12-01, after a screenshot of the annunciator on a local install): "please do these fixes, please also look for any other overly verbose things, and also, the warning in the header shows for everyone, even no session users, is that right?" The fixes are the four proposed in conversation: shorten Tests and treat old test history as stale; drop reasons that repeat the value; keep module heights even; soften the near-white border on lit modules in dark themes.

Authorization: the request above authorizes these fixes and a pass over other verbose annunciator text. The header-audience question is a question, not a change: answered in the handoff, no behavior change here.

Outcome and work type: application change to the cockpit's copy and styles. Boundary: `src/ForumRewrite/Cockpit/`, `Application::operatorCommunityChecks()` source strings, `templates/partials/annunciator.php`, `public/assets/tools.css`, `tests/OperatorCockpitTest.php`, the `status_check` concept entry.

Approach and risks:
- Tests: one failing name plus "and N more"; history older than 3 days is stale and stays unlit with its age. Risk: an operator misses real failures. Mitigation: the stale value still says how many failed and when.
- Reasons say only what the value doesn't; sources drop comments and extra columns. Risk: losing a useful hint. Mitigation: keep where-to-act hints such as "in User Access".
- Reasons cut off at three lines, full text in a title; lit modules keep the theme's normal border and rely on the pill.

Reuse decisions: same checks, rules and partial; no new component.

Completion conditions: `/tools/` on the local install from the screenshot shows Tests unlit as stale, no repeated reasons, even rows, no bright borders; `/tools/status.txt` carries the shorter text. Recovery is unchanged from the predecessor.

Concepts touched: [status check](../../concepts/status_check.md) (changed: Tests staleness rule).

Verification and recovery plan: `./v3 test --smoke OperatorCockpitTest`; screenshot in Gloss Dark with a stale failing history and a fresh one; header browser test `tests/browser/operator_status.mjs`.

Starting revision and branch: `41f2a773` on `fix/cockpit_copy_trim`.
Planning commit: `3239cd55`.

Dated execution history:
- 2026-12-01: PR #506 was already merged when this started, so the work is a new branch from `origin/main` and a new PR, per `AGENTS.md`.
- 2026-12-01: Tests names one failing test plus "and N more"; history three or more days old is stale, unlit, valued like "2 failing, 9 days ago". `TestsCheck` takes an optional clock for tests.
- 2026-12-01: Verbose pass. Reasons cut to what the value doesn't say: Keys "In User Access.", Staged "At /staged/.", Reports "N kept.", Worker "1 queued · 0 running." or "Worker stale; last run …", Rebuild "Rebuild queued.", Fastmod "Over 200 waiting.", Deploy "Newest: …" (no "last checked"), "Not a Git checkout.", Backup "Built on download, not recorded." Empty reasons where the value already says it. Sources: Fastmod without its WHERE list, Staged and Traffic point to their pages instead of shell or SQL. Tests description "test results here".
- 2026-12-01: Reasons cut off at three lines with the full text in a `title`. Lit modules keep the theme's normal border; the pill carries the level.
- 2026-12-01: Request "is the header warning right for no-session visitors?": a question; answered in the handoff, no change in this cycle.

Outcome: shorter annunciator and header-panel text, stale Tests unlit, no bright borders.
Verification:
- `./v3 test OperatorCockpitTest`: 11 run, 11 passed (Tests case covers "and 1 more" and the three-day stale rule).
- `./v3 test --smoke OperatorCockpitTest`: passed.
- `tests/browser/operator_status.mjs` (local playwright-core): ok.
- Screenshots in Dark with a 9-day-old history of failures (the reported case): Tests unlit, "2 failing, 9 days ago"; no bright borders; no overflow. Gloss Dark with a fresh failure: Warning pill, reason cut at three lines.
- Full suite not run.
Final review: diff limited to the recorded boundary plus the concept entry; no new component.
Commit/merge/publication status: completion commit pending at writing; push and PR authorized by the user.

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*
