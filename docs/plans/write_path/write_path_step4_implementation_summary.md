> **Feature plan:** [Step 1](./write_path_step1_solution_assessment.md) · [Step 2](./write_path_step2_feature_description.md) · [Step 3](./write_path_step3_development_plan.md) · [Step 4](./write_path_step4_implementation_summary.md)

# Step 4: Implementation Summary — Write path (accept now, index later)

- Debug mode: enabled — [debug log](./write_path_debug_log.md)
- Effort study: `railspike-effort` / `v3/write_path`; [host ledger](../effort_ledger/write_path.md). Extended estimates: enabled.
- Epic record: [Write path checklist](../write_path_checklist.md) ("Resume here").
- PR 1: #800. PR 2: branch `feat/write-path-2-no-rebuild`.
- Planning commits on `main`: Step 1 `e5591fa`, Step 2 `5b24dee`, Step 3 `c56330a`.
- Storage changes: none in the read model. PR 2 adds fields to the existing private stale marker (`read_model_stale.json`) and two entry kinds to `read_model_rebuilds.txt`. PR 1 adds private files `state/private/host_check.txt`, `host_check_run.txt` and two marker files; it adds an entry kind to the existing `read_model_rebuilds.txt`.
- Feedback: PF-20261111-B07, PF-20261021-B04, PF-20261226-B01, PF-20261229-B05. PR 1 fixes none of them. PR 2 adds a dated note to PF-20261111-B07; the others are unchanged.

**Cycle estimate: 3.00**

## Step 4 entry

2026-12-30 UTC · rater: Claude (single, exposed) · **3.00** reaffirmed from Step 3, scope v2. Stage work, copied from Step 3 (not new ratings): S1 0.25, S2 0.15, S3 0.60, S4 0.70, S5 0.50, S6 0.30, S7 0.80, S8 0.50. Reference R1, hashes not re-verified. Measured time unknown.

Baseline: smoke set on `main` at `c56330a`: 534 run, 534 passed.

## PR 1 — Stages 1 and 2

Branch `feat/write-path-1-host-check`. Stop rule limit for this PR: 0.80 (twice 0.40).

## Stage 1 - Host check
**Original estimate: 0.25**
- Changes:
  - New `Host/HostCheck`: one check is three requests to `/api/host_check` (start, report, saved result). The start request answers, then waits 2 seconds and writes a marker; it also starts one detached command that writes a second marker. The report compares the markers with the caller's own timing and saves `state/private/host_check.txt`.
  - New `Host/HostCheckClient` and `./v3 host check --url=<site>` / `./v3 host status` (`scripts/host_check.php`). The client reads over a plain socket and stops at Content-Length, so it measures when the answer was complete.
  - New `Host/AfterResponse`: `finish()` (fastcgi_finish_request) and `flush()`. `Push/PushAfterResponse` now uses `finish()`; its behaviour is the same.
  - `Host/FrontController` serves `/api/host_check` before the read model, like the instance probe, and runs the after-response work.
  - System status: a Host card with the four results, Details, and a Check button that sends the same three requests from the browser.
  - `ApiRouteCatalog`, `docs/reference/host_check.md`, `docs/reference/v3_cli.md`, `scripts/README.md`.
- Verification:
  - `tests/HostCheckTest.php`, 11 tests: fastcgi, flush, an answer that waited, a stopped request, no detached worker, no cron, saving, the 30-second limit before and after a report, token rules, the address through `FrontController` with no repository, and the client's three requests and failure text.
  - Local server (`./v3 start`, PHP 8.3 cli-server): `./v3 host check --url=http://127.0.0.1:8123` gave `After-Response: yes`, `Method: flush`, `Detached-Worker: yes`, `Cron: not_observed`. A closed port gave the step, address and error.
  - Chrome through Playwright on the local System status page: Check showed "Checking…", the page reloaded with a new time, and a second click showed "Try again in 26 seconds." No page errors. Looked at the card at 390 px wide.
  - `./v3 test --smoke` plus the changed tests: 582 run, 582 passed. Full suite not run.
