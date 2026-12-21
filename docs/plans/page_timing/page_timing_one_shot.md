Cycle: page_timing; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `v3/page_timing` in `railspike-effort` (R1, P2); ledger [effort_ledger/page_timing.md](../effort_ledger/page_timing.md)
Extended estimates: disabled
**Cycle estimate: 0.45**
Feedback: related to PF-20261111-B26 (First visits are slow); this cycle measures, it does not fix.
Status: complete on `main` and deployed to zenmemes.com (`b2d6e1f`); measurement recorded below; maintainer acceptance pending.

# Page timing and rebuild log (one-shot)

Storage changes: none to the read model. Adds two append-only log files under `state/` (outside the read model, kept across rebuilds).

## Original request

Ilya, 2026-12-20: opening zenmemes.com and tapping the default navbar buttons on his phone is slow, and we want to find out why. Server-Timing should cover page loads, not only write endpoints. "A model rebuild should not run in daily operation, so we should log why when it happens." "Let's make a one-shot plan with a checklist and review it before implementation."

## Authorization

2026-12-20 ~18:42 EST, Ilya in chat: approved the plan with the two proposed defaults (1 s slow-page cutoff; rebuild log always on, no flag) and approved committing straight to `main` instead of a feature branch and PR, then deploying zenmemes.com with the `claude` key and measuring. He brought prod up to `main` before this cycle started. This overrides the one-shot feature-branch rule and AGENTS.md's PR flow for this cycle only. Exclusions: no speed fixes in this cycle (measure first), no changes to how or when rebuilds run, no read-model schema change.

## What we know going in

- Server-Timing is sent only by write/API endpoints (`RouteServices::serverTimingHeaders()`, used by the post, tag, compose, approval and account-key controllers). Page loads (`/`, `/threads/`, `/recent/`, `/messages/`) send none.
- Measured from Claude's workspace, not signed in: the homepage took 26–34 s to first byte (connection setup about 0.3 s). Its headers (`Cache-Control: public, no-cache, must-revalidate`, no ETag) match the high-traffic path in `FrontController::handleRequest()` → `HighTrafficCache::generate()`, not `RouteServices::sendHtml()`. So timing has to cover both paths.
- `HighTrafficCache::generate()` already reports named phases through `progress()` (page lock, generator slot, render, publish). We can time those same phases.
- `Application::ensureReadModel()` works out a detailed reason (`missing_database`, `metadata_unreadable`, `repository_root_mismatch`, `schema_identity_mismatch`, `stale_marker`, `repository_head_mismatch`). Most of it is lost: queued work keeps only `read_model_stale` / schema recovery, the stale marker file is overwritten then deleted, and metadata keeps only the latest `rebuild_reason`.
- With no fresh worker heartbeat, a page request rebuilds the read model itself (`rebuildReadModelInRequest()`). That alone could explain a 30 s page.

## Outcome

1. Every PHP-served page response (both the normal and the high-traffic path) carries a `Server-Timing` header that breaks the time down into named steps plus `total`.
2. Slow page responses are appended to a log we can read from the phone.
3. Every read-model rebuild, whatever starts it, is appended to a rebuild log with the full reason. A rebuild not caused by a deploy lights the existing cockpit Rebuild module.
4. With the π layer on, a small line on each page shows that page's timings and whether it came from the network or the device.

## Approach

**Request timer.** New `ForumRewrite\Support\RequestTiming`: a request-scoped stopwatch. It starts at the top of `public/index.php` (using `$_SERVER['REQUEST_TIME_FLOAT']` as well, so time spent before PHP ran shows as `before_php`), with `mark(name)` / `measure(name, fn)` helpers. Names are lowercase snake case so the existing header formatter accepts them.

