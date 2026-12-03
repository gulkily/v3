> **Feature plan:** [Step 1](./jetlag_board_trim_step1_solution_assessment.md) · [Step 2](./jetlag_board_trim_step2_feature_description.md) · [Step 3](./jetlag_board_trim_step3_development_plan.md) · [Step 4](./jetlag_board_trim_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./jetlag_board_trim_debug_log.md)

Effort study: `railspike-effort` / `v3/jetlag_board_trim`; [host ledger](../effort_ledger/jetlag_board_trim.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.35** (Step 4 entry, Step 3 projection reaffirmed)

Planning commits verified on `feat/jetlag-board-trim` (from `origin/main` `c36ca3690`): Step 1 `c3166e161`, Step 2 `6eb84e435`, Step 3 `67831a599`.

Baseline before changes: `./v3 test --smoke BoardListTest SiteProfileRegistryTest` 513 run, 513 passed.

## Stage 1 - Profile settings and the online board

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `SiteProfileRegistry`: optional `boardDefaultView`, `boardControls`, `listingQuery`, `composerPosition`, with accessors and validation beside `gettingStarted`; all four set on `jetlag`.
  - `BoardPageController`: a URL without a view uses the site's default (the Liked → All fallback only applies when the default is Liked); `listWithLocation` and `listState` follow the same default; `listingQuery` is null and `boardControls` false when the profile says so.
  - `board.php` skips the controls card; `board_list.php` skips the toolbar.
- Verification:
  - New `BoardListTest::testSmallSiteBoardShowsEveryThreadWithoutControlsOrQueryFooter` (jetlag `/` and `/threads/`: unliked thread shown, newest first, no controls, Tags link, query footer or dialog button; `?view=liked` still works; chouse and zenmemes unchanged). Fails on the base code, passes now.
  - New `SiteProfileRegistryTest::testBoardSettingsDefaultToTheFullBoardAndAreValidated`.
  - `PresentationProfileMatrixTest::testListingQueryRoutesAndCodebaseCoverage` expected the footer on every forum profile; updated to expect none where `listingQuery` is off (intended change).
  - `./v3 test --smoke BoardListTest SiteProfileRegistryTest PresentationProfileMatrixTest`: 524 run, 524 passed after the matrix update. Full suite not run.
- Notes: the Getting started link lived in the controls card; jetlag has `gettingStarted` off already, so nothing is lost there.
- Estimate details: original scope unchanged; no revision.

*— Claude Opus 5.5 · 2026-12-03 UTC*

## Stage 2 - Composer after the list

**Original estimate: 0.08**
**Retrospective: 0.10** (pinned threads needed handling, found in the browser check)

- Changes:
  - New `partials/board_thread_composer.php`: the Start a thread card that `board.php` and `board_list.php` each carried verbatim; one copy now, placed above or after the list (after pagination) by `composerPosition`.
  - `BoardPageController` passes `composerPosition`.
  - `browser_signing.js`: `data-pending-thread-position="top"` puts the pending thread above the first unpinned thread (card board: `.thread-card` without `.pinned-thread-marker`; list board: first row outside `.pinned-list`); an empty board falls back to just above the composer.
- Verification:
  - `BoardListTest::testSmallSiteBoardShowsEveryThreadWithoutControlsOrQueryFooter` now also checks the composer comes after the threads on jetlag (with `top`) and before them on chouse (with `after`).
  - `BrowserSigningNormalizationTest`: new `top` case with a pinned card, a first and a second thread; the shell lands after the pinned card, before the first thread.
  - Browser (Chrome via playwright-core, 390 px, local `php -S` with `FORUM_SITE_ID=jetlag` and chouse on a fixture copy): JetLAG, JetLAG Night and Word 97 show pinned, threads newest first, composer last, no controls or footer, no page errors; chouse unchanged (controls, composer, threads, footer). Inserting a pending shell with the page's own helper put it right below the pinned card.
  - `./v3 test --smoke BoardListTest SiteProfileRegistryTest PresentationProfileMatrixTest BrowserSigningNormalizationTest`: 619 run, 619 passed. Full suite not run.
- Notes: after posting, the page navigates to the new thread, so the shell is only seen briefly; no swap logic changed. Not checked: a real signed post end to end (needs a member key on the local instance).
- Estimate details: original scope unchanged; retrospective a little higher for the pinned-card case.

*— Claude Opus 5.5 · 2026-12-03 UTC*

## Stage 3 - Offline board matches

**Original estimate: 0.10**
**Retrospective: 0.08** (the offline board already defaults to All / Newest)

- Changes:
  - `OfflineReaderController` passes `boardControls` and `composerPosition`; `offline_reader.php` carries them as `data-board-controls` and `data-composer-position` (defaults keep a bare include unchanged).
  - `offline_reader.js`: `renderThreadList` skips `appendBoardControls` when `boardControls` is false; `mountComposer("thread")` appends the composer after the list with `data-pending-thread-position="top"` when the position is `bottom`.
- Verification:
  - `tests/browser/offline_board_toolbar.cjs` (Chrome): existing toolbar checks still pass in four themes at two widths; new small-site block checks no toolbar, composer last, `top` pending position, no page errors.
  - `BoardListTest`: `/offline/reader/` carries `data-board-controls="0" data-composer-position="bottom"` on jetlag and `"1"`/`top` on chouse.
  - `./v3 test --smoke BoardListTest OfflineSnapshotPresentationTest OfflineNavigationWorkerTest`: 530 run, 530 passed. Full suite not run.
- Notes: checked on a public fixture snapshot. On jetlaghq.com itself (members-only) offline reading still depends on the separate `private_site_offline` cycle.
- Estimate details: original scope unchanged.

*— Claude Opus 5.5 · 2026-12-03 UTC*

## Stage 4 - Docs and final review

**Original estimate: 0.05**
**Retrospective: 0.05**

- Changes: `docs/concepts/site_profile.md` names the four board settings and links the test; ledger closeout.
- Verification:
  - Cross-theme screenshots (Stage 2): JetLAG, JetLAG Night, Word 97 at 390 px; offline small-site view (Stage 3).
  - `git diff --check`: clean. Final diff review against `c36ca3690`: only the planned files; the duplicated composer card was merged into one partial rather than copied a third time; no new dependencies (`npm install` restored the already-declared `playwright-core` for the browser checks, nothing committed).
- Notes: none.

## Closeout

- Contract: JetLAG opens on All / Newest; no control row, Tags link or View query footer is sent; composer last; a pending thread shows above the first unpinned thread; offline matches; other profiles unchanged (tests on chouse and zenmemes). Removing a setting restores that part.
- Not verified: a real signed post end to end on the local instance; offline reading on jetlaghq.com itself (members-only, waits on `private_site_offline`); deployment.
- Checks: smoke set plus `BoardListTest`, `SiteProfileRegistryTest`, `PresentationProfileMatrixTest`, `BrowserSigningNormalizationTest`, `OfflineSnapshotPresentationTest`, `OfflineNavigationWorkerTest` passed; `tests/browser/offline_board_toolbar.cjs` passed. Full suite not run.
- Commits: planning `c3166e161`, `6eb84e435`, `67831a599`; stages `577e1493f`, `a7560c585`, `df65dc31d`, and this stage.

**Cycle retrospective: 0.35** (scope as planned; pinned-thread handling was the only surprise). Maintainer comfortable-fit judgment: pending.

*— Claude Opus 5.5 · 2026-12-03 UTC*
