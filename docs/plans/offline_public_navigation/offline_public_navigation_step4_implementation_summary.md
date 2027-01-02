> **Feature plan:** [Step 1](./offline_public_navigation_step1_solution_assessment.md) · [Step 2](./offline_public_navigation_step2_feature_description.md) · [Step 3](./offline_public_navigation_step3_development_plan.md) · [Step 4](./offline_public_navigation_step4_implementation_summary.md)

Status: Step 4 built 2027-01-02 on branch `feat/offline-recent`; PR #817 open. Pending: the archive size on zenmemes.com (Stage 3) and the iPhone replay (Stage 7). Steps 1–3 approved (2026-11-29, 2027-01-01, 2027-01-01).

Debug mode: enabled\
Effort study: railspike-effort / v3/offline_public_navigation · [ledger](../effort_ledger/offline_public_navigation.md)\
Extended estimates: enabled\
Feedback: [PF-20261111-F13](../../feedback/items/PF-20261111-F13.txt)\
**Cycle estimate: 1.05** (Step 4 entry: Step 3 projection reaffirmed, 2027-01-02 UTC, same exposed rater)\
**Retrospective cycle scope: 0.95** (maintainer comfortable-fit judgment pending)

Storage changes: none in the read model. ⚠ The saved archive gains a `recent_rows` table, goes to version 6 and holds every public thread (see Stages 2 and 3).

Feature flag: `FORUM_OFFLINE_RECENT_ENABLED`.

# Step 4: Implementation Summary — Recent opens offline from the saved archive

Planning history: Step 1 approved 2026-11-29 (on main since the 2026-12-14 triage; no separate approval commit exists from that date). Step 2 approved, commit `3b40400`. Step 3 approved, commit `a5e2f4a`. In this project step drafts go to main as awaiting approval, on the maintainer's instruction.

## Stage 1 - The Recent row is a render definition

**Original estimate: 0.25**

**Retrospective stage work: 0.15**

- Changes:
  - `templates/definitions/recent_entry.html` (new). `templates/partials/recent_entry.php` is now generated; `public/assets/render/definitions.js` gains `recent_entry`.
  - New twinned helper `authorPlain` (`HelperRegistry`, `public/assets/render/helpers.js`). It reuses the `author()` twin that `rowMeta` already had.
  - `tests/Support/RenderDefinitionFixtures.php`: 16 Recent cases. Their saved HTML was recorded from the old hand-written partial before the conversion.
- Verification:
  - `./v3 test RenderDefinitionsGoldenTest RenderDefinitionsParityTest RenderDefinitionCompilerTest RecentPostTest`: passed. The definition matched the old partial's saved HTML on the first run; no saved file changed.
  - Smoke set: passed.
- Notes:
  - Differs from the plan: no `server()` pieces are needed. The author has a JavaScript twin, and title and text arrive as item data from `RecentPageController::present()`. So the archive stores item data only.
  - Consumers unchanged: `templates/pages/recent.php`, `templates/pages/inbox.php`.
  - Not done: the plan adds `recent_entry` to the definition list in AGENTS.md. This session's permission check blocked an edit to AGENTS.md, so the maintainer decides that edit.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 2 - The archive carries the Recent list

**Original estimate: 0.25**

**Retrospective stage work: 0.20**

- Changes:
  - `FeatureFlagRegistry`: `FORUM_OFFLINE_RECENT_ENABLED`, default on, group Experience.
  - `PublicOfflineSnapshotBuilder`: `insertRecentRows()` fills a new `recent_rows` table (post ID, thread ID, time, item) in `build()` and `buildUpdate()`. Rows come from `RecentPostRepository::listSql(false)` and `RecentPageController::present()`. Only posts whose thread is in the archive are kept. `SNAPSHOT_VERSION` is 6. The metadata key `recent_rows` holds the row count, `off`, or `unavailable: <reason>`.
  - `public/assets/offline_reader.js`, `applyUpdate`: replaces the rows of the update's threads; a base without the list never gets a partial one; an update without the list retires the base's list.
