Cycle: v3/page_serving_timing · one-shot · [plans](../README.md) · [page serving epic, item 1](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/page_serving_timing.md)
Extended estimates: enabled

**Cycle estimate: 0.32**

Storage changes: none
Status: [PR #717](https://github.com/gulkily/v3/pull/717) open. Production and iPhone checks pending.
Branch: `perf/page-serving-timing` from `06393201f` after [feature flag reuse](../feature_flag_lookup/feature_flag_lookup_one_shot.md)
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt), first visits, still awaiting production evidence
Planning commit: `bacaf17da`

# Locate rendering costs

Original request: “please go ahead with next one”

Authorization: 2026-12-21 UTC. The next one-shot adds detailed rendering measurements and records local findings. The parent’s Step 3 draft stays separate. No indexes, changes to labels, new telemetry, publishing changes, purge, push or deployment.

## Approach and boundaries

Open a live page or an eligible public page with no high-traffic copy. Operators need to see how much time went into preparing the worker, rendering HTML, copying assets, rendering the page and layout, hashing files and processing Fastmod labels.

- Extend `Support/RequestTiming` and reuse its formatter. `Host/FrontController` already enables the header and slow log. Keep existing totals, the disabled setting, write headers and browser π display. `Http/CodebaseStateController` already displays the logged steps.
- Reuse `Host/SharedRenderWorker`, `StaticArtifactBuilder` and `HighTrafficCache::render()`. Pass one bounded timing line through the isolated renderer’s diagnostic stream. Merge valid durations after successful exit under `hr_`. Missing or malformed data leaves parent timing usable. Preserve stderr limits, progress, deadlines, errors and the HTML channel.
- Split `Http/RouteServices` template timing in `View/TemplateRenderer`. Time uncached hashes in `Host/AssetFingerprint`. Split `Scoring/FastmodMetaRead` setup, candidate selection, validation and temporary overlay inside the existing total. Keep profiles, IDs, counts and private data out of public timings.
- Add the Page timing concept. Update [high-traffic mode](../../concepts/high_traffic_mode.md) and verify [Fastmod](../../concepts/fastmod_scoring.md) and [static publication](../../concepts/static_publication.md) stay unchanged.

## Verification and recovery

Exercise actual live and isolated renders, cache hits, disabled timing, successful and failed workers, slow logs and malformed or missing metrics. Compare controlled cold and warm loads, page sources and roles. Record aggregate match counts locally. Verify identical HTML and effective labels. Reuse the smoke set and affected timing, template, score, cache, tour and wait-page tests.

If metadata fails, continue with the original timings. Renderer failures retain their original error and retry path. A timing regression can be disabled with the existing flag. Check the diff, shared consumers and links before committing. No new release dependency. Ilya’s cold opens and warm navbar taps on zenmemes.com require later authorized deployment and phone replay. Keep production acceptance pending.

## Study history

2026-12-21 UTC · v1 / R1 / P2 · baseline `06393201f`. Single exposed Codex rater after prior review and measurements. Intake **0.32** and execution entry **0.32** for local instrumentation, checks, recovery and documentation. No blind intake. This child covers measurement only.

*— Codex · 2026-12-21 UTC*

## Implementation

2026-12-21 UTC. The application now reports [page timing](../../concepts/page_timing.md) for page content, layout, uncached file hashes and the four parts of Fastmod reads. The query, content checks and overlay semantics are unchanged. This cycle measures costs. It makes no speedup claim.

The high-traffic worker starts the existing timer before resetting its server globals, without registering callbacks. It sends up to 2,048 bytes of formatted metrics on a final stderr line after validation. The parent accepts only a complete report with a total after successful exit. It reads the drained stream so split writes work. Parsing stays beside the worker protocol in `SharedRenderWorker::timings()`. The parent adds the `hr_` prefix only when reporting is enabled. Turning the flag off suppresses the header and slow log. The internal worker still collects durations. Tour and wait-page workers emit no timing line.

## Local measurements

2026-12-21 UTC. Page content took the most template time on Threads and Recent. Gallery spent most of its template time in layout. Hashing files was a large part of layout cost on all three. Effective labels cost less here than either the page body on Threads and Recent or hashing on any sampled page. Compare these costs again on the host before choosing item 2a or 7.

### Controllers

Milliseconds, medians of 11 runs after two warm-ups per condition. The total columns give median / nearest-rank p95. With 11 samples p95 is the maximum. The middle columns use fresh hash lookups. Hash time overlaps page and layout. Medians need not add up.

| Viewer | Page | Fresh total | Page content | Layout | Hashes | Fastmod | Reused hashes total |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Anonymous | Recent | 40.50 / 46.71 | 20.09 | 14.03 | 11.17 | 3.73 | 28.74 / 32.24 |
| Anonymous | Threads | 133.33 / 139.28 | 81.59 | 21.72 | 17.23 | 5.09 | 112.82 / 130.34 |
| Anonymous | Gallery | 32.33 / 41.03 | 1.93 | 20.85 | 16.54 | 4.90 | 15.88 / 21.34 |
| Member fixture | Recent | 52.93 / 57.99 | 25.87 | 18.42 | 14.58 | 4.49 | 38.20 / 40.18 |
| Member fixture | Threads | 118.28 / 136.91 | 72.81 | 19.91 | 15.78 | 4.84 | 100.68 / 115.50 |
| Member fixture | Gallery | 28.49 / 30.21 | 1.64 | 18.22 | 14.60 | 4.27 | 13.77 / 14.70 |

