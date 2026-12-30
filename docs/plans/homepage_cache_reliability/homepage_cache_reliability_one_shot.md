Cycle: v3/homepage_cache_reliability · one-shot · [plans](../README.md) · [page serving epic](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/homepage_cache_reliability.md)
Extended estimates: enabled

**Cycle estimate: unavailable until the intermittent miss's cause is known**

Storage changes: none
Status: naming and bounded homepage prewarming implemented locally; withdrawal review and runtime verification pending.
Branch: perf/homepage-cache-reliability from f9079c1352c469413c0208df911bf966e193cac8
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt)
Planning commit: d5d988e

# Reliable Static Page Serving

Original request: Ilya reported 5–10-second homepage opens even in browsers where already logged in. On 2026-12-27 EST he approved the priority list and requested that work begin.

Authorization: begin P0 (restore reliable cached homepage serving and shared public HTML regardless of cookies). No production configuration changes, deployment, schema changes, automatic withdrawal override or broader publisher rewrite authorized by this slice. Continue the existing epic rather than creating a competing initiative.

## Scope revision — 2026-12-28 UTC

Ilya: “no, please restrict it to high-traffic mode” and then “let's call it Static Page Serving. please update the plan accordingly and proceed.”

The optimized publication/read path is **optional Static Page Serving**, previously High-traffic mode. Preserve the independent enable/disable and traffic automation switches; do not optimize by changing normal PHP serving or making the mode always on. No merging the normal static-artifact publisher into it under this authority. Fastmod, template, refresh and publisher changes discussed earlier must benefit the Static Page Serving path without altering normal mode's behavior; device-first remains separately scoped.

First independent deliverable: rename the Operations switch (including its accessible name), the cockpit advisory, help and current concept/runbook references; add `./v3 static-page-serving` as an alias to the same existing command. Keep `./v3 high-traffic`, existing cron output, HTTP headers, endpoint paths, state keys, symlinks, environment settings, timing names, API values and implementation class names compatible. Use existing controls and layout; no new markup structure, icon, dependency or storage. Update the existing tests that assert the name, and add a CLI equivalence check. No changes to publication guards or default mode.

Execution gate: this revision is committed before source changes. The naming slice may proceed while the runtime cause is investigated. Do not claim the first-visit defect fixed by renaming. The prior intermittent miss still needs production evidence as noted below.

## Approach

- Reuse the existing shared HTML and asset path in `public/.htaccess`, `Host/HighTrafficMode`, `Host/HighTrafficCache`, `Host/HighTrafficRefresh`, `Host/HighTrafficAutomation` and `scripts/high_traffic.php`. The Apache rules already accept requests with cookies. Do not simply remove the cookie gate from the ordinary static-artifact path, which is a different, historically anonymous path.
- Identify the reason for the intermittent live-render fallback before changing routing. Compare identical GETs with and without cookies; confirm hit header, response source, freshness, mode status and cron evidence. If the mode was withdrawn, retain the safeguards in `HighTrafficSafety` and follow the reviewed recovery in the runbook.
- Separate operational restoration (mode, cron, correct vhost paths and permissions) from application changes. If a defect is found, limit implementation to the documented reproducer, then run smoke and affected cache tests. Do not replace publication mechanisms in P0.
- Risk: inadvertently expose private or removed material, or serve permanently stale pages. Keep members-only and Authorization/query-string guards, removal withdrawal, shared renderer and publication fencing. Verify a retraction/access change and safe rollback before acceptance of any change to serving.
- Concepts: [high-traffic mode](../../concepts/high_traffic_mode.md), [static publication](../../concepts/static_publication.md), [page timing](../../concepts/page_timing.md), all reused unchanged until defect identified.

## Completion and evidence

When Static Page Serving is enabled, warm homepage GETs with and without cookies must serve the same public copy from Apache, with the hit header, without PHP rendering, while account/write routes remain live. When disabled, requests retain normal serving and no new cache policy is applied. Verify signed-in and signed-out browser visits on the user's actual devices, fresh board updates after a write, and monitoring over a representative period. Recover safely through Tools → Operations and the CLI runbook. Report p50/p95 and misses separately; no production acceptance until the recurring slow case is explained and replayed.

## Initial measurements

2026-12-27 EST (2026-12-28 UTC): preceding live probe measured PHP 6.14–9.96 s on home, template 4.07–6.07 s, Fastmod 0.83–2.32 s. Anonymous and dummy-cookie renders had identical ETags. No Apache hit header in those samples. These are not authenticated-session or VPS measurements.

At 04:15 UTC a new probe found Home hit twice (TTFB 1.827 and 1.583 s), Threads hit (1.560 s), Home with dummy theme cookie hit (2.728 s, same ETag), public version 26c7c3275cffda934e43be39b1af4cc1161be912. Operations showed High-traffic mode on and Turn on automatically on; Turn off automatically off with note that a per-minute cron job with an access log is needed. This does not establish the job is absent; no recent successful access-log check was reported by that condition. The mode is currently effective; its earlier fallback cause is unknown.

Next: operator supplies `./v3 high-traffic status` and relevant high-traffic crontab line; if available, last lines of the high-traffic cron log with private paths redacted. Do not purge or disable an effective cache. Check whether the earlier sample represented a deployment, safety withdrawal, missing copy, or other condition. If the cron is missing or broken, review the existing runbook and arrange a separately approved repair.

