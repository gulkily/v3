> **Feature plan:** [Step 1](./page_serving_step1_solution_assessment.md) · [Step 2](./page_serving_step2_feature_description.md) · [Step 3](./page_serving_step3_development_plan.md) · Step 4

Debug mode: enabled ([debug log](./page_serving_debug_log.md))

Status: Approved Step 2 revision 1, 2026-12-21 UTC (“approved step 2”). Step 1 B + C remains approved at `aa354068d`.

Request: “please revise it with these findings” after the indexed lookup experiment.

Disposition: Replace mandatory precomputation with selective lookup. Make 10 ms a tuning goal. The revised acceptance criteria supersede the earlier Step 3 plan. Step 3 needs fresh review. Original Steps 2 and 3 remain at `866a839bc` and `9982cfd46`.

Effort study: `v3/page_serving` ([ledger](../effort_ledger/page_serving.md))

Extended estimates: enabled

**Cycle estimate: 0.70**

Storage changes: none to the read model. Propose indexes only in the private Fastmod database for the score sources that benefit. No derived table, refresh job or new service.

Feedback: [PF-20261111-B26 — First visits are slow](../../feedback/items/PF-20261111-B26.txt)

# Step 2 — Faster public pages

## Problem

[Observed on zenmemes.com](../page_timing/page_timing_one_shot.md#outcome), a high-traffic miss took 18.2 seconds. A hit took about 0.6 seconds. On live pages, template work took up to 6 seconds in three rounds. Fastmod alone added 0.6–1.6 seconds.

The [local experiment](../page_serving_checklist.md#evidence-for-item-2) cut median tag processing from 38.85 to 5.69 ms with 100 matches. With 1,000 matches it fell from 57.76 to 29.59 ms. Both fixtures used 20,000 synthetic scores. Production savings remain unknown.

## User stories

- As a visitor, I want the first page to open quickly, even without JavaScript.
- As a member, I want my post and its tags to appear promptly so I can find it again.
- As Ilya on my iPhone, I want navbar taps to show the next page immediately.
- As a shared-host operator, I want to identify slow requests and recover without another service.

## Intended state

```mermaid
flowchart TD
  Open["Open a page"] --> Device{"Usable device copy?"}
  Device -->|Yes| Show["Show the page on the device"]
  Device -->|No| Shared{"Shared public page?"}
  Shared -->|No| Live["PHP renders live"]
  Shared -->|Yes| Copy{"Safe published copy?"}
  Copy -->|Yes| File["Apache serves the file"]
  Copy -->|No| Live
  Copy -->|No| Queue["Queue affected pages"]
  Write["Post, reply, like or tag"] --> Model["Public read model"]
  Model --> Queue
  Scores["Private score changes"] --> Queue
  Scores --> Select["Select matches privately"]
  Select --> Labels["Check content and merge public labels"]
  Model --> Labels
  Labels --> Live
  Labels --> Worker["Worker renders affected pages"]
  Queue --> Worker
  Worker --> Files["Replace published files"]
  Files --> Copy
  Worker --> Snapshot["Refresh offline data"]
  Snapshot --> Device
```

The diagram covers the whole [checklist](../page_serving_checklist.md). The first release improves live reads and measures rendering. The publisher follows later.

## Core requirements

- Let SQLite maintain private indexes as scores change. Fetch qualifying candidates and check current content before merging labels during reads.
- Preserve human labels, order, suppressions, visibility, counts and pagination. Keep raw scores off the public connection and out of downloads.
- Serve a safe published copy while refreshing it in the background. When none exists, render live and queue the page.
- Publish common HTML for both roles. Keep viewer choices in the browser before paint and preserve basic reading without JavaScript.
- Replace the two publishers with one background path and an instance switch. Prioritize a new post’s thread.

## Delivery scope and completion

Work type: Application change. Items 1–2 measure renderer, template and Fastmod costs, then test indexed lookups. Compare full page times before choosing the next fix.

First release: Demonstrate faster live reads on zenmemes.com with identical labels. If an index is unavailable or gives incorrect results, retain the existing selector. Keep human labels readable when scores are absent. Roll back regressions and verify recovery.

Later releases: Address the costliest measured template work first if justified. Move refreshes off requests, then consolidate publishing on zenmemes.com and Rap Club. Keep device rendering in the [device-first cycle](../device_first_checklist.md). The script-loading request remains pending.

## Simple user flow and known environment

1. Ilya opens the board cold on his iPhone, then taps Recent, Tags and a thread. Repeat signed in and out.
2. He checks π for first-byte time and page source. Compare cold opens and warm taps separately before and after each release.
3. A member replies. Reopen the thread and board to verify freshness. If publication stalls, retain safe copies and surface worker recovery in the cockpit.

## Success criteria

- For items 1–2, compare repeated, matched live loads by route and role. Require lower median first-byte time on affected routes, correct labels and no repeatable increase in the 95th percentile. Record sample counts and failures.
- Aim for `fastmod_tags` below 10 ms. Report misses. A miss alone does not justify a cache or block a faster page.
- Across the epic, 95% of measured public network loads on zenmemes.com should reach first byte under one second over a representative week. Include fast Apache hits and PHP responses. Report device hits separately. Include home, Threads, Recent, Tags, Calendar, Gallery, About and thread pages. The slow list supplies diagnostics only.
- For published pages, verify hits avoid rendering. Track true misses separately. Update a new post’s thread within 10 seconds and the board within 60 seconds. Check the rebuild log for unexpected daily rebuilds.

## Risks and shared components

- Many matches can make content checks expensive. Time selection, validation and temporary labels separately using `Scoring/FastmodDerivedTags` and `FastmodMetaRead`. Test local and LLM sources, edits, imports, pruning and score changes against the current reader.
- Index support and write costs vary. Check host compatibility, malformed scores, threshold boundaries and write cost through `Scoring/SqliteFastScoreStore` and `LocalMetaScores`. Verify safe downgrade and retain existing queries.
- Host load can obscure gains. Reuse `Support/RequestTiming`, `Host/SharedRenderWorker`, `View/TemplateRenderer` and `public/assets/page_timing.js`. Replay on Ilya’s phone.
- Stale copies can hide writes. Check affected routes and worker recovery using `Host/HighTrafficCache`, `StaticArtifactBuilder` and `TaskQueue/SqliteTaskQueueStore` before retiring either publisher. Preserve `public/.htaccess` customizations.

## Concepts touched

Update [Fastmod scoring](../../concepts/fastmod_scoring.md) and [high-traffic timing](../../concepts/high_traffic_mode.md). Propose Page timing. Defer changes to [static publication](../../concepts/static_publication.md). Reuse [kept pages](../../concepts/kept_page_copies.md) and [render definitions](../../concepts/render_definitions.md) unchanged.

## Revision checks

`git diff --check`, local links, anchors and diagram references passed. `./v3 plans open` reads the highest step and shows the Step 2 approval request in its status. The diagram was checked structurally only.

`./v3 test --smoke PlansOpenTest` passed 526 of 531, including all five plan checks. The same five long-standing failures remain in AgentPostingApiTest, SingleRequestHttpTest, SignedPostBundleValidatorTest and RenderDefinitionsParityTest. The full suite was not run. Production and iPhone verification await implementation.

## Study checkpoint

2026-12-21 UTC · `v3/page_serving` · Step 2 revision 1 · v3 / R1 / P2 · baseline `aa5b01b` · reviewed at `9982cfd46`. Single exposed Codex rater after the experiment and prior plans. Verified the three frozen R1 hashes.

Original Step 2 covered the epic at 2.6. Items 1–2 alone were 0.9 at Step 3 and 1.0 in its first draft revision. The revised first cycle projects **0.70** including timing, indexed selection, verification and rollback. Removing the refresh lifecycle reduces work. Acceptance and production performance remain pending.

*— Claude (claude-opus-5-5), 2026-12-21 UTC*

*— Revision 1 · Codex · 2026-12-21 UTC*
