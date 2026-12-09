# Rebuilds after a schema bump: checklist

Epic, started 2026-12-06. Each section is one Railspike cycle or one-shot, in order (six since `deploy_prebuild` split into 4 and 4b). Follows [read_model_rebuild_checklist.md](read_model_rebuild_checklist.md) and [rebuild_triggers_checklist.md](rebuild_triggers_checklist.md).

Storage changes: none to the read model. Cycle 1 may add a column to the task-queue database (not the read model); that cycle's Step 3 names it.

## Original request

"site rebuilds after a schema bump take a long time, sometimes never finish, and also the page looks very plain and unfinished. let's work on a plan to address all of these" (Ilya, 2026-12-06)

## Decisions (Ilya, 2026-12-06)

- Schema deploys use prebuild (cycle 4): Deploy now returns fast, the site stays up, and the new code goes live on its own once its data is built.
- Order: liveness, wait page, prebuild (chosen before `rebuild_resume` was proposed; it now sits second).
- Wait page: top Zen meme with a time-left estimate, plus an option to use what still works.

## What the code does today (main at `6c15b8a0d`)

1. A deploy that changes the read-model schema fast-forwards the code, then `check-read-model` queues `rebuild_read_model`. From that moment the new code cannot read the old database, so every page throws `ReadModelUnavailable` and shows "Back in a moment" until a full rebuild from Git history finishes. **The site is dark for the whole rebuild**, however long it takes.
2. With no fresh cron heartbeat, `AutomaticReadModelRebuild::request()` starts one detached worker (`nohup php scripts/task_queue.php run --limit=1 > /dev/null 2>&1 &`).
3. **Only one launch is ever allowed per task.** `automatic_recovery_launches` is unique on (reason, task_id). If that worker dies (host process killer, memory limit, a FastCGI parent being recycled), the task stays `running`, the launch row stays `launched`, and every later visitor gets `'rebuilding'` back without anything running. `recoverAbandonedRunning()` (900 s) only runs inside a worker, and none starts again unless cron is running. This is the likely "never finishes".
4. **Nothing records why the worker died.** The worker's own output goes to `/dev/null`. The rebuild does write progress lines to its task (`ReadModelRebuildTaskHandler` → `recordTaskProgress`), but nothing reads them to tell a slow rebuild from a dead one.
5. **A rebuild cannot resume.** `ReadModelBuilder::rebuild()` is one SQLite transaction over every phase, with the corpus (`$posts`, `$profiles`, approval state) held in memory between phases. A failure deletes the candidate file; a killed process leaves an orphan `.candidate-<random>.sqlite3` that nothing reuses or cleans up. Every restart begins from zero, so a host that kills long or memory-heavy processes can kill every attempt at the same point.
6. **New posts during the build restart it.** If HEAD moves while the candidate builds, it fails validation and is built again from scratch (twice), then a third time under the write lock, which blocks every write for a whole rebuild.
7. **The wait page** (`FrontController::renderWaitPage`) is a hand-built string: `site.css` only, no theme (so not Gloss), no nav, one heading, one sentence and a looping bar. It says nothing about what's happening, how far along it is, or what still works.

Item 3 is from reading the code, not from a log on zenmemes.com; cycle 1 starts by confirming it there.

## 1. `rebuild_liveness`: a rebuild always finishes or says why it didn't

[Plans](rebuild_liveness/rebuild_liveness_step4_implementation_summary.md); built 2026-12-06 on `feat/rebuild-liveness`.

- [ ] Confirm on zenmemes.com: task-queue rows for the last schema-bump rebuild (task status, launch status, claimed_at, attempts); pending Ilya's deploy
- [x] The rebuild's existing progress lines double as the worker's heartbeat (add a throttled line inside long phases so a slow phase still beats)
- [x] A launch counts as dead when its task has no heartbeat for 120 s (measured longest gap: 0.6 s of an 8 s rebuild); the next page request requeues the task and starts a new worker, up to 3 attempts
- [x] The detached worker writes to `worker.log` in the task-queue directory instead of `/dev/null`; the last lines are shown under Details on the Deploy page (operators only); the wait page shows the reason and last error, not the log
- [x] When the cap is reached, the wait page says the rebuild failed (not "Back in a moment"). Changed during Step 4: the Deploy page can't open while the read model is unavailable, so instead of a Retry button the rebuild retries on its own after 15 minutes, up to 3 times a day
- [x] The worker releases a dead claim by heartbeat (not after 900 s); the Deploy page shows whether cron runs and the `./v3 cron` line when it doesn't
- [x] A host that can't start a worker at all shows the failed state with that reason
- [x] Each finished rebuild's total time (queued to done) and attempt show on the Deploy page
- [x] Phase times on the Deploy page: built in `rebuild_resume` (Stage 7)

