Cycle: v3/page_serving_timing · one-shot · [plans](../README.md) · [page serving epic, item 1](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/page_serving_timing.md)
Extended estimates: enabled

**Cycle estimate: 0.32**

Storage changes: none
Status: Authorized for local implementation after planning commit
Branch: `perf/page-serving-timing` from `06393201f` after [feature flag reuse](../feature_flag_lookup/feature_flag_lookup_one_shot.md)
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt), first visits, still awaiting production evidence
Planning commit: pending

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
