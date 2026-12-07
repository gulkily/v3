> **Feature plan:** [Step 1](./wait_page_design_step1_solution_assessment.md) · [Step 2](./wait_page_design_step2_feature_description.md) · [Step 3](./wait_page_design_step3_development_plan.md) · [Step 4](./wait_page_design_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/wait_page_design`; host ledger [wait_page_design.md](../effort_ledger/wait_page_design.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.85**

Epic: cycle 3 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved: Step 1 Option C (`752ae5379`), Step 2 (`53959b14d`). Branch `feat/wait-page-design` from `main` at `905350355`.

# Step 3: Development Plan — Wait page design

Storage changes: none. No read-model table, column or index; the task-queue database's tables are unchanged (one new read-only query). New plain files under `state/wait_page/<repo hash>/`: the saved page, the saved meme and, if Stage 1 needs it, one copied meme image.

## Completion Contract

- Normal entry: a signed-in reader opens any page during a schema-bump rebuild, a failed rebuild, maintenance, or a busy read model.
- End-to-end outcome: the saved page in the reader's theme with the real header, plain words for the state, step and count, start time, time left and the top Zen meme. "Read the saved copy" opens the saved board and threads. The page reloads into the live site when the rebuild ends.
- Recovery: no saved page, an old-format page or an unreadable one → the improved hand-built page. No previous rebuild → no time left. No saved meme → no meme module. Failed keeps its reason, next automatic try and closed Details, and no worker log lines (cycle 1 decision).
- Deployment: merged and deployed to zenmemes.com; the four previews checked there at iPhone SE width and without JavaScript; the next real schema-bump deploy observed.
- Release: Step 4 summary with the local replay evidence; the production items stay unchecked in the checklist until observed.

## Key Risks

- **High risk:** **Saved page from older code.** After a schema bump the saved page carries the previous release's markup and asset links. Impact: an unstyled wait page. Early validation: Stage 3 replays a deploy that changes CSS. Mitigation: a format number in the saved page; stale asset links go through the existing redirect; a mismatch falls back to the hand-built page.
- **High risk:** **Saved-copy browsing outlives the update.** Impact: a member keeps getting signed-out static pages after the site is back. Early validation: Stage 5 test. Mitigation: the choice names the rebuild task and is honored only while that task is unfinished.
- **The meme image isn't served during a rebuild.** Early validation: Stage 1 spike. Mitigation: copy the one image and serve it before the read model.
- **Time left misleads.** Mitigation: "about", from the previous rebuild's phase times; hidden once elapsed passes the estimate.

## Concepts touched

[Busy page](../../concepts/busy_page.md) (saved wait page added), [Zen strip](../../concepts/zen_strip.md), [Static publication](../../concepts/static_publication.md), [Internal task queue](../../concepts/internal_task_queue.md), [Page theme](../../concepts/page_theme.md) (reused). Updated in Stage 7.

## Stage 1

**Estimate: 0.2**

- Goal: settle the two unknowns and build the progress data the page shows.
- Dependencies: none.
- Expected changes: spike: request `/images/` and a thumbnail during a local schema rebuild and record the answer. New `WaitProgress` (Host) built from the task-queue store only: `forCurrentRebuild(SqliteTaskQueueStore): ?WaitProgress` with step, done/total, started, attempts and `secondsLeft(): ?int`. New read-only store query `previousCompletedPhaseTimes(string $type): array` (latest completed rebuild before the current one, reusing `phaseTimes()`).
- Verification approach: unit tests for parsing "Posts (12400/30000)." lines, estimates with and without a previous rebuild, and an estimate hidden once overrun. `./v3 test --smoke WaitProgress SqliteTaskQueueStore`.
- Estimate details: driver: estimate from phase times; uncertainty: the spike's answer.
- Risks or open questions:
  - Impact: a wrong estimate.
  - Early warning / validation: tests against a recorded rebuild's lines from the copy of zenmemes.com.
  - Mitigation: show "about N minutes" only; never seconds.
- Canonical components/API contracts touched: `SqliteTaskQueueStore::latestByType()`, `phaseTimes()`, `ReadModelBuilder::PHASE_TIMES_PREFIX`; `DeployController::rebuildState()` stays the Deploy page's source.

## Stage 2

**Estimate: 0.15**

- Goal: the hand-built page gets the new words, progress, time left and a Docs link. It stays as the fallback.
- Dependencies: Stage 1.
- Expected changes: `renderWaitPage()` and `renderReadModelRecovery()` take a `?WaitProgress`. One heading and sentence per state ("The site got an update and is re-reading its history"). A response header marks wait answers for the service worker (Stage 6). The JSON busy answers are unchanged.
- Verification approach: extend `ReadModelBusyPageTest` for each state, with and without progress. Smoke run with that test.
- Estimate details: driver: copy per state; uncertainty: low.
- Risks or open questions: none beyond Stage 1.
- Canonical components/API contracts touched: `FrontController::renderWaitPage()`, `renderReadModelRecovery()`, `renderBusyError()`, `retryRefreshTag()`, `WAIT_PREVIEWS`.

## Stage 3

**Estimate: 0.3**

- Goal: the wait page rendered through the real layout, saved at the end of each rebuild, filled in at request time.
- Dependencies: Stage 2.
- Expected changes: template `pages/wait.php` (header via `layout.php`) with marked slots for state, heading, message, progress, time left, Details and meme. A signed-out render route used only by the render worker. New `SavedWaitPage` (Host): `save(string $html, int $format)`, `load(): ?string`, `fill(string $shell, array $slots): string`, using atomic writes like `TourSnapshots`. A save step after the swap in `ReadModelRebuildTaskHandler`, next to the offline snapshot enqueue, plus `./v3 wait-page refresh` for a new install. FrontController uses the saved page, else Stage 2's page.
- Verification approach: test that saving needs the read model and serving never does. Local replay: save, bump the schema with changed CSS, open a page signed in.
- Estimate details: driver: slot contract across releases; uncertainty: render worker reuse.
- Risks or open questions:
  - Impact: unstyled or broken page after a schema bump.
  - Early warning / validation: the changed-CSS replay above.
  - Mitigation: format number; fallback on any mismatch or unreadable file.
- Canonical components/API contracts touched: `TemplateRenderer::renderPageTemplate()`, `layout.php`, `HighTrafficCache::render()` and `SharedRenderWorker` (as `TourSnapshots` uses them), `ReadModelRebuildTaskHandler::__invoke()`.

## Stage 4

**Estimate: 0.15**

- Goal: the top Zen meme beside the time left.
- Dependencies: Stages 1 and 3.
- Expected changes: the save step renders the featured meme into the saved page through `partials/zen_strip.php` (featured item only, no thumbnail row). If the spike showed images fail during a rebuild, copy that image under the state folder and serve it before the read model. Sites without Zen tags show no module.
- Verification approach: `./v3 test --smoke ZenStrip` plus a saved-page test with and without a meme; the image loads during the local replay.
- Estimate details: driver: the image path; uncertainty: the spike.
- Risks or open questions: a meme retracted during the update stays visible until the rebuild ends. Accepted; it was public when saved.
- Canonical components/API contracts touched: `ZenStrip::load()`, `partials/zen_strip.php`, `ImageController` (unchanged if images work).

## Stage 5

**Estimate: 0.25**

- Goal: "Read the saved copy" for signed-in readers.
- Dependencies: Stage 3.
- Expected changes: a button (a form, so it works without JavaScript) sets a short-lived cookie naming the current rebuild task. `resolveStaticArtifactPath()` answers from the release despite cookies when that cookie names an unfinished task. Each saved page gets a banner, "Saved copy; the site is updating", with Back. Pages outside the release, and every write, get the wait page. Not offered when members-only is on (static serving is already off there) or no release exists.
- Verification approach: front-controller tests for honored, finished-task and members-only cases. Local replay: board and a thread open signed in during the rebuild.
- Estimate details: driver: the cookie rule; uncertainty: banner injection into static files.
- Risks or open questions:
  - Impact: signed-out pages served after the update.
  - Early warning / validation: the finished-task test.
  - Mitigation: honored only while the named task is unfinished; the cookie expires within an hour.
- Canonical components/API contracts touched: `resolveStaticArtifactPath()`, `activeStaticReleaseRoot()`, `StaticArtifactBuilder` (unchanged), `APPROVED_MEMBERS_ONLY`.

## Stage 6

**Estimate: 0.1**

- Goal: the installed app shows its kept copy instead of the wait page.
- Dependencies: Stage 2's header.
- Expected changes: `networkFirstNavigation()` treats a marked wait answer like a network failure: kept copy, else the offline reader, else the wait page itself.
- Verification approach: the service worker's existing test harness, if one covers navigation; otherwise a Playwright run against a local rebuild with the app installed.
- Estimate details: driver: test harness; uncertainty: Safari's installed-app behavior.
- Risks or open questions: none beyond the uncertainty.
- Canonical components/API contracts touched: `public/service_worker.js` `networkFirstNavigation()`, `keepable()` (unchanged).

## Stage 7

**Estimate: 0.2**

- Goal: acceptance replay, previews and docs.
- Dependencies: Stages 1–6.
- Expected changes: the four previews show the saved page when one exists, else render live through the same template, so they can be checked right after deploy. Concept entries updated. Checklist items for cycle 3 checked where locally proven.
- Verification approach: local schema bump signed in: progress advances between reloads, meme shows, saved copy opens, page returns to the live site. Playwright screenshots of the four previews at 375 px (iPhone SE) in Gloss, with and without JavaScript, no horizontal scroll. Smoke set plus touched tests only. Final diff review.
- Estimate details: driver: the replay; uncertainty: low.
- Risks or open questions: production evidence waits for a real deploy; recorded as pending, not passed.
- Canonical components/API contracts touched: `WAIT_PREVIEWS`, concept inventory.

## Study checkpoint

2026-12-07 — Step 3 handoff, scope v1 (Option C), R1/P2. Projected total **0.85** (from 0.8): the plan adds the image spike, the render-route reuse and the installed-app replay. Stage estimates are not additive. Single exposed Claude rater.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