- Verification:
  - `./v3 test PublicOfflineSnapshotBuilderTest PublicOfflineSnapshotManifestTest OfflineSnapshotPublisherTest MembersOfflineSnapshotTest FeatureFlagEvaluatorTest`: passed (40 tests). New cases: the saved list equals the live list for saved threads; a hidden, retracted, identity, expansion, negative-score and ported-comment post are absent; flag off leaves no table; a source without Recent's columns leaves no table and records why; an update file holds rows of its own threads only.
  - Smoke set: passed.
- Notes:
  - Differs from the plan: an update file carries the Recent rows of its own threads, not the whole list. The whole list would not fit the update's 8 MB limit on a large site. A post hidden in an older thread stays until the next full archive, as its thread copy already does.
  - The item holds no post body, only the 280-character text Recent shows.
  - Thumbnails are left out: image files are not in the archive.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 3 - The archive holds every public thread

**Original estimate: 0.10**

**Retrospective stage work: 0.15**

- Changes:
  - `PublicOfflineSnapshotBuilder::build()` keeps every visible thread by default (`EVERY_THREAD`). `DEFAULT_THREAD_LIMIT` (200) stays as an optional cap, and the update file still holds the 20 newest threads.
  - Threads are now selected one row at a time (`selectedThreadRows()`), pinned first, so memory does not grow with the thread count. `snapshotThreadRows()` returns the same rows as before.
  - `metadata.thread_limit` reads `all`.
  - `tests/Support/offline_selection_memory.php` now expects every thread and its Recent row.
- Verification:
  - `./v3 test PublicOfflineSnapshotBuilderTest PublicOfflineSnapshotManifestTest OfflineSnapshotPublisherTest MembersOfflineSnapshotTest`: passed (14 tests).
  - Synthetic build, 2 KB posts: 1,000 threads give 6.6 MB at 4 MB peak memory; 10,000 threads give 65.5 MB at 8 MB peak memory.
- Notes:
  - **Blocked: the zenmemes.com size is not measured.** This session has no production data. Public pages show that Recent has between 100 and 149 pages, so 5,000 to 7,500 posts. At the 2026-12-08 density (1.4 MB for about 200 threads) the full archive is likely 6 to 12 MB. That range crosses the plan's 10 MB stop, so the maintainer must measure before the flag's default ships. Stages 4 and 5 do not depend on the number; they work with any thread limit.
  - The size limit stays at 100 MB. A site above it fails the build with the existing error.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 4 - Offline, every page of Recent shows from the archive

**Original estimate: 0.25**

**Retrospective stage work: 0.30**

- Changes:
  - `public/service_worker.js`: `recentAddress()` and `readerDrawsRecent()`. In `offlineFallback`, `/recent` goes to the reader when the kept reader shell carries `data-offline-recent="1"`. Recent is not added to `supportsOfflineNavigation`, so Recent online never opens in the reader. A kept copy still answers first; that path is unchanged.
  - `templates/pages/offline_reader.php`, `OfflineReaderController`: the shell carries `data-offline-recent` and `data-pending-chip-approval`, and loads `render/helpers.js` and `render/definitions.js`.
  - `public/assets/offline_reader.js`: `savedRecentPage()` pages through `recent_rows`, 50 a page, and sets `continues_thread` as `present()` does. `renderRecentPage()` draws rows with `forumRender.definitions.recent_entry` in the online page's markup. Without the list, `showNotOnDevice()` shows the kept not-on-device page at the same address.
  - Interface text: none new. "No posts on this page", "No posts yet", "Previous", "Next" and "First page" are the online page's words.
- Verification:
  - `tests/OfflineRecentTest.php` (new, 5 tests): passed. Worker route with the flag on, off and no shell. Three pages of 50, 50 and 41 rows equal the live list, and each row's HTML equals the server's, byte for byte. An archive without the list draws nothing. The reader file holds no Recent row markup.
  - `tests/browser/offline_recent.mjs` (new), real Chrome, 375 px wide: passed, 7 checks. No earlier visit and no kept copy; a page past the end; an archive without the list; online again; flag off; a kept copy wins.
  - `./v3 test --smoke` plus `OfflineNavigationWorkerTest`, `OfflineSnapshotPresentationTest`, `PublicOfflineSnapshotBuilderTest`, `AbsentRetractionSnapshotTest`, `FeatureFlagEvaluatorTest`, `FeatureFlagsBehaviorTest`, the render definition tests: passed (605 tests). The full suite was not run.