## 2. `rebuild_resume`: a rebuild made of small steps that can resume

Proposed 2026-12-06 after Ilya asked whether the rebuild can be resumed; makes cycle 1's restarts pick up where the last attempt stopped.

[Plans](rebuild_resume/rebuild_resume_step4_implementation_summary.md); Step 1 approved 2026-12-06 (Option C): the HEAD-moved catch-up moved to `deploy_prebuild`. Also carries cycle 1's phase times on the Deploy page. Built 2026-12-06 on `feat/rebuild-resume`.

- [x] The candidate file gets a stable name per (schema identity, starting HEAD) instead of a random one, so a new worker finds the last attempt's file
- [x] Each phase commits on its own and records itself as done in the candidate's metadata; a restart skips finished phases
- [x] Long phases (posts, labels, reactions, activity, commits) commit in batches with a cursor (the sorted source path or commit position), so a restart loses at most one batch (activity evidence too)
- [x] Later phases get what they need on resume from a scratch file beside the candidate, not the tables (decided at Step 3); memory is not bounded by this cycle
- Moved to `deploy_prebuild` (Step 1, Option C): when HEAD moved during the build, finish at the starting HEAD, then apply the commits since. No code applies a commit range today, and web writes are blocked during a schema rebuild, so this cycle keeps today's rebuild-again path
- [x] Each phase's time (including resumed phases) shows on the Deploy page, from the task's existing progress lines
- [x] When no worker can start (from `rebuild_liveness` Option D), page requests advance the rebuild in 5-second slices
- [x] Orphan candidates from other schema identities or older HEADs are deleted at the start of a rebuild
- [x] Test: kill the worker in each phase and in the middle of a batch; the next worker finishes and the result matches an uninterrupted build table for table
- [ ] Confirm on zenmemes.com after a schema-bump deploy: Deploy page phase times and attempts; pending Ilya's deploy

## 3. `wait_page_design`: a finished-looking wait page

[Plans](wait_page_design/wait_page_design_step1_solution_assessment.md); Step 1 approved 2026-12-07 (Option C): the wait page is rendered through the real layout at the end of each rebuild and saved with live slots (state, progress, time left); the hand-built page stays as the fallback. Also: signed-in readers can browse the saved static release during the update (members-only boards excluded).

