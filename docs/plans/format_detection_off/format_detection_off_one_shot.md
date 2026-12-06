Cycle: `v3/format_detection_off`; Mode: one-shot; Record/index: [plans index](../README.md).
Debug mode: enabled (project marker `.railspike_debug_on`); log [format_detection_off_debug_log.md](format_detection_off_debug_log.md).

Effort study: `railspike-effort` / `v3/format_detection_off`; host ledger [format_detection_off.md](../effort_ledger/format_detection_off.md). Standing P2 enrollment.

**Cycle estimate: 0.05**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: random numeric strings on the site get tagged as phone numbers (iOS Safari data detectors) when they aren't phone numbers. Asked for "the page wide one for all the types as a PR": turn off automatic detection page-wide for telephone, date, address and email.

Authorization: the maintainer in chat, 2026-12-06: "Can you please do the page wide one for all the types as a PR?" Bounded to adding the meta tag to every page head the server renders. Not merging or deploying. No feedback item matched.

Outcome and work type: application change. Every server-rendered page carries `<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">`, so Safari (and other browsers that honor it) stop turning digit strings, dates, addresses and emails into links on their own.

Approach and risks:
- One meta tag beside the existing viewport tag in each head the server emits.
- Effect: real phone numbers in posts are no longer tappable unless written as `tel:` links. Links the site already writes (`mailto:`, `tel:`, normal anchors) are unaffected. Accepted by the request.
- Risk: low. Markup only; no schema, flag, route or dependency change.

Reuse decisions: `templates/layout.php` (every regular page), `templates/standalone_layout.php`, `templates/tour/page.php`, and the three built-in error/wait pages in `FrontController` (configuration error, unexpected error, shared wait page). Static files under `public/assets/` (`tour.html`, `1111.html`) are left alone: generated snapshot or one-off page.

Completion conditions: page HTML contains the tag; tests assert it on a normal page and on the unexpected-error page.

Concepts touched: none.

Verification and recovery plan: assertions in `ApplicationVersionTest` and `LocalAppSmokeTest::testFrontControllerSanitizesUnexpectedApplicationFailure`; smoke set; `TourSnapshotsTest`. Recovery: revert the commit.

Starting revisions and branch: `fix/format_detection_off` from `origin/main` `ae3fc9b`.

Planning commit: none separate; plan and change land in one completion commit (follows recent one-shot practice in this repo).

Study history:
- 2026-12-06 UTC, intake and execution entry: **0.05**, after grepping the page heads (not pristine). Claude, single exposed rater. Scope v1. Reference R1.
- 2026-12-06 UTC, closeout: retrospective **0.05**. Delivered as planned. Maintainer judgment pending; measured time unknown.

Dated execution history:
- 2026-12-06: tag added to the three templates and three `FrontController` pages; two test assertions added.

Outcome: delivered.

Verification:
- `./v3 test --smoke ApplicationVersionTest LocalAppSmokeTest::testFrontControllerSanitizesUnexpectedApplicationFailure`: 508 run, 508 passed.
- `./v3 test TourSnapshotsTest`: 11 run, 11 passed.
- The full suite was not run. Not checked: Safari on an iPhone after deploy.

Final review: diff touches three templates, `FrontController.php`, two tests, this record, its debug log, the ledger entry and the plans index. Deploy now is enough.

Commit/merge/publication status: completion commit on `fix/format_detection_off`; not merged.

Attribution: Claude (Opus 5.5), 2026-12-06 UTC.
