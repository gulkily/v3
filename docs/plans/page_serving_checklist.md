# Page serving epic

## Resume here

Last session: 2026-12-28 UTC. Ilya approved the reprioritized work and clarified the scope: **Static Page Serving** (formerly High-traffic mode) stays optional. Do not make it the normal PHP mode or remove normal static-artifact rules. [P0 record](homepage_cache_reliability/homepage_cache_reliability_one_shot.md). The new name is implemented locally; production intermittent misses still need operator status and cron evidence.

Previous session: 2026-12-21 UTC. Items 6 and 1 shipped in [PR #717](https://github.com/gulkily/v3/pull/717). Ilya described production as “quite responsive”. [PR #718](https://github.com/gulkily/v3/pull/718) for item 7 was merged and deployed (see [PF-20261111-B26](../feedback/items/PF-20261111-B26.txt)); matched production acceptance remains pending.

Outcome: Faster first visits and navbar taps on zenmemes.com **while Static Page Serving is enabled**. The separate device-first epic remains independent. Preserve label accuracy, score privacy, basic reading without JavaScript and the existing normal PHP behavior when the mode is disabled. Follow the applicable [acceptance criteria](page_serving/page_serving_step2_feature_description.md#success-criteria), with the newer mode-only scope taking precedence.

Approver: Ilya. No delegation. This checklist records progress and gives no deployment approval. Future implementation slices require their own bounded authorization; the December 27 approval covers the priorities and December 28 UTC clarification covers the name and optional mode. IDs stay fixed even when the order changes.

## Approved priorities (when Static Page Serving is enabled)

| Priority | Work | Existing item |
| --- | --- | --- |
| P0 | Restore reliable cached homepage serving | 8 |
| P0 | Serve shared public HTML regardless of session cookies | 8 |
| P1 | Move page regeneration into background workers | 3 |
| P1 | Eliminate repeated Fastmod tag calculations in the shared renderer | 2 |
| P1 | Profile remaining shared template rendering costs | 2a |
| P2 | Simplify publication mechanisms inside the mode; retain normal-mode publisher | 4, revised scope |
| P2 | Continue device-first navigation independently | 5 |

Existing shipped optimizations remain unchanged. Reconcile the earlier staged plan's broader scope before subsequent implementation; do not use the earlier recommendation for always-on publication as authority to change normal mode. No storage changes in P0.

## Items

- [ ] **8. `homepage_cache_reliability` (one-shot)** — Rename High-traffic mode to Static Page Serving; restore reliable optional mode and confirm shared cache hits with cookies. [Record](homepage_cache_reliability/homepage_cache_reliability_one_shot.md). Naming implemented locally; earlier misses still awaiting operator status/cron evidence, real authenticated replay and production acceptance.

- [ ] **6. `feature_flag_lookup` (one-shot)** — Reuse immutable feature flag definitions. [Record](feature_flag_lookup/feature_flag_lookup_one_shot.md)
- [ ] **1. `page_serving_timing` (one-shot)** — Split renderer, template, asset hashing and Fastmod times. Compare cold and warm routes by role, page source and candidate count. [Record](page_serving_timing/page_serving_timing_one_shot.md) · [Timing baseline](page_timing/page_timing_one_shot.md#outcome) · [parent scope](page_serving/page_serving_step2_feature_description.md#delivery-scope-and-completion)

**First release (MVP):** Item 6 can ship independently. Item 1 establishes which further changes are worthwhile. Everything below is conditional.

- [ ] **7. `fastmod_on_demand` (one-shot)** — Skip Fastmod setup for readers independent of derived labels. [Record and checks](fastmod_on_demand/fastmod_on_demand_one_shot.md). [Evidence](#where-tag-work-might-be-avoidable)
- [ ] **2. `fastmod_indexed_lookup` (one-shot if bounded)** — Compare filtering alone with private indexes for each remaining score source. Preserve the old reader and check writes, migration and downgrade. Confirm the storage scope before building. [Evidence](#evidence-for-item-2)
- [ ] **2a. `template_costs` (mode depends on measurements)** — Item 6 addresses repeated flag construction. After item 1, plan another fix only if a measured cost justifies it. [Rendering evidence](#rendering-evidence)
- [ ] **3. `background_page_refresh` (staged)** — While Static Page Serving is enabled, serve an existing safe copy and refresh in the background. Retain current safe miss recovery until separately reviewed. Check worker failure, retry, permissions and freshness. [Static Page Serving](../concepts/high_traffic_mode.md)
- [ ] **4. `page_publishing` (staged if still worthwhile)** — Reassess simplification within Static Page Serving after item 3; do not merge or replace the normal-mode publisher under the approved scope. [Original direction](page_serving/page_serving_step1_solution_assessment.md#recommendation)
- [ ] **5. `device_first` (separate epic)** — Continue device rendering independently. Track its releases in the [device-first checklist](device_first_checklist.md).

## Release status

| Item | Built | PR | Merged | Deployed | Ilya checked | Accepted |
| --- | --- | --- | --- | --- | --- | --- |
| 6 | Yes | [PR #717](https://github.com/gulkily/v3/pull/717) | 2026-12-21 | 2026-12-21 | Responsive | Pending |
| 1 | Yes | [PR #717](https://github.com/gulkily/v3/pull/717) | 2026-12-21 | 2026-12-21 | Responsive | Pending |
| 7 | Yes | [PR #718](https://github.com/gulkily/v3/pull/718) | 2026-12-21 | 2026-12-21 | Pending | Pending |
| 8 | Naming only | Pending | No | No | Pending | Pending |
| 2, 2a, 3, 4 | Proposed | None | No | No | Pending | Pending |
| 5 | [Separate tracking](device_first_checklist.md) | See item 5 | See item 5 | See item 5 | See item 5 | See item 5 |

## Evidence and release checks

The [production measurements](page_timing/page_timing_one_shot.md#outcome) found a high-traffic miss at 18.2 s, including 16.2 s rendering and 1.1 s publishing. Subsequent static hits took about 0.6 s. Live template times ranged from 0.6 to 6 s in three rounds. Fastmod cost 0.6–1.6 s. Route queries accounted for roughly 0.5–1.3 s. No rebuild explained those samples. Host load varied. These observations predate item 6.

On Ilya’s iPhone, open the board cold, then tap Recent, Tags and a thread. Repeat warm, signed in and out. Record π, source, failures and sample counts. Compare median and 95th percentile first-byte times on comparable live routes. Include search and the list API separately for the original feedback. Check actual label membership, order and pagination after changes.

For the week-long goal, count fast Apache hits and PHP responses across the public route mix. Aim for 95% under one second to first byte. Separate service-worker and device hits. `Support/RequestTiming` logs only slow PHP responses, so its list cannot establish the percentage. For publishing, check a reply’s thread within 10 s and board within 60 s.

### Production after PR 717

Verified `/api/version` on zenmemes.com at `24ebe9810` before sampling, 2026-12-21 05:49 UTC. Three signed-out rounds, one GET at a time with a new curl connection for each. All 27 returned 200. First byte includes connection setup. The table shows medians in ms and the slowest first byte per route. A dash means that no comparable live HTML step was available.

| Route | First byte | Slowest | PHP | Template | Fastmod | Candidate selection | Validation |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Home | 486 | 500 | — | — | — | — | — |
| Threads | 471 | 523 | — | — | — | — | — |
| Recent | 750 | 1,120 | 301 | 145 | 116 | 14 | 61 |
| Tags | 613 | 694 | 155 | 71 | 52 | 6 | 29 |
| Calendar | 764 | 855 | 234 | 57 | 145 | 16 | 82 |
| Gallery | 592 | 634 | 105 | 45 | 58 | 6 | 29 |
| One thread | 493 | 1,224 | — | — | — | — | — |
| Search (`forum`) | 969 | 1,589 | 449 | 277 | 152 | 24 | 86 |
| List API | 948 | 2,210 | — | — | — | — | — |

Home and Threads served generated HTML without PHP timings. A natural thread miss took 1,224 ms to first byte, with 771 ms in PHP, 589 ms waiting for rendering and 100 ms publishing. The worker reported 389 ms of HTML and 82 ms for assets. The two subsequent hits took 493 and 484 ms. The list API has no HTML timing header.

23 of 27 reached first byte under a second. Different host load and sparse samples prevent a causal comparison or a reliable p95. The phone report is qualitative. The week-long target and formal acceptance remain open. Validation cost more than candidate selection on these routes. Item 7 avoids both where possible before considering an index.

### Rendering evidence

On 2026-12-21 UTC, the original `FeatureFlagRegistry::get()` built all 88 definitions on every lookup. Recent made 2,500 calls, about 220,000 definition constructions. `View/TemplateRenderer::renderFile()` checks many flags for every partial, including each Recent entry.

The local experiment alternated the original lookup with a temporary per-registry map. These are signed-out PHP controller render medians in ms, with Fastmod decoration supplied explicitly. Each pair used the same data. We measured 11 runs after two warm-ups per version. All 13 HTML pairs matched on each route in each mode.

| Page | Lookups | OPcache off, original → trial | OPcache on, original → trial |
| --- | ---: | ---: | ---: |
| Recent | 2,500 | 158.08 → 79.44 | 97.60 → 55.35 |
| Gallery | 322 | 49.50 → 41.10 | 35.01 → 31.16 |
| Tags | 417 | 93.72 → 80.63 | 47.77 → 42.42 |
| Calendar | 255 | 51.50 → 40.82 | 26.27 → 22.48 |

The [implementation comparison](feature_flag_lookup/feature_flag_lookup_one_shot.md#local-render-comparison) uses the actual files in separate processes. Compare within each run. Neither test measures a production request, network delay or a phone.

[Item 1](page_serving_timing/page_serving_timing_one_shot.md#local-measurements) separated page, layout and hash times after item 6. The signed-out controller medians for hashing alone were 11–18 ms, overlapping template work. Fastmod took about 4–5 ms with 111 candidate IDs and 60 matching roots. Local PHP cache misses and hits were measured separately. Production and phone checks remain open.

### Where tag work might be avoidable

`Application::ensureReadModel()` calls `pdo()` for metadata. `Http/RouteServices::pdo()` prepares effective tags immediately. Ordinary GET routing also constructs `QdbExperience` with this connection before dispatch. Changing the metadata call alone can just move the work.

`ReadModel/RecentPostRepository` and `Images/ListThumbnails` use posts and profiles without the derived thread labels. On local data the first result pages were identical with and without decoration. The following direct controller comparisons used a supplied connection and a signed-out viewer, alternating variants. Each median covers 11 runs after two warm-ups.

| Page | With tags | Without tags | Identical HTML |
| --- | ---: | ---: | ---: |
| Recent | 165.29 ms | 158.17 ms | 13/13 |
| Standard Gallery | 56.85 ms | 51.64 ms | 13/13 |

These checks bypassed the front controller. They do not cover authenticated requests, Zen Gallery, tag filters or every site profile. Keep tag-aware readers on those paths until verified.

## Evidence for item 2

Local synthetic experiment, 2026-12-21 UTC. A temporary SQLite fixture contained 20,000 scored roots with 1 KiB bodies. The existing PHP reader ran against the full store and a test view filtered by an indexed `meta` score from 0.90 through 1.00. SQLite confirmed index use. Each median covers five warm runs after one warm-up.

| Qualifying roots | Existing reader | Reader with indexed selection |
| ---: | ---: | ---: |
| 100 (0.5%) | 38.85 ms | 5.69 ms |
| 1,000 (5%) | 57.76 ms | 29.59 ms |

An earlier control gave the reader only matching rows. Processing 100 took 3.02 ms and 1,000 took 25.13 ms. The equivalent full scans took 43.19 and 59.77 ms. This isolated the remaining cost of content checks and the overlay even with selection work removed.

The indexed comparison above covers `FastmodMetaRead::decorate()` and a count check. The fixture used one LLM mapping and fixed inputs. It omitted application startup, mapping resolution, network time, local models and concurrent writes. Matching counts alone do not establish label parity. No production data or schema changed.

A second experiment used a temporary private projection of the local score store. Of 7,393 rows, 361 were scored under the current revision. There were 111 candidate IDs and 60 effective overlay rows. Automatic tagging was disabled locally, so the harness explicitly called the decorator. No settings changed.

| Local LLM comparison | Selecting candidates | Full decoration including selection |
| --- | ---: | ---: |
| Existing reader | 1.83 ms | 7.15 ms |
| Filter in SQLite | 1.62 ms | 6.98 ms |
| Filter with an index | 0.48 ms | 4.42 ms |

Each median covers 11 runs after two warm-ups. Candidate sets and final labels agreed across all three cases. No local-model scores were available in that store. Test them separately. The smaller gain here shows why matching counts, selection time and whole-page timing all matter.

Keep the cheaper approach if it improves actual pages and preserves behavior. Use the [Step 2 success criteria](page_serving/page_serving_step2_feature_description.md#success-criteria). If gains are insufficient, identify the remaining cost first. Consider a private derived table only under a separate reviewed proposal. No table, validity marker, refresh command or refresh job is proposed now.

The existing [original diagram](page_serving/page_serving_intended_state.png) and [source](page_serving/page_serving_intended_state.mmd) show the superseded merge into the public read model. Use the [revised diagram](page_serving/page_serving_step2_feature_description.md#intended-state) for current planning.

### Correctness constraints

- A disposable SQLite test showed that attaching the private database read-only still lets the application connection query raw scores. Retain the separate connection in `Scoring/FastmodDerivedTags` and the [isolation test](../../tests/FastmodDerivedTagsTest.php).
- `SqliteFastScoreStore::save()` and imports do not cover `LocalMetaScores::save()` or `pruneBefore()`. A separately refreshed table would need to handle all four plus retries, overlapping writes, source changes and legacy suppression.
- Preserve visible roots, current hashes, human labels, deduplication and filtering before pagination. Replay edits, restored posts, retractions and model swaps. The public read model must stay independent of private scores.
- The 10 ms Fastmod goal guides tuning. Whole-page improvement and correct behavior determine acceptance.

## Reuse inventory

Read at `00a583e17`. Recheck each area before its cycle. Use `Support/RequestTiming` and `public/assets/page_timing.js` for timings, `Scoring/FastmodMetaRead` for effective labels, and the existing shared renderer, cache and [static publisher](../concepts/static_publication.md) for publication. No new services.

## Decisions so far

- 2026-12-21: Options B + C approved in the original order 1–5.
- 2026-12-21 (Step 3 draft): page_serving builds items 1–2; items 3–4 split into their own cycles (Step 3's stage limit, and they depend on item 1's numbers). Approved with Step 3.
- 2026-12-21 UTC: Revision 1 proposed after review of score isolation, freshness and timing evidence. Original Step 3 approval remains recorded at `9982cfd46`.
- 2026-12-21 UTC: Returned to Step 2 after the indexed lookup experiment. The maintainer approved Step 2 revision 1, including when labels merge and how performance is accepted. Step 3 requires renewed approval.
- Pending request (not yet approved): an item for the roughly 47 render-blocking scripts per page.
- 2026-12-21 UTC: Ilya requested “go ahead with first one-shot, please make an epic checklist so that we can keep track of this whole thing” and asked to keep all findings in the repo. This request authorized item 6. The order above proposes separating timing and selective lookups from the earlier joint draft. Future work needs its own authorization.
- 2026-12-21 UTC: Ilya requested “please go ahead with next one”. Item 1 adds measurements. It leaves release, further optimizations, and the parent Step 3 revision pending.
- 2026-12-21 UTC: Ilya deployed PR #717, reported “quite responsive. please proceed” and authorized item 7. The parent Step 3 draft remains separate.

*— Codex · 2026-12-21 UTC*
