Cycle: page_timing; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `v3/page_timing` in `railspike-effort` (R1, P2); ledger [effort_ledger/page_timing.md](../effort_ledger/page_timing.md)
Extended estimates: disabled
**Cycle estimate: 0.45**
Feedback: related to PF-20261111-B26 (First visits are slow); this cycle measures, it does not fix.
Status: approved; implementing on `main`; next permitted action: implement, verify, commit to `main`, deploy zenmemes.com, measure.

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
- [ ] Commit this plan to `main` (planning commit; direct to main by approval)
- [ ] `RequestTiming` stopwatch + `before_php` and `total`
- [ ] `FORUM_PAGE_TIMING_ENABLED` flag
- [ ] Header on `RouteServices::sendHtml()` pages
- [ ] Header on the high-traffic path, with its phases
- [ ] Step marks: flags, sessions, read-model check, in-request rebuild, render
- [ ] Slow-page log with size cap
- [ ] `RebuildLog`: `requested` entries from `ensureReadModel()`, with stale marker contents
- [ ] Detailed reason carried through queued rebuilds to the worker
- [ ] `started` / `finished` / `failed` entries from both builders, with where they ran and duration
- [ ] `/tools/codebase/` tables (HTML and text)
- [ ] Cockpit Rebuild module: Caution for non-deploy rebuilds in the last 24 h
- [ ] π-layer readout script
- [ ] Tests (above), smoke set, fix any failing tests we touch
- [ ] Update this record: changes, verification, limits
- [ ] Completion commit to `main`
- [ ] Deploy zenmemes.com (`quill.py deploy now`)
- [ ] Measure the nav pages on prod; record results here

## Noticed, not in this cycle

- The homepage response has two conflicting `Cache-Control` headers (`public, no-cache, must-revalidate` and `max-age=600`, probably from `.htaccess`).
- The homepage loads 48 scripts, 47 without `defer`/`async`.

Starting revision: v3 main at 9ae8f2a (2026-12-20; prod brought up to main by Ilya). Plan first drafted at f7421e1.
Planning commit: pending (after approval).

Dated execution history:
- 2026-12-20: plan written for review.
- 2026-12-20: approved with defaults; direct-to-main and deploy approved (see Authorization).

## Study history

- 2026-12-20 UTC intake (late, at approval): **0.45** projected whole-cycle total, scope v1, R1/P2. Exposure: the rater (Claude, single rater) had already inspected `Application::ensureReadModel()`, `RouteServices`, `FrontController` and `HighTrafficCache` while writing the plan, so this is not a blind intake. Scope: request timer, header on two response paths, flag, two logs, codebase tables, cockpit rule, π readout, tests, deploy and measurement.

Attribution: Claude (claude-opus-5-5), 2026-12-20 UTC.