- [x] Renders in the site's active default theme (Gloss on zenmemes.com), with the site header; plain `site.css` stays as the no-theme fallback
- [x] Says what is happening in plain words ("The site got an update and is re-reading its history"), with live progress from cycle 1 ("Posts: 12,400 of 30,000"), when it started, and a rough time left once there is a previous rebuild to compare with
- [x] Offers an option to use what still works: the offline web app keeps its cached copy, Platform Docs are served from the static release, and anything else that doesn't need the read model
- [x] The current top Zen meme, saved as a static file at the end of each rebuild so the wait page needs no database, shown with the time-left estimate
- [x] Distinct states: updating, failed (built in `rebuild_liveness`: reason, next automatic try), maintenance; simple message with expandable details (PR #450 principle)
- [x] Works without JavaScript (meta refresh stays) and on an iPhone SE; checked at `/preview/site-update`, `/preview/maintenance`, `/preview/busy`
- [x] Built (Step 4, [summary](wait_page_design/wait_page_design_step4_implementation_summary.md)); the items above are proven locally (tests and an iPhone SE-width replay). Also: on public boards `/images/` no longer waits for the read model
- [ ] Production check on zenmemes.com: the four previews on an iPhone SE in Safari and the installed app, then the next real schema-bump deploy (saved page in Gloss, progress advancing, meme, Read the saved copy, back to the live site)

## 4. `deploy_prebuild`: no dark site for a schema bump

The main fix for "takes a long time": the rebuild still takes as long, but nobody waits on it.

[Plans](deploy_prebuild/deploy_prebuild_step1_solution_assessment.md); Step 1 approved 2026-12-09 (Option A): this cycle is 4a. When posts land during the build, the candidate builds again as today; the commit-range catch-up moved to 4b. Option B in one cycle rated 1.4, so it was split rather than squeezed. Built 2026-12-09 on `feat/deploy-prebuild` ([summary](deploy_prebuild/deploy_prebuild_step4_implementation_summary.md)); the separate checkout is a `git archive` export, not a worktree. The local replay found that OPcache runs old and new files side by side for a few seconds after a switch; requests now get the busy page until it catches up.

- [x] Before switching code, Deploy compares the read-model schema identity of HEAD and the incoming commit
- [x] When they differ, Deploy checks out the incoming commit into a separate checkout under `state/` and builds a candidate read model with the new code, in the background, while the old code keeps serving the old database. It runs as a task with cycle 1's liveness and cycle 2's resume
- [x] When the candidate is ready: under the write lock and a switch marker, catch it up (build again when HEAD moved; after two misses, build once under the lock while reads stay up), fast-forward, swap it in. Requests during the marker get the busy page
- [x] The old code's orphan cleanup no longer deletes a prebuild candidate left by a dead worker
- [x] The Deploy page and header prompt show "Preparing update: rebuilding site data" with the progress from cycle 1; the switch happens on its own when ready
- [x] Rollback across a schema change uses the same path; a target older than this cycle (no build command) takes the fallback
- [x] The current path (switch, then rebuild with the wait page) stays as the fallback when the checkout or prebuild can't run, behind a feature flag
- [ ] Confirm on zenmemes.com: a schema-bump deploy keeps the site up, and a post written during the build appears after the switch

## 4b. `deploy_prebuild_catchup`: the switch takes seconds, however busy the site is

Split off from `deploy_prebuild` at its Step 1 (2026-12-09). Owns the HEAD-moved catch-up first moved out of `rebuild_resume` (Option C there).

[Plans](deploy_prebuild_catchup/deploy_prebuild_catchup_step1_solution_assessment.md); Step 1 approved 2026-12-09 (Option B): one diff from the candidate's HEAD to HEAD; each touched post, thread and identity is refreshed once from the files on disk; feature-flag changes replay per commit; `commits` rows are added. Kinds that live writes rebuild for, and history rewrites, build again.

- [x] The catch-up is a new piece that applies a range of commits to a candidate by mapping each commit's files to incremental-updater calls; a file it can't map falls back to building again (built 2026-12-09 on `feat/deploy-prebuild-catchup`: one diff, each touched item refreshed once; [summary](deploy_prebuild_catchup/deploy_prebuild_catchup_step4_implementation_summary.md))
- [x] The prebuild's switch uses it instead of building again, so writes are never held for a whole build (a fallback builds without the lock; only a third round builds under it)
- [x] The queued rebuild's behind-HEAD path uses it too, dropping its build under the write lock (kept only as the last resort after two fallbacks)
- [x] Test: posts, replies, reactions, labels and approvals written during a build all appear after the switch, and the result matches a fresh build table for table (also identity links, flags, subjects, formats; writes at five points of the build). Local replay: 32,000 posts, a reply every 0.2 s, 19 commits caught up, posting paused about 1.5 s at the switch
- [ ] Confirm on zenmemes.com: a schema-bump deploy during active posting switches in seconds

## 5. Later, only if rebuilds are still too slow

- [ ] Profile the slowest phases on a copy of zenmemes.com using cycle 1's timings (each resumed phase is also timed), and fix the top one or two. First candidate from `rebuild_resume`: `LabelOwnership::inactive()`, one silent 6 s call on the copy, which can't be split into slices (the [rebuild_thread_label_stall](rebuild_thread_label_stall/) cycle cut label indexing from ~8 s to ~0.15 s this way)
- [ ] Not planned: per-change ALTER migrations instead of a full rebuild. It would make schema changes cheaper, which works against the bar set in [schema_change_visibility](schema_change_visibility/schema_change_visibility_one_shot.md).