## Study history

2026-12-28 UTC; v3/homepage_cache_reliability, P2/R1, scope v1, single exposed ChatGPT rater; no pristine intake (earlier live measurement and documentation reviewed). Frozen R1 three hashes verified. No prospective numeric rating: unresolved production diagnosis may change implementation scope. No accepted outcome claimed.

Scope v2: bounded rename slice judged 0.10 (single exposed ChatGPT rater, R1/P2; frozen hashes verified in v1). Whole-cycle projection remains unavailable pending root cause; the rename estimate is not a new accepted study outcome.

## Verification status

Public HTTP and cookie probe passed for current warm copies. Earlier live-render failure reproduced in preceding session. No PHP executable in local workspace; `./v3 plans open` failed for that reason and smoke/affected runtime tests are blocked, full suite not run. Direct git push dry run could not authenticate; GitHub connector reports repository write permission. At the initial checkpoint no source changes, production mutations, deployment, or merge had occurred. Operator evidence and real signed-in browser verification pending.

## Naming implementation

- Revision gate: `aca75d1`. The existing Operations switch and accessible label now say Static Page Serving; the existing Traffic advisory says static serving on. No new UI components. CLI dispatch accepts the new alias while preserving the legacy command and cron text/JSON contract; API endpoint names, HTTP headers, state values, internal cache paths, timing names, environment settings and Apache rules unchanged.
- Updated current concepts, runbook, CLI reference, epic's priority/scope and feedback; historical plans deliberately retain their previous naming. No new dependencies or storage.
- Updated existing smoke, cockpit and browser assertions and added CLI alias equivalence coverage. Checks passed: `bash -n v3`, `node --check tests/browser/high_traffic_control.mjs`, `git diff --check`, global help/subcommand suggestion output, and a temporary PHP argument-printing stub proving both CLI command names execute the same script with identical args. The stub did not execute PHP; actual alias/cron behavior, smoke and targeted runtime tests blocked: `./v3 test --smoke HighTrafficTest HighTrafficAutomationTest HighTrafficPublicationTest LocalAppSmokeTest OperatorCockpitTest TaskQueueCommandTest` failed at entry with PHP not found. A trailing-space issue in the record was corrected in the final record-only handoff commit. Full suite not run. Browser execution, theme layout and deployed replay pending.
- Final diff review: mode switching, cache publication, withdrawal, normal serving and configuration defaults were not changed. No app deployment or remote write. Implementation commit `947aed8`; no bug-fix or acceptance claim.
- Next: collect the existing mode status and cron diagnostics from production; investigate the intermittent loss of cached serving with the mode enabled. Do not change normal-mode logic.

— ChatGPT, 2026-12-28 UTC

## Scope v3 — homepage prewarming, 2026-12-29 EST

Ilya requested continuation with the actual slowness fix. Current public GET to /tools/operations/ showed High-traffic mode off, reason "Turned off for review after a content or access change." Auto-on was on; auto-off was off and displayed the access-log cron warning (not proof cron is absent). The home GET had no static hit, TTFB 4.92 s through the probe environment, PHP total 705.6 ms, Fastmod roughly 0.5 ms; deployed version b9cdb6bd10229ecfa6f0a6cbb06f93c7db1d5cee. This explains the observed fallback, not which specific write caused withdrawal or the full network delay. Related feedback PF-20261111-B14.

Implement a bounded, independent improvement: while effectively enabled, the existing cron refresh must prioritize a missing or stale homepage even without usable access-log data. Keep the same render budget, state/publication locks, eligibility, renderer, and atomic publish. Preserve the remaining low-priority hint reservation within the remaining budget, deduplicate home. A fresh homepage without a write hint or dirty marker must not be refreshed. Tests: cold home with missing log, stale home with empty log, fresh skip, disabled no render, one-render budget prioritization and existing write hint. No normal serving changes. No automatic withdrawal override or production mutation: an operator still reviews and explicitly re-enables following an access/content withdrawal. Discuss any safe auto-recovery policy separately.

R1/P2 scope v3: no new rating; complete runtime verification pending PHP. Current origin/main 16a5feb172db3c414ee79936f798c64120cb0bdd was inspected for relevant logic; this continuation retains the unpublished original branch pending integration.

Implementation: cron reserves one of its existing render attempts for the homepage when cold, stale, dirty or write-hinted. Remaining popular pages and hints retain the existing bounded scheduling. Added a regression covering missing/empty log, cold/stale/fresh, one-render budget, deferred hint and disabled mode; existing write-hint test seeds a fresh home. Runbook updated. Git diff check passed; smoke and affected tests blocked at CLI entry (PHP not found); full suite not run. No deployment, remote push or production state mutation. The observed withdrawal requires operator review/re-enable; automatic recovery policy remains unapproved.

2026-12-30 EST — Maintainer requested PR of all work to date. Replayed the seven local commits onto current main a6035f9; resolved only the plans-index conflict, retaining all newer entries. Shell and browser-test syntax checks and git diff check passed. Smoke and affected PHP tests again blocked by missing PHP; full suite not run. Production withdrawal recovery remains outside scope. No merge or deployment requested. Earlier commit IDs in this record refer to the original local branch.
