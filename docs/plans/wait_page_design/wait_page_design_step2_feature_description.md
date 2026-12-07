> **Feature plan:** [Step 1](./wait_page_design_step1_solution_assessment.md) · [Step 2](./wait_page_design_step2_feature_description.md) · [Step 3](./wait_page_design_step3_development_plan.md) · [Step 4](./wait_page_design_step4_implementation_summary.md)

Debug mode: enabled (project marker)

Effort study: `railspike-effort` / `v3/wait_page_design`; host ledger [wait_page_design.md](../effort_ledger/wait_page_design.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.8**

Epic: cycle 3 of the [schema rebuild checklist](../schema_rebuild_checklist.md). Approved direction: Step 1 Option C (`752ae5379`); checklist updated in `1b39b1a40`. Branch `feat/wait-page-design` from `main` at `905350355`.

# Step 2: Feature Description — Wait page design

## Problem

During a rebuild, signed-in members and the installed app get a plain page in `site.css` with one sentence and a looping bar. It doesn't look like the site, says nothing about progress or time left, and hides pages that would still work.

## Concepts touched

- [Busy page](../../concepts/busy_page.md): changed. One themed page for busy, updating, failed and maintenance, with live progress and time left.
- [Zen strip](../../concepts/zen_strip.md): changed. The featured meme is also saved as a file at the end of each rebuild.
- [Static publication](../../concepts/static_publication.md): changed. A signed-in reader can choose to browse the saved release during an update.
- [Internal task queue](../../concepts/internal_task_queue.md): read only. Its progress lines and finished rebuild times feed the page.
- [Page theme](../../concepts/page_theme.md): reused. The saved page picks the reader's theme before paint like any page.
- Proposed addition to the busy page entry: *saved wait page*, the wait page rendered at the end of a rebuild and filled in at request time.

## User stories

- As a signed-in member, I want the wait page to look like the site so that the update feels planned, not broken.
- As a member, I want to see what is happening, how far along it is and roughly how long is left so that I can decide whether to wait.
- As a member, I want to keep reading the site while it updates so that an update doesn't lock me out.
- As a visitor, I want the top Zen meme while I wait.
- As the operator, I want a failed update to say why and when it retries, with copyable details.

## Core requirements

- The page uses the real site header and the reader's theme (Gloss by default on zenmemes.com). It never reads the read model while the read model is unavailable.
- It names the state in plain words. While updating, it shows the current step and count, when it started, and time left once a previous rebuild's total time exists.
- It shows the top Zen meme saved at the end of the last rebuild, beside the time left. No saved meme: no meme module.
- "Read the saved copy" lets a signed-in reader browse the saved public pages until the update ends. Members-only boards don't offer it. Platform Docs are linked. The installed app shows its kept copy or offline reader instead of the wait page.
- Failed keeps its reason, next automatic try and closed, copyable Details. The page reloads itself with JavaScript and with a meta refresh without it. With no saved page, the hand-built page is shown, improved with the same words and progress.

## Delivery scope

- Work type: application change.
- Storage changes: none. No read-model table, column or index; task-queue database unchanged. Two plain files beside the read model: the saved page and the saved meme. The meme's image may need a copied file if `/images/` doesn't answer during a rebuild.
- Out of scope: prebuild (cycle 4); faster rebuilds (cycle 5); write access during an update; the API's JSON busy answers.

## Completion boundary

- Normal entry: a signed-in reader opens any page while a schema-bump rebuild runs, a rebuild fails, or the read model is busy.
- End-to-end outcome: the themed page with progress, time left and meme; "Read the saved copy" opens the board; the page reloads into the live site when the rebuild ends.
- Recovery: no saved page or meme falls back to the hand-built page; a missing previous rebuild hides time left; a broken saved page is ignored, not shown.
- Release: merged and deployed to zenmemes.com; `/preview/site-update`, `/preview/rebuild-failed`, `/preview/maintenance` and `/preview/busy` checked there on an iPhone SE and without JavaScript.

## Known user and environment

Ilya on zenmemes.com (DreamHost, PHP as FastCGI), signed in, on an iPhone SE, in Safari and the installed app. Next action unaided: wait, or tap "Read the saved copy". He verifies on the four previews, which render without a rebuild, and on the next real schema-bump deploy. Evidence: screenshots of the previews at iPhone SE width in Gloss, and the page during that deploy. The installed app's fallback is checked locally if no real deploy comes during the cycle.

## Risks

- **The saved page is from older code.** After a schema bump, its markup and asset links come from the previous release. Impact: a missing stylesheet. Earliest check: Step 3 replays a deploy with changed CSS. Mitigation: the existing redirect for stale asset links; discard a saved page whose release is too old.
- **Saved-copy browsing shows a signed-in reader a signed-out page.** Impact: confusion, or a write attempt that fails. Earliest check: Step 3 lists which pages the release holds. Mitigation: a banner on each saved page saying it's a saved copy, with Back to the wait page; pages outside the release return to the wait page.
- **The meme's image doesn't load during a rebuild.** Earliest check: request `/images/` during a local rebuild before building the module. Mitigation: copy that one image beside the saved meme.
- **Time left misleads.** A resumed or page-sliced rebuild runs slower than the last one. Mitigation: show "about" and a range, and hide it once elapsed time passes the estimate.

## Shared component inventory

- `src/ForumRewrite/Host/FrontController.php` `renderWaitPage()`, `renderReadModelRecovery()`, `renderBusyError()`, `WAIT_PREVIEWS`: extended; the hand-built page stays as the fallback.
- `templates/layout.php` and `TemplateRenderer::renderPageTemplate()`: reused to render the saved page; no second header.
- `SharedRenderWorker` (tour and high-traffic renders): reused pattern for a signed-out render after a rebuild.
- `ReadModelRebuildTaskHandler` (offline snapshot enqueue after a rebuild): the hook where the page and meme are saved.
- `ZenStrip::load()` and `partials/zen_strip.php`: reused for the meme.
- `SqliteTaskQueueStore` progress lines and the Deploy page's finished-rebuild times (`DeployController`): reused for progress and time left.
- `resolveStaticArtifactPath()`: extended so a reader who chose the saved copy is answered from the release.
- `public/service_worker.js` `networkFirstNavigation()`: extended so a wait-page 503 falls back like a network failure.

## User flow

1. Ilya taps Deploy now; the commit changes the schema.
2. He opens the board on his phone and gets the Gloss wait page: "The site got an update and is re-reading its history", Posts 12,400 of 30,000, about 3 minutes left, and the top Zen meme.
3. He taps "Read the saved copy" and reads threads from the saved release.
4. He returns, and the page reloads into the live site once the rebuild ends.

## Success criteria

- All four previews show the header in Gloss, correct copy per state, and no horizontal scroll at 375 px wide, with and without JavaScript.
- During a local schema rebuild, the page shows a step and count that advance between reloads, and makes no read-model query (test).
- Time left appears only when a previous rebuild's time exists.
- "Read the saved copy" opens the board and a thread for a signed-in reader; members-only boards don't offer it (test).
- The installed app shows its kept copy instead of the 503.

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Study checkpoint

2026-12-07 — Step 2 handoff, scope v1 (Option C), R1/P2. Projected total **0.8** reaffirmed; no scope change since Step 1. Single exposed Claude rater.
