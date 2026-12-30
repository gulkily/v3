Cycle: v3/homepage_cache_reliability · one-shot · [plans](../README.md) · [page serving epic](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/homepage_cache_reliability.md)
Extended estimates: enabled

**Cycle estimate: unavailable until the intermittent miss's cause is known**

Storage changes: none
Status: diagnosis begun; awaiting operator evidence and runtime test environment before implementation.
Branch: perf/homepage-cache-reliability from f9079c1352c469413c0208df911bf966e193cac8
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt)
Planning commit: pending

# Reliable homepage cache serving

Original request: Ilya reported 5–10-second homepage opens even in browsers where already logged in. On 2026-12-27 EST he approved the priority list and requested that work begin.

Authorization: begin P0 (restore reliable cached homepage serving and shared public HTML regardless of cookies). No production configuration changes, deployment, schema changes, automatic withdrawal override or broader publisher rewrite authorized by this slice. Continue the existing epic rather than creating a competing initiative.

## Approach

- Reuse the existing shared HTML and asset path in `public/.htaccess`, `Host/HighTrafficMode`, `Host/HighTrafficCache`, `Host/HighTrafficRefresh`, `Host/HighTrafficAutomation` and `scripts/high_traffic.php`. The Apache rules already accept requests with cookies. Do not simply remove the cookie gate from the ordinary static-artifact path, which is a different, historically anonymous path.
- Identify the reason for the intermittent live-render fallback before changing routing. Compare identical GETs with and without cookies; confirm hit header, response source, freshness, mode status and cron evidence. If the mode was withdrawn, retain the safeguards in `HighTrafficSafety` and follow the reviewed recovery in the runbook.
- Separate operational restoration (mode, cron, correct vhost paths and permissions) from application changes. If a defect is found, limit implementation to the documented reproducer, then run smoke and affected cache tests. Do not replace publication mechanisms in P0.
- Risk: inadvertently expose private or removed material, or serve permanently stale pages. Keep members-only and Authorization/query-string guards, removal withdrawal, shared renderer and publication fencing. Verify a retraction/access change and safe rollback before acceptance of any change to serving.
- Concepts: [high-traffic mode](../../concepts/high_traffic_mode.md), [static publication](../../concepts/static_publication.md), [page timing](../../concepts/page_timing.md), all reused unchanged until defect identified.

## Completion and evidence

Warm homepage GETs with and without cookies must serve the same public copy from Apache, with the hit header, without PHP rendering, while account/write routes remain live. Verify signed-in and signed-out browser visits on the user's actual devices, fresh board updates after a write, and monitoring over a representative period. Recover safely through Tools → Operations and the CLI runbook. Report p50/p95 and misses separately; no production acceptance until the recurring slow case is explained and replayed.

## Initial measurements

2026-12-27 EST (2026-12-28 UTC): preceding live probe measured PHP 6.14–9.96 s on home, template 4.07–6.07 s, Fastmod 0.83–2.32 s. Anonymous and dummy-cookie renders had identical ETags. No Apache hit header in those samples. These are not authenticated-session or VPS measurements.

At 04:15 UTC a new probe found Home hit twice (TTFB 1.827 and 1.583 s), Threads hit (1.560 s), Home with dummy theme cookie hit (2.728 s, same ETag), public version 26c7c3275cffda934e43be39b1af4cc1161be912. Operations showed High-traffic mode on and Turn on automatically on; Turn off automatically off with note that a per-minute cron job with an access log is needed. This does not establish the job is absent; no recent successful access-log check was reported by that condition. The mode is currently effective; its earlier fallback cause is unknown.

Next: operator supplies `./v3 high-traffic status` and relevant high-traffic crontab line; if available, last lines of the high-traffic cron log with private paths redacted. Do not purge or disable an effective cache. Check whether the earlier sample represented a deployment, safety withdrawal, missing copy, or other condition. If the cron is missing or broken, review the existing runbook and arrange a separately approved repair.

## Study history

2026-12-28 UTC; v3/homepage_cache_reliability, P2/R1, scope v1, single exposed ChatGPT rater; no pristine intake (earlier live measurement and documentation reviewed). Frozen R1 three hashes verified. No prospective numeric rating: unresolved production diagnosis may change implementation scope. No accepted outcome claimed.

## Verification status

Public HTTP and cookie probe passed for current warm copies. Earlier live-render failure reproduced in preceding session. No PHP executable in local workspace; `./v3 plans open` failed for that reason and smoke/affected runtime tests are blocked, full suite not run. Direct git push dry run could not authenticate; GitHub connector reports repository write permission. No source changes, production mutations, deployment, or merge. Operator evidence and real signed-in browser verification pending.

— ChatGPT, 2026-12-28 UTC