Method: PHP CLI with OPcache enabled, read-only local SQLite input and process-only Fastmod and automatic tagging flags. Recreate the evaluator, renderer and route services for each render. Call `pdo()` then `RecentPageController::board()`, `BoardPageController::board('', '')` or `RecentPageController::gallery()`. Supply either a null resolver or a synthetic ordinary member. This omits real session authentication, routing, network and paint.

Alternate reporting on and off. For each, reset `AssetFingerprint`, render once and immediately render again without resetting the memo. Compare all four HTML digests within each group. All 78 groups matched, including warm-ups. In normal PHP use the memo lasts one request. The second render isolates the hashing cost. It does not predict a warm navigation or establish that cross-request caching is safe.

LLM source: 111 candidate IDs, 60 matching overlay rows. Across fresh groups the median configuration cost ranged from 0.15 to 0.23 ms, candidate selection 1.63 to 2.09 ms, validation 1.69 to 2.48 ms and overlay creation 0.20 to 0.31 ms. The local model path has functional test coverage only.

Repeat: Host load varied. A second anonymous run matched all 39 groups. Fresh total median / p95 was 47.53 / 53.01 ms on Recent, 94.24 / 96.89 on Threads and 24.09 / 25.80 on Gallery. Hashing took 12.57, 12.16 and 11.81 ms respectively. The same costs stood out. Avoid inferring a role difference or a production target from these runs.

### High-traffic renderer

Used a disposable `parity_minimal_v1` repository, prepared its read model and enabled an isolated cache. For each pair remove only the fixture’s Threads HTML, call `HighTrafficCache::generate('/threads/')`, then immediately request the cached page. Assets could persist across pairs. Tagging was off. All 13 HTML pairs matched. Every miss reported a worker total within the parent interval. Hits reported no worker steps.

After two warm-ups, 11 pairs gave a miss median / p95 of 92.45 / 101.31 ms and a PHP cache hit of 0.31 / 0.37 ms. Median `ht_render` was 89.42 ms, of which `hr_total` was 58.0 ms. The difference includes process startup, transfer, exit and polling. Median publication was 1.05 ms.

Inside the worker, HTML took 45.7 ms and asset handling took 8.7 ms. HTML included 27.3 ms for templates and 7.3 ms for the read-model check. Layout took 16.2 ms and page content 11.1 ms. The overlapping hash measure was 11.6 ms. This fixture and the controller samples use different data. Neither measures a direct Apache hit.

## Verification

- Temporary HTTP site through `public/router.php` and `public/index.php` with seed records. Recent returned 200 without the header when disabled and with live timings when enabled. Threads returned 200 on a miss and a hit, with identical HTML and worker timings only on the miss. In headless Chromium with the layered interface enabled, clicking π on Recent showed the durations and clicking again hid them.
- Tests cover split, missing, invalid, truncated and oversized reports, disabled timing, worker exit failures, limits, cache preservation, slow logs, live HTML equality, memo reuse, label correctness and private score isolation. No UI, theme, schema or deployment changes.
- Passed: PHP lint on all ten changed PHP files. `./v3 test PageTimingTest ApplicationServerTimingTest HighTrafficTest HighTrafficPublicationTest HighTrafficPostRefreshTest HighTrafficAutomationTest SavedWaitPageTest TourSnapshotsTest AssetFingerprintTest TemplateRendererMediaEmbedsScriptTest FastmodDerivedTagsTest FastmodMetaTest FastmodTaggingFlagTest RecentPostTest GalleryPageTest CalendarPageTest TagPaginationTest ThemeRegistryTest PlansOpenTest` passed all 138 affected tests.
- Mixed: The same list with `./v3 test --smoke` passed 638 of 643. The runner identified the same five long-standing failures as [item 6](../feature_flag_lookup/feature_flag_lookup_one_shot.md#verification). The full suite was not run.
- Existing failures: `AgentPostingApiTest::testSignedControlDiagnosticsBeforeGenericParserFailure`, `AgentPostingApiTest::testRulesErrorsAndLegacyCompatibility`, `SingleRequestHttpTest::testUnicodeRoundTripAndSymbolRejection`, `SignedPostBundleValidatorTest::testStrictSubsetAndExactBytes`, `RenderDefinitionsParityTest::testHelperTwinsMatchTheirPhpOriginals`.
- Passed: Isolated `./v3 feedback check --dir` for PF-20261111-B26. The repository-wide check still reports the unrelated invalid Evidence field on PF-20261111-B07. Only the notes changed on B26. It remains blocked pending production acceptance.

## Closeout

2026-12-21 UTC · v1 / R1 / P2 · same rater and exposure. Retrospective scope assessment **0.32** for instrumentation, local comparisons, checks and documentation. No additional work authorized. Maintainer fit and acceptance pending.

Review: Reused the existing timers, diagnostics and viewer surfaces. Updated the [epic](../page_serving_checklist.md), [page timing](../../concepts/page_timing.md) and [high-traffic mode](../../concepts/high_traffic_mode.md). Fastmod scoring and static publication contracts remain unchanged. The three parent draft files stay outside the commit.

Next: Review items 6 and 1 for release. After authorized deployment repeat cold and warm visits on Ilya’s phone by role and source, including search and the list API separately. Production latency, label counts at host scale and the reported mobile conditions remain unverified. Disable Page timing to stop public reporting or revert the implementation to remove collection. No migration or purge required.

Implementation commit: `c6cecfa25`. Verified the planning parent `bacaf17da`, feedback trailer, staged diff, whitespace and 55 relative links and anchors.

2026-12-21 UTC: Ilya requested “let’s do the pr, please”. Pushed the combined branch `perf/page-serving-timing` and opened [PR #717](https://github.com/gulkily/v3/pull/717) against `main` for items 6 and 1. Merge, deployment and acceptance remain pending.

*— Codex · 2026-12-21 UTC*
