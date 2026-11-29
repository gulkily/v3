# Notifications Turn on: permission answer that never arrives — one-shot

Cycle: `v3/push_permission_stall`; Mode: one-shot; Record/index: this file, [plans index](../README.md), [notifications checklist](../notifications_checklist.md); predecessor [push_turn_on_diagnostics](../push_turn_on_diagnostics/push_turn_on_diagnostics_one_shot.md)
Debug mode: enabled ([log](push_permission_stall_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/push_permission_stall`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/push_permission_stall.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.2**

Status: implemented on `fix/push-permission-stall`; PR open, not merged or deployed. Next action: the maintainer merges, deploys and taps Turn on in the home-screen app; On, or a report at `/tools/push-reports/`.

## Request and authorization

The maintainer, 2026-11-28 ET, in a Claude session: "whenever i try to turn on notifications on phone (after installed to home screen as a web app), it prompts for os approval, but then stays in waiting or off state, and pressing "turn on" again does not do anything". zenmemes.com serves the same `push_preferences.js` as `main` (checked by diff), so push_turn_on_diagnostics is deployed and no Details appeared.

Authorization: the bug report is read as a request to fix it, carried as a one-shot through an open PR (Claude's reading, stated in its first reply). Excludes: merge, deployment, phone checks, server changes, a Tools button for push reports.

Feedback item: none matched in `docs/feedback/items/` (searched "notification", "push", "Turn on").

## Diagnosis

Every Turn on step after the permission prompt has a time limit and shows Details when it fails (predecessor cycle). The permission request is the one step without a limit, and a "default" answer goes to Off with no note or Details. The report matches exactly those two paths:

- "stays in waiting": `Notification.requestPermission()` never settles after Allow; the row stays on Working…, and the toggle is disabled while working, so tapping again does nothing.
- "off, and Turn on does nothing": the request settles "default" (iPhone does not show the prompt again), so the row flashes Working… and goes back to Off with nothing to show.

Which of the two (or whether Allow reaches `Notification.permission` at all) can't be told from here; the change below fixes the first if the answer does land in `Notification.permission`, and turns every other case into Details and a report.

## Outcome and work type

Application change in `public/assets/push_preferences.js`, following [Error messages and diagnostics](../../../CONTRIBUTING.md#error-messages-and-diagnostics):

1. The permission step also reads `Notification.permission` while it waits (every 250 ms), so an answer that lands there ends the wait even if the request's promise never settles. Allow then continues to subscribe as usual.
2. The permission step gets a time limit (60 s: the person is deciding). Running out ends Off with "Didn't respond" and Details naming the step `permission`, reported like the other steps.
3. A "default" answer ends Off with "Try again" and Details (`Step: permission`, the answer), reported. "denied" still shows Blocked.
4. `requestPermission()` is still called inside the tap, before anything else (iPhone only asks from inside the tap).

## Approach and risks

- Risk: polling keeps running after the step ends. Cleared on every exit (answer, error, time limit).
- Risk: a person slower than 60 s is cut off. A later tap with permission already granted skips the prompt and subscribes, so nothing is lost.
- Risk: callback-style `requestPermission()` (old Safari) returns undefined. The step then relies on `Notification.permission`.
- Risk: the fix is wrong for the real phone. Then the next tap produces a report at `/tools/push-reports/` naming the step and the permission value, which is the evidence for the next cycle.

## Reuse decisions

- `within(step, work, ms)` in `push_preferences.js`: reused for the permission step; `fail()`, `note()`, `detailText()` reused unchanged.
- Test hook pattern `window.__forumPushStepMs`: extended with `window.__forumPushPermissionMs`.
- `tests/browser/push_preferences.mjs` stubs: extended with a permission request that never settles.

## Concepts touched

`docs/concepts/push_subscription.md`: Turn on failure report gains the permission step; updated in place if it lists the steps.

## Completion conditions

- Stubbed: a request that never settles while `Notification.permission` turns granted ends On; one that never settles and stays default ends Off, "Didn't respond", Details `Step: permission`, report posted; a "default" answer ends Off, "Try again", Details, report posted; existing cases still pass.
- Release: on the maintainer's iPhone home-screen app, Turn on ends On, or shows Details and a report lands at `/tools/push-reports/` (maintainer, after deploy).

## Verification and recovery plan

`node tests/browser/push_preferences.mjs` with local Chrome (`playwright-core` linked from outside the repository); `./v3 test --smoke PushApiTest`. The iPhone condition is replayed by stub only; the real phone stays unverified. Full suite not run (AGENTS.md). Recovery for a member: tap Turn on again; if notifications were allowed, it subscribes without a prompt.

Starting revision `50b882137` on `main`; branch `fix/push-permission-stall`.
Planning commit: `578d4d298` (confirmed with Git before any implementation edit).

## Execution history

- 2026-11-28: plan written.
- 2026-11-28: implemented. `push_preferences.js`: `askPermission()` calls `requestPermission()` synchronously in the tap, then waits inside `within('permission', …, PERMISSION_MS)` for whichever comes first: the promise, or `Notification.permission` leaving "default" (polled every 250 ms, cleared on every exit). `turnOn()` sends a "default" answer to `fail()` as `NotAllowed: Answer: default` with the waited time. Test hook `window.__forumPushPermissionMs`. `push_preferences.mjs`: stub request that never settles, with or without the answer landing; three new cases. Concept entry updated.
- 2026-11-28: notifications checklist doesn't list the predecessor cycle either, so it was left unchanged; the plans index links both.

## Outcome

Delivered as planned. Not verified: the real iPhone. If Allow never reaches `Notification.permission` there, the tap now ends in Details and a report instead of Working… forever, and that report is the evidence for the next fix.

## Verification

- `node tests/browser/push_preferences.mjs` (local Chrome, `playwright-core` linked from outside the repository): ok, including the three new cases (never settles but answer lands → On; never settles, no answer → Off, "Didn’t respond", `Step: permission`, toggle enabled again, report posted; "default" → Off, "Try again", `NotAllowed: Answer: default`, report posted). The same test run against the old script fails on the first new case (stays Working…), which is the reported stall.
- `./v3 test --smoke PushApiTest`: 506 run, 506 passed. The full suite was not run (AGENTS.md).
- iPhone home-screen app: pending, maintainer after deploy.

## Final review

Diff limited to `push_preferences.js`, its browser test, the concept entry and this cycle's records; reuses `within()`/`fail()` with no new UI or copy. `git diff --check` clean.

## Study history

- 2026-11-28 intake **0.2**, single Claude rater; prior exposure: read the predecessor record and `push_preferences.js` while diagnosing, before intake. Baseline `50b882137`, scope v1. Execution entry: reaffirmed 0.2.
- 2026-11-28 closeout: delivered scope v1 as planned, phone acceptance pending; retrospective **0.2**.

*— Claude · 2026-11-28 UTC*