- Acceptance on zenmemes.com (DreamHost), run by the maintainer from System status, 2026-12-31T00:04:41Z: `After-Response: no` (`the response waited for the work (2104 ms)`), `Detached-Worker: yes`, `Cron: fresh` (last run 00:04:02), `Php: 8.4.29 cgi-fcgi`. The check works on production and gave a different answer from the local server, as expected. Stage 1 accepted.
- Notes:
  - **Plan deviation:** the plan had `HostCheck::run(string $url)` do the HTTP requests. The requests moved to `HostCheckClient`, so the site-side class has no network code and the button can do the same steps from the browser.
  - **Plan deviation:** no loopback request from the button. The browser sends the three requests, which is the mitigation Step 3 named for a host that blocks loopback. The button needs JavaScript; without it, use the command.
  - The first client used PHP's HTTP wrapper, which waited for the connection to close and reported 2006 ms on a host that had answered in 10 ms. The socket client fixed it. This is why the caller's timing has to stop at Content-Length.
  - Limit: the address is public and the timing comes from the caller, so a false time saves a false result. Nothing uses the result for correctness. Recorded in the reference page.
  - The run limit first ended when a run was reported; a caller could loop start and report. The start time is now kept after the report.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Stage 2 - Rebuild reasons and counts
**Original estimate: 0.15**
- Changes:
  - `RebuildLog::fallback(update, cause, reason)`: a new `fallback` entry in the existing `read_model_rebuilds.txt`. `LocalWriteService::logRebuildFallback()` writes it (and still writes the error log). Cause is `not_current`, `update_failed` or `no_targeted_path`; all 17 call sites pass the right one.
  - `RebuildLog::countsByReason(since)`: full builds by the builder's reason, and write fallbacks by update and cause.
  - `RebuildLog::unplanned()` counts a `fallback` entry, so the cockpit's rebuild check names the write.
  - System status: a "Full rebuilds, 7 days" card; Recent rebuilds shows the update and cause of a fallback.
  - `docs/concepts/read_model_rebuild.md`.
- Verification:
  - `PageTimingTest::testAWriteFallbackIsLoggedAndCountedByReason` (new) and the forced-failure test in `WriteApiSmokeTest`, which now checks the log entry (`post update`, `update_failed`, the message).
  - The card was read in Chrome on the local server (it showed `missing_database 1`). No PHP test renders the two new cards.
  - `./v3 test --smoke` plus the changed tests: 582 run, 582 passed. Full suite not run.
- Notes:
  - Step 1 said a new rebuild log was needed. The log existed; this stage only adds the write's side to it. Recorded as a correction in Step 3.
  - The count reads up to 5,000 newest entries. The log is capped at 1 MB by `BlockLog`, so a week on a busy site may be cut short; the card then undercounts. Not handled.

## PR 1 — retrospective

Stage work, judged after the fact (not measured time): S1 **0.30** (the socket client and the run-limit fix were not planned), S2 **0.10**. PR 1 together about 0.40 against 0.40 planned; the stop rule did not fire. Stage 1 accepted on zenmemes.com 2026-12-31 UTC; Stage 2's counts need a day of use to read.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## PR 2 — Stage 3

Branch `feat/write-path-2-no-rebuild` from `main` at `0007fdd`. Stop rule limit for this PR: 1.20 (twice 0.60).

Baseline: smoke set on `main` at `0007fdd`: 534 run, 534 passed.

Counts from zenmemes.com: not read. PR 1 was accepted less than an hour before this session and System status needs the operator's key.

