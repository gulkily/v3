Cycle: `v3/cockpit_copy_trim`; Mode: one-shot; Record/index: this file, [plans index](../README.md); predecessor [operator_cockpit](../operator_cockpit/operator_cockpit_step4_implementation_summary.md) (PR #506, merged)
Debug mode: enabled
Effort study: `railspike-effort` / `v3/cockpit_copy_trim`; host ledger [cockpit_copy_trim.md](../effort_ledger/cockpit_copy_trim.md). Standing P2 enrollment; parent `v3/operator_cockpit`.
Extended estimates: enabled
**Cycle estimate: 0.15**
Status: planned; next permitted action: implement.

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
Planning commit: pending.

*— Claude · 2026-12-01 UTC · Model: Claude Opus 5.5*
