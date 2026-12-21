> **Feature plan:** [Step 1](./page_serving_step1_solution_assessment.md) · [Step 2](./page_serving_step2_feature_description.md) · [Step 3](./page_serving_step3_development_plan.md) · Step 4

Debug mode: enabled ([debug log](./page_serving_debug_log.md))

Status: Approved Step 2, 2026-12-21. Built on Approved Step 1 (Options B + C), commit `aa35406`.

Effort study: `v3/page_serving` ([ledger](../effort_ledger/page_serving.md))

**Cycle estimate: 2.6**

Feedback: PF-20261111-B26 (First visits are slow)

Storage changes: none planned. Fastmod tags go into the existing thread label field when scores change; published pages are files under `state/`. If Step 3 finds people's tags and Fastmod's must stay separable in the read model, it stops and asks (⚠ READ-MODEL SCHEMA CHANGE).

# Step 2: Feature Description — render once, serve many

## Intended state

![Intended page serving](./page_serving_intended_state.png)

Pages are made when data changes, not when someone asks for them. A write updates the read model and queues the public pages it affects. A background worker renders them into published files, and Apache serves those files. Taps after the first visit are drawn on the device (device-first checklist). PHP renders live only for personal pages (Messages, Unread, account) and for an address that has no published copy yet. [Mermaid source](./page_serving_intended_state.mmd).

## Problem

Pages are rendered while the visitor waits: 2–9 s on live pages, about 18 s when a high-traffic copy is missing. Fastmod tags are recomputed on every connection, and four overlapping publishing paths make the slow one hard to find.

## User stories

- As a visitor, I want any public page to open in under a second, so that a first visit feels like a fast site.
- As a member, I want my new post on its thread page right away and on the board soon after, so that I see it landed.
- As Ilya on his phone, I want navbar taps answered without waiting on the server, so that the site feels instant.
- As an operator, I want one way pages get published, with its timing visible, so that a slow page has one place to look.
- As an operator of a small instance, I want this to work on shared hosting with no extra services, so that the setup stays as it is.

## Core requirements

- No visitor request waits for a public page to be rendered. A missing or old copy is served as it is (or rendered live if there's none yet), and a fresh copy is queued.
- After a write, the pages it affects are re-published in the background; the thread page of a new post first.
- Fastmod tags are merged when scores or tags change, never while a page is being read.
- Published pages are the same for everyone; viewer-specific parts are decided in the browser before paint (the existing rule), so signed-in members get them too.
- One publishing path replaces the high-traffic cache and static publication, with an off switch per instance; basic reading without JavaScript keeps working.

## Delivery scope

- Work type: application change, delivered as the slices in the [checklist](../page_serving_checklist.md) (items 1–4). Item 5 stays in the device-first checklist.
- Out of scope: personal pages' speed beyond the Fastmod saving; device-first items.

## Completion boundary

- Entry: opening zenmemes.com or tapping the navbar, signed in or not.
- End to end: public pages come from published files; Server-Timing shows no render on a visitor's request.
- Recovery: if publishing fails or falls behind, the old copy keeps being served, the cockpit lights, and the live render still answers addresses with no copy.
- Release: deployed to zenmemes.com and the Rap Club site, high-traffic mode and static publication retired there.

## Known user or environment

Ilya on zenmemes.com, iPhone. Mismatch: slow opens and navbar taps. Next action unaided: none; if pages look old, the cockpit says publishing is behind. Evidence: the slow-page list on Tools → System status and the π timing line on his iPhone, before and after each slice.

## Risks

- Knowing which pages a write affects (board, tags, Recent, author pages). Validate first in Step 3 against today's invalidation in static publication and the high-traffic post refresh; fall back to re-publishing the few navbar pages after every write.
- Shared hosting's worker can be slow or stopped. Old copies are served meanwhile; the cockpit's Worker module covers it.
- Template cost is still unknown inside. Slice 1 measures it before the publisher is planned in detail.
- Retiring two publishing paths touches deploys and the `.htaccess` block the server keeps a local edit to. Step 3 plans that last and keeps them until the new path is proven.

## Shared component inventory

- Publishing: `Host/HighTrafficCache`, `HighTrafficMode`, `HighTrafficRefresh`, `HighTrafficAutomation`, `SharedRenderWorker` and `public/.htaccess` rules; `Host/StaticArtifactBuilder` and `StaticArtifactReleasePublisher`. Merge into one; reuse the renderer and the Apache serving rules.
- Background work: `TaskQueue/SqliteTaskQueueStore` and the cron worker. Reuse; no new service.
- Fastmod: `Scoring/FastmodMetaRead`, `FastmodDerivedTags`, the thread label field. Move the merge to score time.
- Read side: `Host/FrontController` static and high-traffic branches; `Support/RequestTiming` for evidence.
- Device: service worker kept copies, offline snapshot and render definitions (device-first checklist); unchanged here.

## Simple user flow

1. A member posts a reply.
2. The record is saved and the read model updated, as today.
3. The thread page is re-published within seconds; the board, Recent and tag pages follow.
4. A visitor opens the board: Apache serves the published file.
5. Ilya taps Recent on his phone: the device draws it, or Apache serves the file.

## Success criteria

- On zenmemes.com, public pages (`/`, `/threads/`, Recent, Tags, Calendar, Gallery, About, thread pages) answer in under 1 s to first byte for 95% of loads in the slow-page list over a week.
- No visitor request shows `ht_render` or a full render step for a public page.
- `fastmod_tags` under 10 ms on every page.
- A new post's thread page is updated within 10 s; the board within 60 s.
- No rebuild in daily operation (rebuild log).

## Concepts touched

High-traffic mode and static publication (merged into one concept, proposed name "page publishing"); Fastmod scoring (merge moves); kept page copies, render definitions (unchanged).

*— Claude (claude-opus-5-5), 2026-12-21 UTC*