## Stage 3 - A write never runs a full rebuild
**Original estimate: 0.60**
- Changes:
  - New `ReadModel/PendingWriteUpdate`. `mark()` writes the existing stale marker with reason `write_update_pending`: the first update and cause, the newest commit, a count of writes, up to 50 thread IDs, the page folders, and `catch_up: yes|no`. A marker of another kind is left alone. `catchUp()` (caller holds the write lock) runs `ReadModelCatchUp` on the live file, clears the marker, clears saved pages and refreshes the threads' high-traffic pages. A failed catch-up sets `catch_up: no`, so it is tried once.
  - `LocalWriteService::handOffReadModelUpdate()` replaces the in-write rebuild in `synchronizePostDerivedState`, `…ThreadLabel…`, `…ThreadSubject…`, `…PostReaction…`, `…Identity…`, `…ProfileName…`, `…PostAuthor…`, the post format and public key writes, the settings writes (tagsets, feature flags, attribution cutoff), a replayed signed post, a replayed compose attempt, expansion recovery and signed reaction recovery. It logs the `fallback` entry (now with `Then: handed_off`), marks, asks for a worker and returns `read_model_handoff` in the timings.
  - The answer says `read_model_update: pending` (JSON) or `read_model_update=pending` (plain text: create thread, create reply, the three tag answers). `derived_path` and `identity_update_metrics.path` say `pending`.
  - `RouteServices::writer()` passes the worker request: `AutomaticReadModelRebuild::request(STALE_REASON)`.
  - `ReadModelRebuildTaskHandler` calls `PendingWriteUpdate::catchUp()` first and builds only when it returns false. After a build that ends a pending state it clears saved pages too.
  - `RebuildLog`: `fallback` gains `Then`; new `caught_up` and `catch_up_failed` entries. System status shows `Then` in Recent rebuilds.
  - `StaticArtifactInvalidator::invalidateSavedPages()`: every saved page except documentation, without turning high-traffic mode off.
  - `docs/concepts/read_model_rebuild.md`, `docs/reference/agent_api.md` (`read_model_update: pending`).
- Reuse: `ReadModelCatchUp`, `ReadModelStaleMarker`, `AutomaticReadModelRebuild`, `RebuildLog`, `StaticArtifactInvalidator`, `HighTrafficSafety::afterPost` are used as they are or extended. `PendingWriteUpdate` is new because the marker's write side and the catch-up's three callers needed one place; no existing class owned both.
- Verification:
  - New `tests/WriteNeverRebuildsTest.php`, 7 tests, added to the smoke set: five kinds of write return pending with no `read_model_rebuild*` timing and no `started` entry, then the worker catches up with no build and the read model equals a fresh build; the next write catches up first and updates in place; a change with no catch-up is tried once, then built once by the worker; the marker keeps the first cause; another kind of marker is left for a build; with no read model the write still builds; an API write on a stale read model answers `read_model_update=pending`, rebuilds nothing and leaves one queued rebuild.
  - 14 existing tests expected the in-write rebuild and now assert the hand-off (in `WriteApiSmokeTest`, `SingleRequestPostingTest`, `ProfileNameInPlaceTest`, `ComposeAttemptReplayTest`, `LikeStateLifecycleTest`, `PostAuthorDirectiveTest`). Where a test read the read model right after such a write, it now runs the worker's handler first.
  - `./v3 test --smoke` plus the 52 test classes that name the changed classes: 1124 run, 1123 passed. Full suite not run.
  - The one failure, `WriteApiSmokeTest::testOperatorRetractsGuestPostAndOthersCannot`, also fails on `main` at `0007fdd` (checked with the changes stashed). It is not caused by this stage; see Notes.
  - Local server (`./v3 start`, PHP 8.3 cli-server, worker on), over HTTP with curl: with a marker that needs a build, `POST /api/create_reply` answered in 185 ms with `read_model_update=pending`; the thread page kept serving without the reply; `/api/read_model_status` showed `stale_reason=write_update_pending` and one queued rebuild; the worker rebuilt and the reply was on the page within 5 seconds.
  - Not done: the browser smoke (reply from the compose form while the read model is behind) and any check on zenmemes.com. Acceptance is the maintainer's check after deploy.
