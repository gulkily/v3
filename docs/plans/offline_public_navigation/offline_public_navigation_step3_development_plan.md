> **Feature plan:** [Step 1](./offline_public_navigation_step1_solution_assessment.md) · [Step 2](./offline_public_navigation_step2_feature_description.md) · [Step 3](./offline_public_navigation_step3_development_plan.md) · [Step 4](./offline_public_navigation_step4_implementation_summary.md)

Status: Step 3 approved 2027-01-01 22:38 Eastern ("approved step 3"); Step 4 in progress. Step 2 approved 2027-01-01 (revision 1). Step 1 approved 2026-11-29 (Option A).

Debug mode: enabled\
Effort study: railspike-effort / v3/offline_public_navigation · [ledger](../effort_ledger/offline_public_navigation.md)\
Extended estimates: enabled\
Epic: related to [device-first reading](../device_first_checklist.md), items 2c and 4\
Feedback: [PF-20261111-F13](../../feedback/items/PF-20261111-F13.txt) (stays open after this slice)\
**Cycle estimate: 1.05**

Storage changes: none in the read model. ⚠ The saved archive changes, in `/offline/snapshot.sqlite3` and `/offline/update.sqlite3`:

- New table `recent_rows`: one row per post that Recent lists. It holds the post ID, its thread ID, its time and the row's server pieces.
- `SNAPSHOT_VERSION` goes from 5 to 6.
- The archive holds every public thread. Today it holds pinned threads plus the 200 newest.

Feature flag: `FORUM_OFFLINE_RECENT_ENABLED` (new, default on). Off: the archive has no `recent_rows`, and the worker and reader behave as today.

# Step 3: Development Plan — Recent opens offline from the saved archive

## Answers carried from Step 2

- This cycle converts the Recent row. Item 2c keeps Music and drawing Recent online.
- Offline, a kept copy of Recent wins over the archive.
- Every page of Recent opens offline.
- The archive holds every public thread, text only. Stage 3 stops to ask if the archive passes 10 MB.

Correction to Step 2: the second consumer of `recent_entry.php` is Inbox (`templates/pages/inbox.php`), not a page named Unread.

## Completion Contract

- Normal entry: the Recent link, offline, in the browser and in the installed app.
- Outcome: every page of Recent shows from the archive. A row opens the saved thread at that post. Online again, Recent is the live page.
- Recovery: with a version 5 archive, the reader gets the kept copy if there is one, else the not-on-device page. The next archive download fixes it.
- Deployment: merged, deployed, flag on, archive published at version 6. Stage 3's size check needs production data.
- Release condition: Ilya's iPhone replay (Stage 7) passes. Until then the feedback item stays `blocked`, not `done`.

## Key Risks

- **High risk: the archive grows too large for a phone.** Impact: slow download and high memory, because the reader loads the whole file. Validate in Stage 3, before Stages 4–5 depend on every thread being there. Mitigation: stop and ask above 10 MB; the fallback is a higher thread limit, not every thread.
- **High risk: Recent or Inbox changes online.** Impact: a visible regression for every reader. Validate in Stage 1 with golden fixtures taken from the old partial first. Mitigation: Stage 1 ships alone, with no offline change.
- **Offline Recent lists a post the live Recent excludes.** Impact: a hidden, flagged or ported post shows. Validate in Stage 2: the builder runs `RecentPostRepository::listSql()`, and a test compares the two lists. Mitigation: the device only reads `recent_rows`; it never filters.
- **The installed app differs from the browser.** Validate in Stage 7 on Ilya's iPhone.

## Stage 1

**Estimate: 0.25**