Steps to measure (first pass, refined while implementing):
- FrontController: `flags`, `high_traffic_check`, `high_traffic_lock`, `high_traffic_render`, `high_traffic_publish`, `static_or_snapshot`.
- Application: `sessions` (`openViewerSessions()`), `read_model_check` (`ensureReadModel()`), `rebuild_in_request` (when it happens), `render`.
- Always: `before_php`, `total`.

**Header.** `RouteServices::sendHtml()` and the high-traffic echo path add the header from `RequestTiming`, reusing `serverTimingHeaders()`. Pages are rendered to a string before sending, so no output buffering is needed. If headers were already sent, skip quietly.

**Flag.** New `FORUM_PAGE_TIMING_ENABLED` in `FeatureFlagRegistry` (on for zenmemes.com). It controls the page header, the slow-page log and the readout. Write endpoints keep their existing header regardless.

**Slow-page log.** `state/timing/slow_pages.jsonl`: one line per page response with `total` ≥ 1000 ms: time, path (no query string), steps, high-traffic or normal, signed in or not (no username). Size cap (about 1 MB); when reached, keep the newer half.

**Rebuild log.** New `ForumRewrite\ReadModel\RebuildLog` writing `state/read_model/rebuilds.jsonl` (same cap). Entries:
- `requested`: written by `ensureReadModel()` before queuing or rebuilding in the request: detailed reason, the stale marker's contents (reason, commit, message) read before anything clears it, request path, whether a worker was available, and what was chosen (queued, in-request, update page).
- `started` / `finished` / `failed`: written by the builders that actually rebuild (`ReadModelCandidateBuilder::build()`, `ReadModelBuilder::rebuild()`), with their `rebuildReason` (`write_refresh`, `manual`, deploy prebuild and so on), where it ran (page request, worker, CLI, deploy), and the duration.
- Queued work carries the detailed reason through to the worker, so the worker's entry still says why.

**Where to read it.**
- `/tools/codebase/`: two short tables, "Recent rebuilds" (last 20) and "Slow page loads" (last 20), plus the same in its `format=text` output.
- Cockpit Rebuild module: Caution when a rebuild in the last 24 hours was not caused by a deploy or prebuild. The detail names the reason.

**On-page readout.** A small script reads `performance.getEntriesByType('navigation')[0].serverTiming`, plus `transferSize` / service-worker use, and shows one line like `total 412 ms · read_model_check 380 · network`. It appears only when the π advanced layer is on. A page served from the device says `device` and shows no server steps.

## Reuse decisions

- Reuse `RouteServices::serverTimingHeaders()` for formatting, not a second formatter.
- Reuse `HighTrafficCache::progress()` points as the high-traffic step boundaries.
- Reuse the cockpit `rebuild` module and `/tools/codebase/`; no new Tools page.
- Reuse the π layer for showing the readout.
- Reuse the existing `metadata.rebuild_reason` and stale marker; the log adds history, it doesn't replace them.

## Risks

- Timing calls on hot paths add overhead. Keep it to `hrtime()` and an array; write the log only for slow responses and rebuilds.
- Log writes on shared hosting: append with `LOCK_EX`; never let a failed log write break a page (catch and `error_log`).
- Step names reveal some internals. That's why this is behind a flag; nothing personal goes in the header or logs.
- iPhone Safari support for `serverTiming` in the Navigation Timing API: if it's missing, the readout falls back to `total` measured in the browser and says so.

## Completion conditions

- Signed-in and anonymous loads of `/`, `/threads/`, `/recent/` and `/messages/` return `Server-Timing` with `total` and the steps that ran, on both the high-traffic and normal paths, when the flag is on; none when it's off.
- A forced stale marker produces a `requested` entry with the marker's reason and message, then `started`/`finished` entries; the cockpit shows Caution; `/tools/codebase/` lists it.
- A deploy prebuild is logged but doesn't light Caution.
- With π on, the readout shows on a page load and says `device` for a service-worker page.

## Concepts touched

Read model (used unchanged; adds a rebuild history). Feature flags (adds one). Operator cockpit (Rebuild module changed). Layered interface / π (used unchanged). High-traffic mode (instrumented, behavior unchanged).