- Notes:
  - **Plan deviation, needs the maintainer's eye:** the plan named one exception, a retraction. Four more paths still build inside the write: an approval (`synchronizeApprovalDerivedState`), an accepted-approval recovery, an invitation recovery and a key retirement. Reason: the recorded decision "Approvals, key retirement and invitations stay synchronous", and an invitation reads the new member's access from the read model in the same request, so a pending approval would refuse a good invitation. Each is logged as `fallback` with `Then: rebuilt_in_write`, so the counts show how often it happens. Stage 4 can give them targeted paths.
  - **Plan deviation:** with no usable read model at all (no file, another schema or repository) the write still builds, as before. There is nothing to serve or catch up. A web request does not reach this: `Application` makes the read model usable first. The command line and a new site's first write do.
  - A write that catches up clears the saved pages after it has released the write lock, so other writers are not held up by it.
  - **Addition:** not only the worker catches up. The next write does it first (it holds the lock, and its own checks then read a current read model), and so does a page request on a host with no worker. Without this, a member who registered while the read model was behind could have their next post refused for up to a minute.
  - **Addition:** after an update that threw, the read model's head may already be at the new commit with only part of it saved (post saved, label step failed). The head goes back one commit so the catch-up replays the whole commit. If the head cannot be moved, the marker says `catch_up: no`.
  - Changes with no targeted update (a moved cutoff, a replayed post, a recovered reaction) are marked `catch_up: no`: a catch-up from the head would find nothing to do and clear the marker while the row is still missing.
  - Limit: while the marker exists, `/api/get_like_state` answers 503 (it requires a current read model), and counts in a tag answer may not include the new like.
  - Limit: cron runs one task a minute, so the rebuild can wait behind another task (known from Step 3).
  - Limit: the marker keeps the first error message; it is a private file beside the read model, as the error log is.
  - Limit: the "Full rebuilds, 7 days" card still lists these under write fallbacks. After this stage most of them end in a catch-up, not a build; `caught_up` entries are in Recent rebuilds only.
  - The test that fails on `main`: post controls moved into every viewer's HTML (shared_post_controls), and `retract_post_control.php` leaves Retract out for a post with no author, so an operator has no button to retract a guest post. The fix (Retract in the HTML of a guest post, shown to a remembered operator; no Format) changes guest post cards for every viewer, and `LocalAppSmokeTest::testThreadMergesSameAuthorQuickRepliesIntoContinuations` needs a narrower assertion with it. It is written and tested locally but not committed: it is not this stage's scope and needs the maintainer's yes, asked in the session and in PR #801.

## PR 2 — retrospective

Stage work, judged after the fact (not measured time): S3 **0.85** against 0.60 planned. Drivers not planned: the catch-up by the next write, the head rewind, clearing saved pages, and 14 tests that read the read model right after a write. Below the 1.20 limit; the stop rule did not fire. Acceptance on zenmemes.com pending.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## PR 2 — after merge

2026-12-31: merged as #801 (01:59Z) and accepted by the maintainer on zenmemes.com. Live version `82ec3d6`; System status, Recent rebuilds at 09:06Z showed no build and no write fallback since the deploy. The hand-off itself has not run on the live host yet: no write needed it.

Maintainer's decision on the PR 2 deviation: "it seems feasible to fix all these, so let's do it". Approvals, invitation and approval recovery, and key retirement go first in PR 3.