- Goal: the Recent row is a render definition. Recent and Inbox look unchanged.
- Dependencies: none.
- Expected changes: add `templates/definitions/recent_entry.html`; run `./v3 render-definitions`; `templates/partials/recent_entry.php` becomes generated. The author name, thread title and text come through `server('key', …)` pieces, because `renderAuthorHtml` and `ThreadTitle` are large server code. The definition takes `continues` from its caller. Add `recent_entry` to the list in AGENTS.md and CONTRIBUTING.md.
- Verification approach: record golden fixtures from the old partial before converting (thread, reply, continued reply, unavailable thread, thumbnail). Then `RenderDefinitionsGoldenTest`, `RenderDefinitionsParityTest`, `RenderDefinitionCompilerTest`, `RecentPostTest`, and the smoke set.
- Estimate details: driver: five row branches and two consumers; uncertainty: a helper without a JavaScript twin.
- Risks or open questions:
  - Impact: a row differs by whitespace or an attribute.
  - Early warning / validation: the golden diff.
  - Mitigation: fix the definition until the diff is empty; do not update the golden file.
- Canonical components/API contracts touched: `templates/definitions/`, `HelperRegistry`, `public/assets/render/helpers.js`, `row_thumbnail`, `templates/pages/recent.php`, `templates/pages/inbox.php`.

## Stage 2

**Estimate: 0.25**

- Goal: the archive carries the Recent list, decided by the server.
- Dependencies: Stage 1.
- Expected changes: add `FORUM_OFFLINE_RECENT_ENABLED` to `FeatureFlagRegistry`. In `PublicOfflineSnapshotBuilder.php`, `build()` and `buildUpdate()` fill `recent_rows` when the flag is on. The rows come from `RecentPostRepository::listSql(false)` and `RecentPageController::present()`, limited to posts in archived threads. Each row stores the pieces Stage 1 records (`Runtime::recordPieces()`). Raise `SNAPSHOT_VERSION` to 6. In `offline_reader.js`, `applyUpdate` replaces `recent_rows` from an update file.
- Verification approach: extend `PublicOfflineSnapshotBuilderTest`: a negative-score reply, a ported comment, an identity post and a scripture expansion are absent; the order equals the live list. `PublicOfflineSnapshotManifestTest`, `OfflineSnapshotPublisherTest`, `MembersOfflineSnapshotTest`.
- Estimate details: driver: two build paths and the update merge; uncertainty: QDB's listing rule on qdb.us.
- Risks or open questions:
  - Impact: an update file leaves a stale row after a post is hidden.
  - Early warning / validation: a test hides a post between archive and update.
  - Mitigation: an update carries the whole Recent list, not a difference.
- Canonical components/API contracts touched: `RecentPostRepository`, `RecentPageController::present()`, `PublicOfflineSnapshotBuilder`, `OfflineSnapshotPublisher`, `FeatureFlagRegistry`. No JavaScript copy of the eligibility rule.

## Stage 3

**Estimate: 0.10**

- Goal: the archive holds every public thread, and its size is known.
- Dependencies: Stage 2.
- Expected changes: `PublicOfflineSnapshotBuilder` takes every visible thread; `DEFAULT_THREAD_LIMIT` stays as an optional cap. The size limit stays at 100 MB. Record the size in the Step 4 summary.
- Verification approach: build on the largest data this session can reach and record threads, posts and bytes. For zenmemes.com, Ilya runs the publish command once and gives the size, or the number comes from the first deploy with the flag off.
- Estimate details: driver: small code change; uncertainty: the production size is unknown (1.4 MB at 200 threads on 2026-12-08).
- Risks or open questions:
  - Impact: above 10 MB the download and memory cost is too high.
  - Early warning / validation: the measured size.
  - Mitigation: stop and ask before Stage 4. Do not pick a limit alone.
- Canonical components/API contracts touched: `PublicOfflineSnapshotBuilder`, `metadata.thread_limit`.

## Stage 4

**Estimate: 0.25**

