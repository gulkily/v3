# Rebuilds after a schema bump: checklist

Epic, started 2026-12-06. Each section is one Railspike cycle or one-shot, in order. Follows [read_model_rebuild_checklist.md](read_model_rebuild_checklist.md) and [rebuild_triggers_checklist.md](rebuild_triggers_checklist.md).

Storage changes: none to the read model. Cycle 1 may add a column to the task-queue database (not the read model); that cycle's Step 3 names it.

## Original request

"site rebuilds after a schema bump take a long time, sometimes never finish, and also the page looks very plain and unfinished. let's work on a plan to address all of these" (Ilya, 2026-12-06)

## Decisions (Ilya, 2026-12-06)

- Schema deploys use prebuild (cycle 3): Deploy now returns fast, the site stays up, and the new code goes live on its own once its data is built.
- Order: cycles 1, 2, 3 as written.
- Wait page: top Zen meme with a time-left estimate, plus an option to use what still works.

## What the code does today (main at `6c15b8a0d`)

1. A deploy that changes the read-model schema fast-forwards the code, then `check-read-model` queues `rebuild_read_model`. From that moment the new code cannot read the old database, so every page throws `ReadModelUnavailable` and shows "Back in a moment" until a full rebuild from Git history finishes. **The site is dark for the whole rebuild**, however long it takes.
2. With no fresh cron heartbeat, `AutomaticReadModelRebuild::request()` starts one detached worker (`nohup php scripts/task_queue.php run --limit=1 > /dev/null 2>&1 &`).
3. **Only one launch is ever allowed per task.** `automatic_recovery_launches` is unique on (reason, task_id). If that worker dies (host process killer, memory limit, a FastCGI parent being recycled), the task stays `running`, the launch row stays `launched`, and every later visitor gets `'rebuilding'` back without anything running. `recoverAbandonedRunning()` (900 s) only runs inside a worker, and none starts again unless cron is running. This is the likely "never finishes".
4. **Nothing records why.** The worker's output goes to `/dev/null`, and the rebuild records no progress events (`recordTaskProgress` is used by push, sweep and agent-reply tasks, not rebuilds), although `ReadModelBuilder` already reports phases and counts to the CLI. Slow and stuck look identical, to visitors and to the operator.
5. **The wait page** (`FrontController::renderWaitPage`) is a hand-built string: `site.css` only, no theme (so not Gloss), no nav, one heading, one sentence and a looping bar. It says nothing about what's happening, how far along it is, or what still works.

Item 3 is from reading the code, not from a log on zenmemes.com; cycle 1 starts by confirming it there.

## 1. `rebuild_liveness`: a rebuild always finishes or says why it didn't

- [ ] Confirm on zenmemes.com: task-queue rows for the last schema-bump rebuild (task status, launch status, claimed_at, attempts)
- [ ] The rebuild reports progress to its task (phase and counts from the builder's existing reporter, throttled to a few writes per second at most); this doubles as the worker's heartbeat
- [ ] A launch counts as dead when its task has no heartbeat for a set time (around 60 s); the next page request requeues the task and starts a new worker, up to a small cap (3)
- [ ] The detached worker writes to a log file in the task-queue directory instead of `/dev/null`; the last lines are shown under "Details" on the Deploy page and the wait page (operators only)
- [ ] When the cap is reached, the wait page says the rebuild failed (not "Back in a moment"), and Tools / Deploy shows a "Retry rebuild" button (uses `resetAutomaticRecovery`)
- [ ] Each finished rebuild records its total time and phase times, shown on the Deploy page next to the deploy that caused it, so "takes a long time" has numbers

## 2. `wait_page_design`: a finished-looking wait page

- [ ] Renders in the site's active default theme (Gloss on zenmemes.com), with the site header; plain `site.css` stays as the no-theme fallback
- [ ] Says what is happening in plain words ("The site got an update and is re-reading its history"), with live progress from cycle 1 ("Posts: 12,400 of 30,000"), when it started, and a rough time left once there is a previous rebuild to compare with
- [ ] Offers an option to use what still works: the offline web app keeps its cached copy, Platform Docs are served from the static release, and anything else that doesn't need the read model
- [ ] The current top Zen meme, saved as a static file at the end of each rebuild so the wait page needs no database, shown with the time-left estimate
- [ ] Distinct states: updating, failed (with Retry for operators), maintenance; simple message with expandable details (PR #450 principle)
- [ ] Works without JavaScript (meta refresh stays) and on an iPhone SE; checked at `/preview/site-update`, `/preview/maintenance`, `/preview/busy`

## 3. `deploy_prebuild`: no dark site for a schema bump

The main fix for "takes a long time": the rebuild still takes as long, but nobody waits on it.

- [ ] Before switching code, Deploy compares the read-model schema identity of HEAD and the incoming commit
- [ ] When they differ, Deploy checks out the incoming commit into a separate worktree and builds a candidate read model with the new code, in the background, while the old code keeps serving the old database
- [ ] When the candidate is ready: fast-forward, catch the candidate up on posts written meanwhile (incremental update, or a short rebuild if that fails), swap it in
- [ ] The Deploy page and header prompt show "Preparing update: rebuilding site data" with the progress from cycle 1; the switch happens on its own when ready
- [ ] Rollback across a schema change uses the same path
- [ ] The current path (switch, then rebuild with the wait page) stays as the fallback when the worktree or prebuild can't run, behind a feature flag

## 4. Later, only if rebuilds are still too slow

- [ ] Profile the slowest phases on a copy of zenmemes.com using cycle 1's timings, and fix the top one or two (the [rebuild_thread_label_stall](rebuild_thread_label_stall/) cycle cut label indexing from ~8 s to ~0.15 s this way)
- [ ] Not planned: per-change ALTER migrations instead of a full rebuild. It would make schema changes cheaper, which works against the bar set in [schema_change_visibility](schema_change_visibility/schema_change_visibility_one_shot.md).