The test that failed on `main` is fixed there by `c33793c` (in #802): the operator's Retract is back on guest posts. Nothing from this cycle was needed.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

## PR 3 — Stage 4, first part

Branch `feat/write-path-3-targeted` from `main` at `7ad006c`. Stop rule limit for this PR: 1.40 (twice 0.70).

Baseline: smoke set on `main` passes. `DocsPublicationFlowTest` has three tests that fail on `main` (see Notes).

Order: the Stage 2 counts give none (no write fallback on zenmemes.com since PR 1). The maintainer's decision of 2026-12-31 does: the writes that still built inside the request come first.

## Stage 4 - The paths that always rebuild update only what they changed
**Original estimate: 0.70**
- Changes in this PR (every write that still built inside the request):
  - **Approvals.** An approval whose update throws is marked like any other write, then caught up at once inside the same write (`catchUpNow()`), so the answer and an invitation's access check see it. The approval check itself (`approvalContext()`) first brings the read model to HEAD by catch-up; a read model that needs a build still refuses the approval, as before.
  - **Approval recovery and invitation recovery** (`repairApprovalInReadModel()`): the committed approval is put into the read model by its targeted update, or, on a read model that waits for a build, applied in place with the head put back. No build. If access is still not there the answer is "Member access is being updated. Try again in a minute."
  - **Key retirement.** New `IncrementalReadModelUpdater::applyKeyRetirementWrite()`: the retirement alone. The two builds before the authority check are replaced by `requireCurrentReadModel()`: catch up to HEAD, never build; a read model that needs a build refuses with "The site is updating its pages. Try again in a minute." The retired key is refused at once in any case (`KeyRetirement::assertActive()` reads the record on disk).
  - **Retraction** (ends the Stage 3 exception). Before its commit the write brings the read model to HEAD, so the targeted removal can run after writes that waited. Where the removal has no targeted path (a hidden post, an identity record, a post in an author change) the worker builds, and what must not wait is applied to the read model as it is, with its head put back: a key bootstrap record's grant is withdrawn (`applyApprovalSeedWrite()`), and on a read model that waits for a build the post is hidden.
  - `ReadModelCatchUp` maps key retirement records (nothing to plan: every catch-up ends in `writeMetadata()`, which applies retirements).
  - New helpers in `LocalWriteService`: `bringReadModelToHead()`, `catchUpNow()`, `applyKeepingHead()`, `applyWhileWaiting()`. `handOffReadModelUpdate()` takes `catchUp: false` for an update a catch-up would only repeat. The answer says `read_model_update: pending` only while the marker is still there.
  - After this PR `LocalWriteService` builds in one place only: no usable read model at all.
- Not in this PR (still on the Stage 3 hand-off, so no build in the write, but the worker builds): a replayed signed post and a replayed compose attempt; reaction recovery and expansion recovery; a removed like or label in catch-up; a private access confirmation (PF-20261226-B01); a public key update. None has occurred on zenmemes.com since counting began.
- Reuse: `PendingWriteUpdate`, `ReadModelCatchUp`, `IncrementalReadModelUpdater`'s existing updates, `RemovalUpdateContext` (one new flag). No second copy of a rule: the retirement update is `writeMetadata()`, the grant withdrawal is `applyApprovalSeedWrite()`.
- Verification:
  - Compared with a fresh build through `ReadModelSnapshot`: a key retirement applied alone (also through the catch-up), and a retraction after a catch-up. `KeyBootstrapTest` checks that retracting a key bootstrap record withdraws the grant at once and that a later build agrees.
  - Tests rewritten for the new behaviour (8 in `WriteApiSmokeTest`): retirement, three retraction cases, invitation recovery, the account key flow, two approval cases. New: `testRetractionCatchesUpWaitingWritesFirstAndStaysTargeted`, `testApprovalCatchesUpWaitingWritesFirstAndNeverBuilds`. Each uses a writer whose `rebuildReadModel()` throws, so a build inside the write fails the test.
  - `./v3 test --smoke` plus the 191 test classes that touch approvals, invitations, retirement, retraction or the write service: 1981 run, 1981 passed. Full suite not run.
  - Not done: a browser check, and anything on zenmemes.com.
- Notes:
  - **For the maintainer:** a retirement review on a read model that needs a build is now refused for about a minute, where it used to hold the write lock for a whole build (51 s on zenmemes.com on 2026-12-30).
  - **For the maintainer:** a retraction with no targeted path answers `complete` with `read_model_update: pending`. The record is gone from the repository; the read model follows with the worker's build. The cases: a hidden post (not shown anyway), an identity record (its grant is withdrawn at once), a post in an author change (already blanked before the refusal).
  - New refusal texts: "The site is updating its pages. Try again in a minute." and "Member access is being updated. Try again in a minute."
  - `DocsPublicationFlowTest` failed on `main` (three tests): its helper patched `PlatformDocsCatalog::inventory()` by an old signature. Fixed here (one line in the test). PF-20261104-O08.
  - `LocalDevelopmentImportTest::testBrowserImportFailureRetryRepeatAndPublicationResume` and `OperatorCockpitTest::testStatusTextRouteFollowsTheFlag` each failed once in a first wide run and passed alone and in the second wide run. Not investigated further.

## PR 3 — retrospective

Stage work, judged after the fact: this part of S4 **0.55**. Stage 4 is not complete: the list under "Not in this PR" remains, estimated at 0.30. Together 0.85 against 0.70; below the 1.40 limit.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