## Verification and recovery plan

- New tests: `RequestTiming` header output; flag off sends no page header; `RebuildLog` entries for in-request, queued and builder paths, including stale marker contents; log cap; cockpit Caution rule.
- Extend `tests/ApplicationServerTimingTest.php` for a page GET.
- Smoke set plus tests for what changed (not the full suite). Fix any failing test we touch, including ones already failing on main.
- After deploy: load the four pages on the phone with π on and read the numbers; check `/tools/codebase/`.

## Checklist

- [x] Ilya approves this plan (2026-12-20)
- [x] Commit this plan to `main` (planning commit `9365db8`; direct to main by approval)
- [x] `RequestTiming` stopwatch + `php_startup` and `total` (renamed from `before_php`; see history)
- [x] `FORUM_PAGE_TIMING_ENABLED` flag (default on, operator can turn off)
- [x] Header on application pages
- [x] Header on the high-traffic path, with its phases
- [x] Step marks: flags, sessions, read-model check, in-request rebuild (render is the remainder of `total`)
- [x] Slow-page log with size cap
- [x] `RebuildLog`: `requested` entries from `ensureReadModel()`, with stale marker contents
- [x] Detailed reason recorded at the request (not carried through the queue; see history)
- [x] `started` / `finished` / `failed` entries from `ReadModelBuilder` (every full build, candidate or live), with where they ran and duration
- [x] `/tools/codebase/` cards (HTML) and `rebuild_log=` lines in `/api/read_model_status`
- [x] Cockpit Rebuild module: Caution for unplanned rebuilds in the last 24 h
- [x] π-layer readout script
- [x] Tests (above), smoke set, fix any failing tests we touch
- [x] Update this record: changes, verification, limits
- [x] Completion commit to `main` (`42102d9`, then `bd5fc4c`, `8de99b8`, `b2d6e1f`)
- [x] Deploy zenmemes.com (`quill.py deploy now`), last at `b2d6e1f`
- [x] Measure the nav pages on prod; record results here

## Noticed, not in this cycle

- The homepage response has two conflicting `Cache-Control` headers (`public, no-cache, must-revalidate` and `max-age=600`, probably from `.htaccess`).
- The homepage loads 48 scripts, 47 without `defer`/`async`.

## Outcome

- 2026-12-20 23:59Z: deployed `42102d9` to zenmemes.com with the `claude` key (`quill.py deploy now --expect`).
- First measurement from Claude's workspace (through its proxy, not signed in), one request each:
  - `/` and `/threads/`: no Server-Timing, about 0.6 s to first byte. Apache serves these from the high-traffic static files without PHP.
  - `/recent/`: total 2627 ms, `read_model_check` 441 ms; a second load total 5331 ms, `read_model_check` 1048 ms.
  - `/tags/`: total 3738 ms, `read_model_check` 1065 ms. `/calendar/`: total 2276 ms, `read_model_check` 845 ms.
  - `/api/read_model_status`: ready, no stale marker, no rebuild logged since the deploy, worker fresh. So the time is not rebuilds; `read_model_check` is slow on its own and most of `total` is after it.
- Refinement (same cycle, plan said the step list would be refined while implementing): `read_model_check` split into `rm_metadata`, `rm_schema`, `rm_head`, `rm_attribution`, and a `template` step around page template rendering, so the next measurement says which part is slow.
- 2026-12-21 ~00:10Z, deployed `8de99b8` (the split). Three rounds over `/recent/`, `/tags/`, `/calendar/`, `/gallery/`, `/threads/`:
  - `rm_metadata` 0.5–2.7 s on every application page; `rm_schema`, `rm_head`, `rm_attribution` near zero.
  - `template` 0.6–6.0 s; what's left of `total` after these (route data queries) about 0.5–1.3 s.
  - `/threads/` once missed the high-traffic copy: `ht_render` 16.2 s, `ht_publish` 1.1 s, total 18.2 s. The next loads were Apache static files again, about 0.6 s.
