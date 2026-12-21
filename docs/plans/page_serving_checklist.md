# Page serving checklist

Coordination record for re-architecting how v3 serves pages, after the page_timing measurements on zenmemes.com (2026-12-20/21). It is not a Railspike artifact and approves no implementation. Items 1–2 share a cycle. Items 3 and 4 each have their own cycle. Direction approved in [page_serving Step 1](./page_serving/page_serving_step1_solution_assessment.md) (Options B + C, 2026-12-21). Approver: Ilya.

## Resume here

Next: Revise Step 3 for items 1–2 on `plans/page-serving` under [approved Step 2 revision 1](page_serving/page_serving_step2_feature_description.md). The earlier Step 3 is superseded. Implementation has not started.

## Items

- [ ] **1. Measure the slow work.** Split renderer and template times. Separate Fastmod score selection, content checks and temporary labels. Record route, role, device, page source, matching rows and total time.
- [ ] **2. Try indexed score lookups.** Compare old and new private queries on real distributions. Retain the existing checks and label merge. Verify isolation and identical public output. Compare score writes and full page times.
- [ ] **2a. Review template costs.** If template work still dominates, plan the largest measured fix separately before changing publishing. Skip this item if the evidence points elsewhere.
- [ ] **3. Refresh public pages in the background.** Serve a safe existing copy immediately. Render live only when none exists, and queue a fresh copy.
- [ ] **4. Consolidate publishing.** Update affected pages after writes. Retire the two old paths once the new publisher works on both sites.
- [ ] **5. Device-first.** Continue [items 2b–4](device_first_checklist.md) in their own cycle.

## Evidence for item 2

Local synthetic experiment, 2026-12-21 UTC. A temporary SQLite fixture contained 20,000 scored roots with 1 KiB bodies. The existing PHP reader ran against the full store and a test view filtered by an indexed `meta` score from 0.90 through 1.00. SQLite confirmed index use. Each median covers five warm runs after one warm-up.

| Qualifying roots | Existing reader | Reader with indexed selection |
| ---: | ---: | ---: |
| 100 (0.5%) | 38.85 ms | 5.69 ms |
| 1,000 (5%) | 57.76 ms | 29.59 ms |

These times cover `FastmodMetaRead::decorate()` and a count check. The fixture used one LLM mapping and fixed inputs. It omitted application startup, mapping resolution, network time, local models and concurrent writes. Matching counts alone do not establish label parity. No production data or schema changed.

Keep the cheaper approach if it improves actual pages and preserves behavior. Use the [Step 2 success criteria](page_serving/page_serving_step2_feature_description.md#success-criteria). If gains are insufficient, identify the remaining cost first. Consider a private derived table only under a separate reviewed proposal. No table, validity marker, refresh command or refresh job is proposed now.

The existing [original diagram](page_serving/page_serving_intended_state.png) and [source](page_serving/page_serving_intended_state.mmd) show the superseded merge into the public read model. Use the [revised diagram](page_serving/page_serving_step2_feature_description.md#intended-state) for current planning.

## Decisions so far

- 2026-12-21: Options B + C approved; slice order 1–5 as above.
- 2026-12-21 (Step 3 draft): page_serving builds items 1–2; items 3–4 split into their own cycles (Step 3's stage limit, and they depend on item 1's numbers). Approved with Step 3.
- 2026-12-21 UTC: Revision 1 proposed after review of score isolation, freshness and timing evidence. Original Step 3 approval remains recorded at `9982cfd46`.
- 2026-12-21 UTC: Returned to Step 2 after the indexed lookup experiment. The maintainer approved Step 2 revision 1, including when labels merge and how performance is accepted. Step 3 requires renewed approval.
- Pending request (not yet approved): an item for the roughly 47 render-blocking scripts per page.
