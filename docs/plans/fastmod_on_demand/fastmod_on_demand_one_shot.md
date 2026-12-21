Cycle: v3/fastmod_on_demand · one-shot · [plans](../README.md) · [page serving item 7](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/fastmod_on_demand.md)
Extended estimates: enabled

**Cycle estimate: 0.36**

Storage changes: none
Status: Verified locally. [PR #718](https://github.com/gulkily/v3/pull/718) open. Production replay pending.
Branch: `perf/fastmod-on-demand` from freshly fetched `origin/main` at `24ebe9810`
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt), first visits
Predecessor: [PR #717](https://github.com/gulkily/v3/pull/717) deployed, [measurements](../page_serving_timing/page_serving_timing_one_shot.md)
Planning commit: `d1c05e616`

# Skip Fastmod work on reads independent of derived labels

Original request: “quite responsive. please proceed”

Authorization: 2026-12-21 UTC. Ilya reported the deployed site responsive and authorized the proposed item 7. Open a separate follow-up PR. No deployment, schema, policy, new score source, publishing, UI or parent Step 3 changes.

## Approach and boundaries

The ordinary GET path prepares a private score overlay during metadata validation. Even moving that call leaves QDB dispatch requesting the overlay before route selection. Keep one connection and make the need for derived labels a property of the reader.

- Extend `Http/RouteServices`. Keep `pdo()` as the safe default that prepares `Scoring/FastmodMetaRead` once per connection. Expose a way to reuse that connection without triggering preparation. A rebuild that replaces the file must reset both the connection and its preparation state. Keep docs restrictions, busy timeouts and existing fallback for unavailable scores.
- In `Application`, use that access for metadata, profile resolution and QDB viewer votes. Defer QDB thread reads to the existing route services in `Qdb/QdbExperience`. Preserve rejection, aliases and QDB results.
- Use it for `Http/RecentPageController` lists, thumbnails and post location, including standard Gallery. Keep Zen Gallery tag-aware. `Calendar/CalendarQuery` checks human approval labels independently of Fastmod's meta mapping. Preserve effective labels whenever a calendar tag is supplied. Unfiltered calendar results carry event, title and author fields.
- Ordinary board search uses `ReadModel/ThreadSearchPage` and `templates/pages/board_search.php`. Its rows omit the board's extra label line. `Http/ApiTextController::listIndex()` emits ID, title and reply count. Verify both with real derived labels before retaining either change. Keep board, tag, filtered calendar and thread reads on the default path.
- Update [effective tags](../../concepts/effective_tags.md) and [page timing](../../concepts/page_timing.md). Reuse [calendar](../../concepts/calendar.md) and [Fastmod scoring](../../concepts/fastmod_scoring.md) unchanged. Record the previous release observations in the epic.

## Verification and recovery

Check real application requests with automatic tagging on, signed out and signed in, including pagination, alternate views, QDB, actual tag membership and file replacement. Use existing request timings to prove the skipped work. Compare output with the default reader and sample local latency. Run the smoke set and affected tests. Review the diff, links and feedback. Roll back a reader to `pdo()` if it starts using effective labels. No migration or purge. Post-deploy timing and phone replay stay pending.

## Study history

2026-12-21 UTC · v1 / R1 / P2 · baseline `24ebe9810`. Single exposed Codex rater after production samples and code inspection. All three frozen hashes verified. Intake and execution entry **0.36** for shared connection lifecycle, reader selection, cross-profile checks and evidence. No blind intake. This child covers item 7 alone.

*— Codex · 2026-12-21 UTC*

## Implementation

2026-12-21 UTC. `RouteServices::pdoWithoutTagSetup()` checks read permission and file identity and opens the connection with the existing wait limit. `pdo()` requests the same connection and prepares the overlay once. Replacing the file clears the preparation state. Independent readers can see an existing overlay, so their results must be identical either way. There is no route allowlist or second connection.

The application now checks metadata and viewer profiles without requesting tags. QDB gets its thread connection when it reads threads. Its viewer votes come from viewer tags. Recent and Gallery use post data, except for Zen Gallery. Ordinary search matches title or body and displays rows without the label line. The list API emits only IDs, titles and reply counts. Unfiltered calendar queries still verify human approvals. The automatic mapping adds only `meta`. Filtered calendars, including feeds, retain effective labels. The board, tag pages and QDB thread readers still use `pdo()`.

## Local comparison

Used the seven application files at `24ebe9810` and their working versions in separate PHP CLI processes with OPcache enabled. Both used the zenmemes profile, an isolated copy of the local read model, the same read-only score input and process-only tagging flags. Alternate which version runs first. For each request create a fresh Application, reset asset hashes, call `handle('GET', ...)`, capture `RequestTiming` and compare response digests. Exclude two warm-up pairs per route from timings. These are signed-out server measurements without a network or browser.

Every one of the 620 pairs matched, including warm-ups. The five optimized routes went from preparing the overlay every time to skipping it every time. The last three routes below prepared it in both versions.

| Route | Median before → after (ms) | p95 before → after (ms) |
| --- | ---: | ---: |
| Recent | 58.21 → 52.31 | 70.87 → 67.29 |
| Calendar | 30.92 → 26.80 | 48.31 → 35.36 |
| Gallery | 31.99 → 28.63 | 36.63 → 39.55 |
| Search (`forum`) | 53.91 → 47.65 | 60.78 → 55.25 |
| List API | 28.86 → 25.40 | 32.61 → 27.35 |
| Tags / meta | 63.40 → 61.73 | 76.90 → 78.93 |
| Zen Gallery | 45.74 → 43.97 | 59.85 → 58.70 |
| Threads | 127.08 → 124.40 | 136.39 → 141.23 |

Main comparison: 31 measured pairs per route, nearest-rank p95. An earlier 11-pair run overlapping the smoke checks gave noisy medians, including 36.57 → 37.54 ms for the list API. Repeating with 61 measured pairs on the list API and the three routes with higher p95 gave the following results.

| Route | Repeat median before → after (ms) | Repeat p95 before → after (ms) |
| --- | ---: | ---: |
| Gallery | 32.30 → 28.82 | 35.05 → 31.85 |
| List API | 30.15 → 27.07 | 46.12 → 40.08 |
| Tags / meta | 67.71 → 67.70 | 79.86 → 78.00 |
| Threads | 134.75 → 135.30 | 248.94 → 190.38 |

The higher p95 values did not repeat. Threads varied substantially in the tail. Use the [production baseline](../page_serving_checklist.md#production-after-pr-717) to check the deployed result. Local timings cannot establish production gains.

## Verification

- Passed: The new expectation for Recent failed on the original code and passed after implementation. Five focused checks passed. `FastmodOnDemandTest` uses a real score, a fixture with the equivalent board tag removed, and real viewer session cookies. It compares bodies with a pre-decorated connection, checks derived membership on tag and filtered calendar pages, exercises QDB, alternate Gallery, feeds and replacement of the database file.
- Passed: A disposable site served through `public/router.php` and `public/index.php` reported no Fastmod step on Recent, Calendar, ordinary Gallery, search and About. Tags, a filtered calendar and an isolated Threads miss reported the step. The next Threads hit returned identical HTML without worker timings. Chromium verified the π timing display on Recent. Timing off omitted the header.
- Mixed: `./v3 test --smoke FastmodOnDemandTest FastmodDerivedTagsTest FastmodMetaTest FastmodTaggingFlagTest PageTimingTest ApplicationServerTimingTest HighTrafficTest HighTrafficPublicationTest ReadModelRequestRebuildTest RecentPostTest GalleryPageTest CalendarPageTest CalendarIcsTest BoardSearchTest BoardListTest TagPaginationTest ZenStripTest QdbExperienceRoutingTest QdbBoardPolicyTest QdbPageTest QdbWelcomeSelectionTest QdbQuoteNumbersTest QdbModerationTest ViewerSessionStoreTest PrivateAccessConfirmationTest PrivateSiteAuthTest LocalAppSmokeTest SiteProfileRegistryTest PlansOpenTest` passed 695 of 701. All six failures reproduced in an isolated checkout of `24ebe9810`. The full suite was not run.
- Baseline failures: `CalendarPageTest::testNavLinksToTheCalendarWhileEventSupportIsOn` expects the old More placement. The deployed code renders a fixed Calendar tab on both pages. The five others match [item 1](../page_serving_timing/page_serving_timing_one_shot.md#verification). No unrelated assertions changed.
- Passed: All ten changed PHP files linted. Checked the staged diff and 51 relative links, including anchors. The isolated feedback check passed for PF-20261111-B26. The repository-wide check still reports the unrelated invalid Evidence field on PF-20261111-B07.

## Closeout

2026-12-21 UTC · v1 / R1 / P2 · same rater and exposure. Retrospective assessment **0.36**. No scope revision. Maintainer fit and acceptance pending.

Review: Shared connection lifecycle, consumer boundaries, request paths and documentation checked. No UI, storage, dependency, score policy, visibility or publication changes. The parent Step 3 working edits remain separate.

Next: After deployment, repeat signed-in and signed-out phone loads and the nine-route production sample. Check the header on live pages, the list API body separately, and actual tag membership and pagination. Keep PF-20261111-B26 blocked for production acceptance. If a reader needs labels, restore its default `pdo()` call. Reverting this change needs no data migration.

Implementation commit: `7606d93ef`. Verified parent `d1c05e616` and feedback trailer. Pushed `perf/fastmod-on-demand` and opened [PR #718](https://github.com/gulkily/v3/pull/718) against `main`. No merge or deployment of item 7.

*— Codex · 2026-12-21 UTC*
