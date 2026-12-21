> **Feature plan:** [Step 1](./page_serving_step1_solution_assessment.md) · [Step 2](./page_serving_step2_feature_description.md) · [Step 3](./page_serving_step3_development_plan.md) · Step 4

Debug mode: enabled ([debug log](./page_serving_debug_log.md))

Status: Approved Step 1 (Options B + C), 2026-12-21

Effort study: `v3/page_serving` ([ledger](../effort_ledger/page_serving.md)); standing P2 enrollment

Feedback: PF-20261111-B26 (First visits are slow)

## Original Query

"It seems like we mis-architected a few things, and we need to re-architect them. Please write step 1 of doing this, and include a graph of the current state of things. We'll draw another graph after approving step 1 along with step 2."

## Understood Intent

The page_timing cycle measured zenmemes.com (2026-12-20/21). Slow pages come from how the server is put together, not from one bug. The fix is a change of structure. A graph of the intended state follows with Step 2.

## Current state

![Current page serving on zenmemes.com](./page_serving_current_state.png)

Red boxes are what the timings show as slow. There are four ways a page reaches a visitor (device copy, Apache static file, baked static page, live render). Two of them fall back to the same expensive full render while the visitor waits. The [Mermaid source](./page_serving_current_state.mmd) sits beside this file.

## Problem

Work that could be done once, when data changes, is redone while a visitor waits. Fastmod tags are recomputed on every connection (0.6–1.6 s). A missing high-traffic copy is rendered in a new PHP process (about 18 s). Template rendering costs 0.5–7 s on every live page.

## Concepts touched

[High-traffic mode](../../concepts/high_traffic_mode.md), [static publication](../../concepts/static_publication.md), [Fastmod scoring](../../concepts/fastmod_scoring.md), [read-model rebuild](../../concepts/read_model_rebuild.md), [kept page copies](../../concepts/kept_page_copies.md), [render definitions](../../concepts/render_definitions.md). Option B may merge the first two into one concept.

## Option A — Fix the hot spots in place

Storage changes: none if merged Fastmod tags go into the existing thread label field when scores change. A ⚠ READ-MODEL SCHEMA CHANGE only if Fastmod tags must stay separable from people's tags.

Keep the four paths and remove the two largest measured costs. Fastmod tags are merged once, when a score changes, rather than on every connection. A high-traffic miss serves the last copy (or the live page) and refreshes it in the background, so a render never runs while a visitor waits.

- Pro: small, and it targets the measured costs directly.
- Pro: no change to how pages are published.
- Con: leaves four overlapping paths; the next slow step will have another place to hide.
- Con: does nothing for the 0.5–7 s template cost on live pages.

## Option B — One publisher, render once and serve many

Storage changes: as Option A for Fastmod tags; published pages stay files under `state/`, not the read model.

Merge static publication and high-traffic mode into one always-on publisher. After each write, the worker re-renders the public pages it affects. Apache serves them for everyone without a cookie, all the time, not only during a spike. PHP renders live only for signed-in views, query strings and real misses, and a miss gets the last copy while a fresh one is queued. Includes Option A's Fastmod change.

- Pro: one publication path; the visitor never waits for a render; the server's cost moves to writes, which are rare.
- Pro: fits PRINCIPLES (records in Git, everything else derived; Apache and plain HTML).
- Con: biggest server change; signed-in pages still pay the live cost until device-first covers them.
- Con: write-time invalidation must know which pages a write affects.

## Option C — Device first as the main path

Storage changes: none planned; the offline snapshot gains Fastmod tags if they are shown on the device.

Finish the [device-first epic](../device_first_checklist.md) (items 2b–4) and treat server HTML as the basic level only. Taps render from the on-device database with the render definitions; the server mostly syncs data and handles writes.

- Pro: the fastest taps, and offline works by design; already approved as a direction.
- Con: first visits, no-JS browsers and agents still get server pages, so the server path stays slow.
- Con: depends on the service worker, which Safari can drop.

## Recommendation

Combine **B with C**: B for anything the server sends, C for taps after the first visit. The two meet at the published pages, which become the first visit and the basic level. Order the work as vertical slices:

1. Renderer and template timing, so `ht_render` and `template` split into named steps (small).
2. Fastmod tags merged when scores change (A's first half, needed by B).
3. Never render while a visitor waits: serve the last copy and refresh in the background (A's second half, B's core).
4. Write-time publishing of affected pages; retire the separate high-traffic and static-publication paths.
5. Device-first items 2b–4 continue in their own checklist.

Slice 1 alone gives numbers for the rest, and slices 2 and 3 each remove a measured cost on their own. The whole is above 1.0, so it should be an epic checklist (`page_serving_checklist.md`) when you approve, with each slice its own cycle.

**Projected total (recommended scope, slices 1–4): 2.6.** Above 1.0, split as above.

## Approval

2026-12-21 (20:28 EST): Ilya, "approved step 1 (b+c)". Direction: Option B for everything the server sends, Option C (the device-first checklist) for taps after the first visit, in the slice order above. Epic checklist: [page_serving_checklist.md](../page_serving_checklist.md).

*— Claude (claude-opus-5-5), 2026-12-21 UTC*