- Second refinement, deployed `b2d6e1f`: `rm_metadata` split into `db_open` and `fastmod_tags` (`FastmodMetaRead::forApplication()`, which reads every scored post's derived tags and builds a temp table and view on each new read-model connection). Result: `db_open` 0.1–28 ms, `fastmod_tags` 0.6–1.6 s. So the read-model check's time is almost all Fastmod tag decoration.
- Tools -> System status on prod lists slow pages with their steps; Recent rebuilds shows none since the deploy, and `/api/read_model_status` reports ready with no stale marker. No rebuild was involved in any slow load measured.
- Unknown concurrent traffic: `/forte` loads with no cookies took 4.7–16.7 s in the slow-page list during the same minutes, and one `/gallery/` load showed `flags` 516 ms and `php_startup` 29 ms, so the host was busy at times. Numbers vary a lot between loads.

What this points to (not done in this cycle, which measures only):
1. Fastmod derived tags cost 0.6–1.6 s on every page. Caching the decorated labels, or computing them when scores change rather than per request, would remove most of the read-model check.
2. Template rendering is the largest single step (0.5–7 s); a finer split inside it would say which part.
3. A high-traffic cache miss costs about 18 s (isolated renderer). Whoever loads `/` or `/threads/` after the copy goes stale waits for it; this matches the 26–34 s homepage seen before this cycle.
4. From the phone, the π readout's `outside PHP` shows what the host and network add on top.

## Verification (local)

- New `tests/PageTimingTest.php` (10 tests): header with steps and total; HTML only, own header kept, off until the flag; shared formatter; slow log written only past 1 s, path without query; BlockLog cap; requested de-duplication; unplanned rule and 24 h window on the cockpit; builder start/finish entries; a stale page request logs the marker's reason, commit and message before the in-request rebuild clears it; flag default on and operator-changeable.
- `./v3 test --smoke` plus PageTimingTest, ApplicationServerTimingTest, OperatorCockpitTest, FeatureFlagEvaluatorTest, AutomaticReadModelRebuildTest, FastNavigationLayoutTest, ForteActivityReadModelRecoveryTest, HighTraffic{Automation,PostRefresh,Publication}Test, HighTrafficTest, ReadModelBuilderTimingTest, ReadModelRebuildTaskHandlerTest, TemplateRendererMediaEmbedsScriptTest, BackupFeatureFlagTest, LocalAppSmokeTest, SitePackTest, WriteApiSmokeTest, PrivateAccessConfirmationTest: 856 run. Failures were my test's environment leak (fixed), the pre-existing date failure (fixed), and `StatusCommandTest` warning about the uncommitted `public/index.php` edit (passes on a clean tree; rechecked after commit). Full suite not run.
- Local server (`php -S` with `public/router.php`): `/`, `/threads/`, `/recent/`, `/tools/codebase/` return `Server-Timing`; the first request on a fresh install logged `requested missing_database in_request`, then `started`/`finished`; Recent rebuilds and `rebuild_log=` lines show them.
- Browser (Chrome, 390 px, layered interface on): no line before the π; π on shows "Page timing: first byte 95 ms (network) · server 94 ms (...) · outside PHP 1 ms · ready 285 ms"; π off hides it.

Starting revision: v3 main at 9ae8f2a (2026-12-20; prod brought up to main by Ilya). Plan first drafted at f7421e1.
Planning commit: `9365db8` on `main` (pushed 2026-12-20, before any implementation edit).

Dated execution history:
- 2026-12-20: plan written for review.
- 2026-12-20: approved with defaults; direct-to-main and deploy approved (see Authorization).
- 2026-12-20, implementation decisions (corrections to the plan's approach, same outcome):
  - One hook instead of per-path edits: `RequestTiming` registers a `header_register_callback()` in `public/index.php`, so every PHP-served HTML response gets the header (application, high-traffic, baked static pages, wait pages). A response that already has `Server-Timing` (the write endpoints) keeps its own. Only `text/html` responses get it.
  - `before_php` became `php_startup`: PHP's `REQUEST_TIME_FLOAT` starts when PHP receives the request, so queueing at the host before PHP can't be seen from PHP. Measuring it would need an Apache `RequestHeader` in `public/.htaccess`, which the server keeps a local edit to (high-traffic block) and which deploys stash and re-apply, so it was left alone. The π readout shows it from the browser instead: `outside PHP` = time to first byte minus `total`.
  - No separate `render` step: rendering and routing are what `total` leaves after the listed steps (steps can nest, e.g. `rebuild_in_request` inside `read_model_check`).
  - Logs use the project's `Key: value` block format (AGENTS.md: no new JSON), not JSON lines: `state/logs/slow_pages.txt` and `read_model_rebuilds.txt` beside the live database (where the stale marker lives). The block format/parse code moved from `Cockpit\StatusHistory` into `Support\BlockLog`, which StatusHistory now calls; append keeps the newer half past 1 MB.
  - The detailed reason is recorded in the `requested` entry rather than carried through the task queue: the queue's reason strings are its de-duplication keys (`read_model_stale`, `read_model_schema`, `deploy_prebuild`), and changing them would change queue behavior. The worker's `started`/`finished` entries follow in time order.
  - Repeated `requested` entries with the same reason, marker and choice are written once per 10 minutes, since every page asks again until the rebuild finishes.
  - Unplanned (lights Caution for 24 h): any `requested` reason except `schema_identity_mismatch` (follows a schema deploy), and builder reason `write_refresh` (a write's small update fell back to a full rebuild).
  - π readout: `forum:pi-change` from `dialog_pi.js` adds one `.layer-advanced` line to the dialog whose π turned on, so the existing CSS hides it with the π. Shows only where the layered interface flag puts a π.
- 2026-12-20, pre-existing failure fixed (preference: fix tests failing on the base commit): `AutomaticReadModelRebuildTest::testFailedRebuildTriesAgainAfterTheDelayAtMostThreeTimesADay` failed on `9ae8f2a` too. It compared the next retry's date with today's UTC date, so it failed in the last 15 minutes before midnight UTC. Now it checks the time is within the retry delay.

## Study history

- 2026-12-21 UTC closeout: retrospective scope assessment **0.50** (two measurement-driven refinements added steps, same outcome). Planned 1 implementation pass; delivered 1 plus 2 refinement commits and 1 test-robustness fix. Corrections: `before_php` renamed `php_startup`; queue reason not changed; no `render` step but a `template` step. No new requests. Maintainer comfortable-fit judgment and acceptance pending.
- 2026-12-20 UTC intake (late, at approval): **0.45** projected whole-cycle total, scope v1, R1/P2. Exposure: the rater (Claude, single rater) had already inspected `Application::ensureReadModel()`, `RouteServices`, `FrontController` and `HighTrafficCache` while writing the plan, so this is not a blind intake. Scope: request timer, header on two response paths, flag, two logs, codebase tables, cockpit rule, π readout, tests, deploy and measurement.

Commit/merge/publication status: committed directly to `main` (approved): `9365db8` plan, `42102d9` implementation, `bd5fc4c` and `b2d6e1f` timing refinements, `8de99b8` test fix; this record update follows. Deployed to zenmemes.com at `b2d6e1f`. Not published elsewhere.

Final review: diff checked for duplicated formatting (one Server-Timing formatter, one block-log format), file scope (no `.htaccess`, no read-model schema, no queue changes), and the touched concepts (read model, feature flags, cockpit, layered interface, high-traffic mode). No unresolved findings.

Attribution: Claude (claude-opus-5-5), 2026-12-20 UTC.
