> **Feature plan:** [Step 1](./wait_page_design_step1_solution_assessment.md) · [Step 2](./wait_page_design_step2_feature_description.md) · [Step 3](./wait_page_design_step3_development_plan.md) · [Step 4](./wait_page_design_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/wait_page_design`; host ledger [wait_page_design.md](../effort_ledger/wait_page_design.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.85**

Approved planning history: Step 1 `752ae5379` (checklist `1b39b1a40`), Step 2 `53959b14d`, Step 3 `9d025a19a`. Branch `feat/wait-page-design` from `main` at `905350355`. Step 4 entry projection: **0.85**, Step 3 reaffirmed (2026-12-07, single exposed Claude rater).

# Step 4: Implementation Summary — Wait page design

Storage changes: none so far. No read-model table, column or index; task-queue tables unchanged.

## Stage 1 - Progress data and image spike

**Original estimate: 0.2**
**Retrospective: 0.2**

- Changes:
  - `src/ForumRewrite/Host/WaitProgress.php`: current step and count, elapsed time and time left for the running rebuild, from the task queue only. Texts: "Index posts: 12,400 of 30,000", "Started 4 minutes ago", "About 3 minutes left"; never seconds.
  - `SqliteTaskQueueStore::previousCompletedDuration(string $type, int $beforeId): ?int`, read-only.
  - `tests/WaitProgressTest.php`.
- Verification:
  - `./v3 test --smoke WaitProgressTest TaskQueueStoreTest`: 531 run, 531 passed.
  - Spike (code reading, confirmed by Stage 4's test): `/images/` goes through `Application::handle()`, which calls `ensureReadModel()` before the image route, so images answer 503 during a schema rebuild unless direct image serving already published a copy. Stage 4 copies the meme's image.
- Notes:
  - Deviation from Step 3: the plan named `previousCompletedPhaseTimes()`. Phase-time lines don't record phase order, so a per-phase estimate can't tell which phases remain; the estimate uses the previous rebuild's total (queued to done, restarts included) instead. Same "about", same hiding once overrun.
- Estimate details: original scope as Step 3; no revisions; uncertainty (the spike) resolved.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - Improved fallback page

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - `src/ForumRewrite/Host/WaitPageContent.php`: one place for each state's title, heading, message, progress block, Details and "While you wait" links; the saved page (Stage 3) uses it too.
  - `FrontController::renderWaitPage(WaitPageContent)`, `renderReadModelRecovery()` (progress from the task queue, only for updating), `renderBusyError()`. Updating now reads "Updating the site" / "The site got an update and is re-reading its history."; failed names the next automatic try. Busy keeps the profile's short words and no links.
  - Wait answers (503) carry `X-V3-Wait: 1` for the service worker (Stage 6); previews (200) don't. JSON busy answers unchanged.
  - The `/preview/site-update` preview shows sample progress (Index posts 12,400 of 30,000, about 3 minutes left).
  - `site.css`: a filling bar for a known count, the facts list and the links row.
  - `AppUpdate` hint and `LocalAppSmokeTest` updated to the new heading.
- Verification:
  - `./v3 test ReadModelBusyPageTest ReadModelRequestRebuildTest WaitProgressTest`: 17 passed (new: previews' words, progress and links per state; `X-V3-Wait` on the 503).
  - The four touched `LocalAppSmokeTest` front-controller tests: 4 passed.
  - `./v3 test --smoke ReadModelBusyPageTest`: 510 run, 510 passed.
- Notes: the failed page still shows no worker log lines (cycle 1 decision).
- Estimate details: original scope as Step 3; no revisions.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - Saved wait page in the site's layout

**Original estimate: 0.3**
**Retrospective: 0.35**

- Changes:
  - `templates/pages/wait.php`: the wait section with marked slots (heading, message, progress, details, links) and a format number.
  - `src/ForumRewrite/Host/SavedWaitPage.php`: `load()`, `usable()`, `save()`, `fill(html, WaitPageContent, head)`, `refresh()` (the isolated render worker, as `TourSnapshots` uses it) and `startRefresh()` (detached `./v3 wait-page refresh` for explicit paths; `FORUM_WAIT_PAGE_AUTO_REFRESH=0` turns it off, as the test runner does). Saved under `state/wait_page/<repo hash>/page.html`.
  - Render path: `Application` route `/internal/wait-page` (CLI only; 404 over the web), `StaticArtifactBuilder::renderWaitPage()`, `SharedRenderWorker::WAIT_PAGE`, `scripts/wait_page_render.php`.
  - `./v3 wait-page refresh|status` (`scripts/wait_page.php`, README entries).
  - Saved after each rebuild: the worker's post-rebuild hook in `scripts/task_queue.php`, and `AutomaticReadModelRebuild`'s new `afterSliceRebuild` when page-request slices finish it (from `FrontController` and `Application`). Errors never fail the rebuild.
  - `FrontController::renderWaitPage()` fills the saved page when usable, else the Stage 2 page.
  - `site.css`: one centred column for the saved page.
- Verification:
  - `./v3 test SavedWaitPageTest`: 3 passed. Covers: fill replaces every slot and adds the reload script; an older format or a page missing a slot is never used or saved; a refresh renders the real layout signed out (site header present); a locked read model then gets the filled page (503, header, reload script, no slot left); the render route is 404 over the web; a stale stylesheet address from an older saved page redirects to the current file (the "changed CSS" replay).
  - `./v3 wait-page status` and an unknown command: expected output and exit codes.
  - `./v3 test --smoke SavedWaitPageTest ReadModelBusyPageTest ReadModelRequestRebuildTest`: 522 run, 522 passed.
- Notes:
  - Members-only boards: the public render refuses private instances, so they keep the plain page. Recorded for the concept entry.
  - The saved page is about 98 KB, the same as an ordinary page in this layout.
- Estimate details: original scope as Step 3; no revisions. Retrospective higher: the render worker needed explicit paths for page-request rebuilds and a test-runner switch.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - Top Zen meme

**Original estimate: 0.15**
**Retrospective: 0.2**

- Changes:
  - `src/ForumRewrite/View/ZenStripModule.php`: the strip's loading (tags, flag, thumbnails, blurred stand-in, All link), moved out of `BoardPageController::zenStrip()`, which now delegates. The wait render takes the first meme only.
  - `templates/pages/wait.php`: the featured meme card (`partials/zen_meme_card.php`, no thumbnail row) between the progress and the links, inside markers.
  - `SavedWaitPage::refresh()` copies every image the meme block names (thumbnails, generated if missing, or the original) to `files/` beside the page, rewrites their addresses to `/wait-page/files/NAME`, and prunes copies the new page no longer uses. An image it can't copy keeps its address (the blurred stand-in shows).
  - `FrontController` serves `/wait-page/files/NAME` (content-addressed names only) before the read model, with the immutable asset headers; not on members-only boards.
  - `site.css`: spacing for the meme.
- Verification:
  - `./v3 test BoardListTest ZenStripTest GalleryPageTest`: 32 passed. New `testTheSavedWaitPageCarriesTheTopZenMemeWithItsImageCopied`: a real refresh on a zenmemes-profile repo with an image meme saves the card, links its thread, points `src`/`srcset` at the copies only, and keeps the copy; a path-like name is refused.
  - `./v3 test --smoke BoardListTest ZenStripTest GalleryPageTest SavedWaitPageTest`: 519 run, 519 passed.
- Notes:
  - Step 3's "saved meme file" became part of the saved page itself plus its image copies: one file to keep consistent instead of two.
  - A meme retracted during the update stays on the wait page until the rebuild ends (accepted in Step 3).
- Estimate details: original scope as Step 3; no revisions. Retrospective slightly higher: the image copies needed generation for missing thumbnails and pruning.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 5 - Read the saved copy

**Original estimate: 0.25**
**Retrospective: 0.25**

- Changes:
  - `src/ForumRewrite/Host/SavedCopy.php`: the choice is a cookie (`v3_saved_copy`, one hour, HttpOnly, SameSite=Lax, Secure over HTTPS) naming the latest rebuild task; honored only while that task is the latest rebuild and not completed (a failed one counts: the site is still down). Banner: "You’re reading a saved copy while the site updates. Posting and signing in wait until it’s done." with "Back to the live site".
  - `FrontController`: `POST /wait-page/saved-copy` sets the choice and returns to the page the reader was on (same site only); `POST /wait-page/live` clears it. A GET with an honored choice is answered from the static release despite other cookies, with the banner and `no-store`. A finished rebuild clears a leftover choice. Pages outside the release fall through to the wait page, which then links to the saved home page instead of offering again.
  - The wait page offers "Read the saved copy" (a form, so no JavaScript needed) while updating or failed, when a release exists and the board isn't members-only. Previews show the offer whenever a release exists.
  - `WaitPageContent::withSavedCopy('offer'|'reading'|null)`; `site.css` banner.
- Verification:
  - `./v3 test SavedCopyTest`: 4 passed. Covers: choose → 303 back to the referring page with the task's cookie; the saved home page with banner, `no-store`, alongside a session cookie; another task's choice gets the live page; after the rebuild completes the live page and the cookie is cleared; Back clears it; members-only never sets or honors it and its preview has no offer; offer/reading links; return path refuses other hosts and `/wait-page/`; previews offer only once a release exists.
  - `./v3 test --smoke SavedCopyTest SavedWaitPageTest ReadModelBusyPageTest`: 518 run, 518 passed; the two touched `LocalAppSmokeTest` wait tests pass.
- Notes: the saved copy is the signed-out release, so a signed-in reader sees signed-out pages; the banner says posting and signing in wait.
- Estimate details: original scope as Step 3; no revisions.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 6 - Installed app fallback

**Original estimate: 0.1**
**Retrospective: 0.1**

- Changes:
  - `public/service_worker.js`: a navigation answered with a marked wait page (503 with `X-V3-Wait: 1`) falls back like a network failure: the compose pages, offline health, the outbox or the offline reader, whichever this device keeps for the address; with none, the wait page itself. A page with a kept copy already showed the copy first (unchanged; a 503 is never kept). The offline fallback lookup moved into `offlineFallback(request)`, shared by both paths.
- Verification:
  - `./v3 test OfflineNavigationWorkerTest OwaInstantLaunchWorkerTest`: 33 passed. New `testAWaitAnswerFallsBackLikeOfflineAndOtherErrorsDoNot` (the existing node harness): a marked 503 on `/threads` gives the reader; on an address with no offline page, the wait page; an unmarked 503 stays as it is.
  - `./v3 test --smoke OfflineNavigationWorkerTest`: 530 run, 530 passed.
- Notes: Safari's installed-app behavior is pending (no iPhone here); recorded for the production check.
- Estimate details: original scope as Step 3; no revisions. A node harness existed, so no Playwright run was needed.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 7 - Acceptance replay, previews and docs

**Original estimate: 0.2**
**Retrospective: 0.3**

- Changes:
  - Previews: they use the saved page; with none yet (right after the deploy that brings this) they start one detached refresh, at most every ten minutes, and show the plain page until it lands. Deviation from Step 3 ("render live through the same template"): a live render would open the read model, which the previews promise never to do (`testFrontControllerPreviewsWaitPagesWithoutTouchingTheReadModel`).
  - Defect found by the replay and fixed at the root: during a rebuild the saved copy showed broken pictures, because `/images/` waited for the read model. On public boards `Application` now serves `/images/` before opening the read model (ImageController never reads it); members-only boards keep their gate. That made Stage 4's image copies redundant, so they were removed (`/wait-page/files/`, copy and prune code); the saved meme now uses its ordinary image addresses.
  - Failed page: "It will try again on its own in about 15 minutes" instead of an ISO timestamp in the sentence (the replay showed it wrapping badly on a phone).
  - Concepts: [busy page](../../concepts/busy_page.md) (saved wait page, progress, saved copy, installed app, previews), [zen strip](../../concepts/zen_strip.md), [static publication](../../concepts/static_publication.md). Source paths checked.
  - [Schema rebuild checklist](../schema_rebuild_checklist.md): cycle 3 items checked as locally proven; a separate unchecked production item.
- Verification:
  - Replay (local, `php -S` with a router that stands in for a hosting server, zenmemes profile, an image Zen meme approved, static release published): saved page via `./v3 wait-page refresh`; schema bumped; a signed-in request queued the rebuild and got the saved page (503, `X-V3-Wait: 1`, `Retry-After: 30`); progress lines added: "Index posts: 12,400 of 30,000", "Started 2 minutes ago", "About 4 minutes left"; the meme image answered 200 while pages answered 503. Playwright at iPhone SE (375 px): updating, failed, maintenance and busy pages and the no-JavaScript page show the real header in Gloss (the basic theme without JavaScript) with no horizontal scroll; the no-JavaScript page carries the 30 s meta refresh; "Read the saved copy" opened the saved board with its banner and picture; "Back to the live site" returned to the wait page; finishing the rebuild gave the live page (200) and cleared the leftover choice. With the worker heartbeat gone stale, page-request slices finished a rebuild on their own. Screenshots attached in the chat.
  - `./v3 test BoardListTest::testTheSavedWaitPageCarriesTheTopZenMemeAndItsImageLoadsWithoutTheReadModel`: passes; the image answers while the read model is locked.
  - `./v3 test --smoke SavedWaitPageTest SavedCopyTest WaitProgressTest ReadModelBusyPageTest ReadModelRequestRebuildTest OfflineNavigationWorkerTest`: 554 run, 554 passed.
  - `./v3 test BoardListTest ZenStripTest GalleryPageTest ImageServingTest TaskQueueStoreTest` plus the four `LocalAppSmokeTest` wait tests: 63 run, 63 passed.
  - Full suite: not run (Ilya runs it).
  - Final diff review: no leftover copy code, no duplicate header markup (the saved page uses `layout.php`; the plain page is the old fallback), unrelated files untouched.
- Notes:
  - Pending: the production check on zenmemes.com (previews on an iPhone SE in Safari and the installed app, then a real schema-bump deploy). Safari's installed-app fallback is only proven in the node harness.
  - Pending: the maintainer's fit judgment in the effort ledger.
  - Members-only boards keep the plain wait page and no saved copy.
- Estimate details: original scope as Step 3; scope grew by the image-route fix, which the replay required (new understanding, not new features). Retrospective 0.3.

## Cycle retrospective

**Retrospective cycle assessment: 0.9** (projected 0.85). Stage retrospectives: 0.2, 0.15, 0.35, 0.2, 0.25, 0.1, 0.3 (not additive). The extra came from the render worker's paths for page-request rebuilds and the image-route fix found in the replay. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