- Notes:
  - `OfflineNavigationWorkerTest::testUncachedActivityPositionGetsTheNotOnDevicePageNotTheReaderShell` changed: for `/recent` the worker now reads the kept reader shell once, to learn the flag.
  - A reply whose thread is unavailable is not in the archive, so offline Recent leaves that row out. The live page shows it as "Unavailable thread".
  - Found while testing: in the installed app with navbar copies on, `instant_taps` already keeps a copy of `/recent/` while idle, without a visit. There the archive answers page 2 and later, and the first page before that copy exists.
  - No instant-launch path changed.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 5 - A row opens the saved thread at that post

**Original estimate: 0.10**

**Retrospective stage work: 0.03**

- Changes: none in code. `renderOfflineThread()` in `offline_reader.js` already scrolls to `#post-ID` after it draws (added for notification taps). Stage 2 keeps only rows whose thread is in the archive, so every row has a saved thread.
- Verification:
  - `tests/browser/offline_recent.mjs`: "offline, a reply row opens the saved thread at that post" passed. The address is the row's link, the post is on the page and its top is in view. "online again, Recent is the live page" passed.
- Notes: the plan expected a scroll change; inspection found it in place.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 6 - Records

**Original estimate: 0.05**

**Retrospective stage work: 0.05**

- Changes:
  - Concepts: `recent_conversation.md` (row definition, offline behavior), `render_definitions.md` (`recent_entry`), `not_on_device_page.md` (Recent without a list), `feature_flags.md` (the flag waits for the archive).
  - `device_first_checklist.md`: item 2c keeps Music rows and drawing Recent online; what item 4 can reuse.
  - `docs/plans/README.md`, the effort ledger, the debug log.
  - `PF-20261111-F13`: `Workflow: blocked`, a dated note; `docs/feedback/README.md` regenerated with `./v3 feedback index`.
- Verification: `./v3 feedback check`: 0 problems. `./v3 plans open` lists the cycle. `./v3 render-definitions --check`: clean.
- Notes: AGENTS.md still lists the render definitions without `recent_entry` (see Stage 1).

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*

## Stage 7 - iPhone replay

**Original estimate: 0.05**

- Status: pending. It needs the PR merged and deployed, the flag on, and the archive published at version 6.
- Replay for Ilya: open the installed app online once and wait for Offline Reading to show the archive as saved. Turn on airplane mode. Tap Recent, then Next, then a reply row.
- Expected: Recent's rows; page 2; the saved thread at that reply. If Recent shows "Not on this device", Offline Reading names the archive version; refresh it online and try again.
- Note: with navbar copies on, the app may already hold a kept copy of Recent's first page. Page 2 is the clean test of the archive.

## Final verification

- Passed: the smoke set plus the tests for what changed (605 tests at Stage 4; rerun after the last merge of main, see the PR). `tests/browser/offline_recent.mjs` in real Chrome: 7 checks.
- Not run: the full suite (`./v3 fulltest`); the maintainer runs it.
- Pending: the archive size on zenmemes.com; the iPhone replay; production deployment.
- Not verified: qdb.us, whose listing rule (`QdbModeration`) is part of the query the builder reuses but has no fixture here.
- Completion Contract: normal entry, outcome and recovery are met in the browser replay. Deployment and the release condition are pending.
- Differences from the approved plan, each recorded in its stage: no `server()` pieces (Stage 1); an update file carries its own threads' rows, not the whole list (Stage 2); AGENTS.md not edited (Stage 1); no scroll change was needed (Stage 5).
- Final diff review: done on `git diff main...feat/offline-recent`. No read-model table, column or index changed.

## Study closeout

2027-01-02 UTC · Claude · v3/offline_public_navigation · Step 4 closeout · R1/P2 · scope v4/A. Retrospective cycle scope 0.95 against a projection of 1.05: the row conversion and Stage 5 were smaller than planned; the update merge and the browser replay were larger. Six of seven stages complete; Stage 7 pending. Single exposed rater. Maintainer comfortable-fit judgment: pending. Study acceptance: pending.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
