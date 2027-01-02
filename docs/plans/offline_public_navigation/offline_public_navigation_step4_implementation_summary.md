> **Feature plan:** [Step 1](./offline_public_navigation_step1_solution_assessment.md) · [Step 2](./offline_public_navigation_step2_feature_description.md) · [Step 3](./offline_public_navigation_step3_development_plan.md) · [Step 4](./offline_public_navigation_step4_implementation_summary.md)

Status: Step 4 in progress on branch `feat/offline-recent`. Steps 1–3 approved (2026-11-29, 2027-01-01, 2027-01-01).

Debug mode: enabled\
Effort study: railspike-effort / v3/offline_public_navigation · [ledger](../effort_ledger/offline_public_navigation.md)\
Extended estimates: enabled\
Feedback: [PF-20261111-F13](../../feedback/items/PF-20261111-F13.txt)\
**Cycle estimate: 1.05** (Step 4 entry: Step 3 projection reaffirmed, 2027-01-02 UTC, same exposed rater)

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