- Goal: offline, `/recent/` and `/recent/?page=N` show from the archive.
- Dependencies: Stages 1–3.
- Expected changes: `service_worker.js`: with the flag on, `/recent/` joins `supportsOfflineNavigation`; a kept copy still answers first. `offline_reader.js`: a Recent page reads `recent_rows`, 50 a page, and calls `forumRender.definitions.recent_entry`; it sets `continues` as `present()` does. Previous and Next reuse the tag page's paging. The reader loads `helpers.js` and `definitions.js` as `ForteBoardController` does. With no `recent_rows` table, the worker answers with the not-on-device page. No new interface text.
- Verification approach: `OfflineNavigationWorkerTest`, `OfflineSnapshotPresentationTest`; a test that `offline_reader.js` holds no Recent row markup; a headless browser replay offline: no kept copy, version 6; no kept copy, version 5; kept copy present; page 2; flag off.
- Estimate details: driver: worker order and five replay cases; uncertainty: instant launch paths in the worker.
- Risks or open questions:
  - Impact: the reader shell opens, then finds no `recent_rows`, and shows an empty page.
  - Early warning / validation: the version 5 replay.
  - Mitigation: the reader shows the not-on-device content itself in that case.
- Canonical components/API contracts touched: `supportsOfflineNavigation`, `offlineFallback`, `notOnDevicePage`, `savedTagPage`, `forumRender`.

## Stage 5

**Estimate: 0.10**

- Goal: a row opens the saved thread at that post, and Recent is live again online.
- Dependencies: Stage 4.
- Expected changes: the reader's thread page scrolls to `#post-ID` after it draws. A row for a post whose thread is not in the archive cannot occur, because Stage 2 limits rows to archived threads. Online, the worker's existing network-first path serves the live page.
- Verification approach: browser replay: tap a reply row offline, land on that reply; go online, reload Recent, see the server page.
- Estimate details: driver: one scroll and two replays; uncertainty: low.
- Risks or open questions:
  - Impact: the scroll runs before the posts exist.
  - Early warning / validation: the replay on a long thread.
  - Mitigation: scroll after the draw call returns.
- Canonical components/API contracts touched: `renderThreadDetail` in `offline_reader.js`.

## Stage 6

**Estimate: 0.05**

- Goal: the records say what exists.
- Dependencies: Stages 1–5.
- Expected changes: update `docs/concepts/recent_conversation.md`, `render_definitions.md` and `not_on_device_page.md`; add the flag to the flag reference; update `device_first_checklist.md` (item 2c keeps Music and online drawing; item 4 reuses the address list and old-archive rule) and `docs/plans/README.md`; add a dated note to PF-20261111-F13 with `Workflow: blocked`.
- Verification approach: link check; `./v3 plans open`; the flag documentation test.
- Estimate details: driver: six files; uncertainty: low.
- Risks or open questions: none material.
- Canonical components/API contracts touched: the concept inventory, the feedback item format.

## Stage 7

**Estimate: 0.05**

- Goal: the feature works on Ilya's iPhone.
- Dependencies: the PR merged and deployed, flag on, archive at version 6.
- Expected changes: none in code. Record the result in the Step 4 summary and the feedback item.
- Verification approach: Ilya opens the installed app online once, waits for the archive, turns on airplane mode, and taps Recent without visiting it first. He opens page 2 and a reply row. A desktop pass does not count.
- Estimate details: driver: one replay by the maintainer; uncertainty: earlier offline cycles failed on this phone after passing elsewhere.
- Risks or open questions:
  - Impact: no worker is installed, so nothing answers offline.
  - Early warning / validation: the launch log on Offline Reading.
  - Mitigation: that case is PF-20261218-F01; record it and keep this item `blocked`.
- Canonical components/API contracts touched: Offline Reading's launch log.

## Concepts touched

[Recent conversation](../../concepts/recent_conversation.md) (row source changes); [render definitions](../../concepts/render_definitions.md) (gains `recent_entry`); [kept page copies](../../concepts/kept_page_copies.md) (used unchanged); [not-on-device page](../../concepts/not_on_device_page.md) (used unchanged); *offline reader* (gains Recent).

## Study history

2027-01-02 UTC · Claude · v3/offline_public_navigation · Step 3 · R1/P2 · scope v4/A · 1.05. Up from 1.00: the update file is a second build path, and the author name needs a server piece. Above 1.0, so a split is worth a look: Stage 1 can ship alone as its own PR. Single exposed rater. Stage estimates are stage work and are not summed.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
