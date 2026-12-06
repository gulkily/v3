> **Feature plan:** [Step 1](./pi_button_expansion_step1_solution_assessment.md) · [Step 2](./pi_button_expansion_step2_feature_description.md) · [Step 3](./pi_button_expansion_step3_development_plan.md) · [Step 4](./pi_button_expansion_step4_implementation_summary.md)

Debug mode: enabled; inherited.
Effort study: railspike-effort / v3/pi_button_expansion; standing P2 enrollment; [ledger](../effort_ledger/pi_button_expansion.md).
Extended estimates: enabled.
**Cycle estimate: 0.95**
Storage changes: none. Dependency changes: none.
Status: Step 3 draft; implementation unapproved. Branch: plans/pi-button-expansion.
Approved history: Step 1 f335b7e04; Step 2 2db9de7fd; both verified before drafting.

# Pi button expansion: development plan

## Completion Contract

Normal entry: Rap Club navigation to Gallery, Music, Calendar, Crew, About, Board, thread, and item pages with Layered interface enabled.

End-to-end result: π reveals useful information and opens designated advanced disclosures. Remembered advanced mode applies before paint. Individual closing works until the next activation or page visit. Turning advanced off reverses automatic opening without losing manual choices, drafts, playback, or Calendar preferences.

Automatic expansion applies wherever the existing flag is enabled. New information is mitrapclub-specific. Flag-off rendering stays unchanged. Without scripts, the existing switch and manual native disclosures remain usable.

Recovery: a failed or stalled layer stylesheet load retains the last working view and presents a short message, Retry/Reload, and closed copyable Details. Do not leave a stale request able to overwrite a newer choice. Initial-load failure must also offer recovery rather than leave an unexplained partial view.

Release condition: focused checks and recorded UI evidence, a reviewable change, and maintainer merge/deploy followed by Rap Club acceptance. Real iPhone Safari verification remains separately pending until performed; Chromium evidence cannot close it.

Concepts touched: update [Layer setting](../../concepts/layer_setting.md), the [layer inventory](../layered_interface/layered_interface_base_inventory.md), and the explicit π exception in [progressive disclosure](../../reference/progressive_disclosure.md). Record copy/theme checks in [UI audit](../ui_copy_audit_checklist.md). Keep this cycle's summary, ledger, and debug log current. Do not edit todo.txt.

## Key Risks and planning evidence

- **High risk:** automatic expansion could expose secrets or activate media. Use explicit designation, never a blanket details selector. Include Activity, Records, bootstrap public-key technical details, and completed Post analysis. Exclude editors, action menus, resolved/pledge folds, media-player disclosures, diagnostic Details, and private-key reveals. Expanding a parent must not open an excluded child.
- **High risk:** initial expansion could shift the page. A disposable Chromium probe passed initial/nested/insertion checks using a head-installed observer before sampled animation frames. This is feasibility evidence only; Stage 1 must verify the actual streamed layout, slow scripts, and storage reconciliation.
- **High risk:** mode and disclosure choices could diverge across tabs or failed loads. Current layer_switch.js changes storage before loading CSS, silently removes failed replacements, and loses the current stylesheet ID. Stage 3 owns rollback, timeout, request ordering, and recovery before page additions depend on switching.
- Long metadata could overwhelm phone layouts. Existing Gallery tiles carry image dimensions, author/date, and source context. Music already renders row metadata. Extend these surfaces compactly; do not duplicate controls or fetch provider metadata.
- Crew aggregates people by username_token while public identity evidence exists per profile. Reuse approved profile data in one bulk read, group by the existing token, and link to canonical profile pages. Do not infer identities from display names or add schema.

Stages are ordered and independently reviewable, each targeted within about one hour. Commit each verified stage with its summary before advancing. If a stage cannot fit, stop and revise this plan before dependent work; eight stages is the cycle ceiling.

## Stage 1 — Initial expansion through real page entry

**Estimate: 0.14**

- Goal: remembered advanced mode opens designated public disclosures before paint.
- Dependencies: Approved Step 3 and its verified commit; approved planning history intact.
- Expected changes: extend the existing head reconciliation bootstrap with the designation and initial expansion contract. Observe designated nodes as parsing/insertion occurs; retain each node's previous state. Add conditional designations to Activity, Records, public-key technical details, and completed Post analysis. Excluded child disclosures stay untouched.
- Verification approach: LayerSettingTest plus tests/browser/layer_switch.mjs. Sample the actual page's earliest frames with advanced remembered, storage/cookie disagreement, blocked localStorage, delayed deferred scripts, nested and inserted content. Assert flag-off HTML parity and no secret/menu expansion. This stage owns the initial browser fixtures used later.
- Estimate details: stage work; driver: pre-paint lifecycle; uncertainty: parser timing and existing inline scripts.
- Risks or open questions: observer initialization must not depend on the later π node. Validate under delayed parsing before proceeding; preserve ordinary manual operation when scripts are unavailable.
- Canonical components/API contracts touched: templates/layout.php, TemplateRenderer.php, LayerSetting.php, and the four existing disclosure partials. Extend the existing contract; add no independent mode or equivalent component.

## Stage 2 — Switching and manual disclosure choices

**Estimate: 0.16**

- Goal: activation opens every designated disclosure; deactivation preserves deliberate choices.
- Dependencies: Stage 1 verified and committed.
- Expected changes: extend layer_switch.js to coordinate with the initial bootstrap. Track automatic writes separately from user changes, accounting for coalesced native toggle events. On activation open all designated nodes, including nested nodes. On deactivation restore prior states only where users have not subsequently changed them. New designated nodes adopt the currently applied mode. Cross-tab updates act only on actual mode changes; beginner changes and unrelated storage events do not reopen sections.
- Verification approach: browser flow covering manual open/close, repeated activation, keyboard summary use, insertion/removal, nested disclosures, and two tabs. Confirm focus, scroll, drafts, and playback survive. Extend LayerSettingTest only for affected server contracts.
- Estimate details: stage work; driver: automatic/manual state ownership; uncertainty: native toggle event coalescing.
- Risks or open questions: stale node state could override the user. Validate rapid interaction and discarded nodes before proceeding; keep state scoped to this page visit.
- Canonical components/API contracts touched: layer_switch.js, existing head bootstrap, native details/summary, browser layer fixture. No new persistence format.

## Stage 3 — Bounded switching and recovery

**Estimate: 0.18**

- Goal: failed switching ends in useful recovery without losing the working view.
- Dependencies: Stage 2 verified and committed.
- Expected changes: retain the working sheet and its identifier until replacement succeeds. Bound loading to 10 seconds; discard failed/stale sheets and make the latest request authoritative. Apply disclosure and Calendar state after successful switching. Restore the previous setting only if this request still owns the current choice; never roll back a newer tab's setting. Retry repeats the requested change; Reload uses the ordinary page. Cover initial stylesheet failure with an early failure signal and later recovery rendering. A page receiving a newer shared setting retains its old view on failure and offers Retry to adopt the shared setting.
- Verification approach: abort CSS, delay beyond timeout, alternate rapid clicks, simulate another tab during failure, then retry. Verify the last sheet remains addressable, controls still work, and initial failures show recovery. Deny clipboard access and preserve manual copying.
- Estimate details: stage work; driver: concurrent load/storage recovery; uncertainty: initial failure capture. Validate this path first within the stage.
- Risks or open questions: no success claim before application; Details must exclude cookies/tokens and identify step, error/event, wait, browser, online state, and tab/app conditions. CSS link errors may lack HTTP status; state that honestly.
- Canonical components/API contracts touched: layer_switch.js and layout.php. Reuse the native disclosure/copy pattern in push_preferences.js and preferences.php; do not extract an unrelated diagnostics framework.

## Stage 4 — Gallery and Music information

**Estimate: 0.12**

- Goal: π adds useful image and track context through the ordinary public lists.
- Dependencies: Stage 3 verified and committed.
- Expected changes: on Rap Club only, extend the existing Gallery tile caption with dimensions, author/date, and source context; preserve the existing link and image description without nested links. Add missing original track source information in Music; retain existing author/date rather than duplicate them. Scope presentation through existing profile/renderer contracts. No provider calls, duration guessing, or new fields.
- Verification approach: ./v3 test --smoke LayerSettingTest GalleryPageTest MusicPageTest MusicMediaEmbedTest. Browser-check both lists with long values, missing metadata, multiple pages, and active playback at phone/desktop widths. Inspect other profiles' shared rows for unchanged output.
- Estimate details: stage work; driver: extending existing metadata surfaces; uncertainty: caption height and player-specific row hiding.
- Risks or open questions: Music's collapsed media card currently hides some row metadata. Keep new advanced information readable without automatically opening the player. Confirm Gallery bounds and no overflow before proceeding.
- Canonical components/API contracts touched: RecentPageController.php, RecentPostRepository.php, gallery.php, MusicPageController.php, music.php, thread_row.php, existing gallery/row styles. Reuse metadata formatters and tile structure.

## Stage 5 — Calendar information and preference independence

**Estimate: 0.10**

- Goal: advanced mode shows event titles/state on phone calendars and opens available subscription details.
- Dependencies: Stage 4 verified and committed.
- Expected changes: use existing titles, state labels, feed availability, and Subscribe disclosure. Compute the displayed title state from advanced mode plus the existing title preference before paint. π must never rewrite that preference. Returning to base restores the ordinary preference; existing Show titles remains coherent and usable. Designate Subscribe only for the Rap Club addition when both relevant flags are enabled.
- Verification approach: ./v3 test --smoke LayerSettingTest CalendarPageTest CalendarIcsTest. Browser-check feed on/off, preference on/off, mode changes from another tab, manual Subscribe closing, long titles, empty days, and no scripts. Confirm other profiles retain their existing title behavior.
- Estimate details: stage work; driver: two independent view settings; uncertainty: existing Calendar initialization timing.
- Risks or open questions: avoid two conflicting title controls and avoid late caption changes. Validate the effective-state behavior before further markup work.
- Canonical components/API contracts touched: calendar.php, CalendarPageController.php only if existing data wiring needs it, existing calendar styles and switch lifecycle. No separate Calendar mode or feed implementation.

## Stage 6 — Crew identity evidence

**Estimate: 0.12**

- Goal: advanced Crew rows show the person's public profile identifiers and canonical evidence links.
- Dependencies: Stage 5 verified and committed.
- Expected changes: enrich Rap Club directory data using existing approved profile fields in one bulk read, grouped by username_token. Reuse profile identifiers and links to profile pages that already expose identity/approval evidence. Support multiple approved keys without pulling private/pending details into the public directory. Show compact wrapping details using existing identity styling.
- Verification approach: ./v3 test --smoke LayerSettingTest UsersDirectorySortTest ProfilePublicDetailsTest PresentationProfileMatrixTest. Exercise guest and approved views, multiple identities, retired/unapproved keys, empty list, search/sort, and long identifiers. Inspect query count for one additional bulk read rather than a per-person query.
- Estimate details: stage work; driver: identity grouping and visibility; uncertainty: exact approved/retired evidence already selected.
- Risks or open questions: validate that the enrichment matches the directory's existing approved-user policy. No unbounded approval history read; canonical profile links provide deeper evidence.
- Canonical components/API contracts touched: ProfilePageController.php, ProfileRepository.php, users.php; reuse username.php/profile evidence links and existing account styles. No read-model schema or authorization changes.

## Stage 7 — About information and durable documentation

**Estimate: 0.07**

- Goal: advanced About gives concise, available paths into public records, portability, and contribution.
- Dependencies: Stage 6 verified and committed.
- Expected changes: extend the existing Rap Club editorial content contract and About rendering with a compact advanced section. Reuse working source/backup/contribution/agent destinations according to their existing availability checks. Preserve club contact/event content. Update layer inventory, concept, progressive disclosure guidance, and UI audit for delivered behavior; record verification limitations explicitly.
- Verification approach: ./v3 test --smoke LayerSettingTest ProfilePresentationContentTest PresentationProfileMatrixTest. Browser-check short About in both modes, agent/backup feature availability, and beginner on/off through direct entry. Follow each new link; check other profiles and flag-off rendering.
- Estimate details: stage work; driver: conditional editorial integration; uncertainty: links available under each feature combination.
- Risks or open questions: disabled links and redundant prose would undermine the addition. Use concise link labels and existing feature checks; do not introduce new navigation destinations.
- Canonical components/API contracts touched: ProfilePresentationContent.php, AboutPageController.php, TemplateRenderer.php where availability is already supplied, about.php, and the named documentation. Reuse existing editorial and disclosure contracts.

## Stage 8 — Integrated verification and review handoff

**Estimate: 0.18**

- Goal: demonstrate the complete ordinary journey and record the remaining release/real-device checks.
- Dependencies: Stages 1–7 verified and committed.
- Expected changes: complete regression fixtures, integrated browser checks, UI audit evidence, implementation summary, and study closeout. Keep any corrections within approved scope; material behavior changes return for approval.
- Verification approach: run ./v3 test --smoke LayerSettingTest GalleryPageTest MusicPageTest MusicMediaEmbedTest CalendarPageTest CalendarIcsTest UsersDirectorySortTest ProfilePublicDetailsTest ProfilePresentationContentTest PresentationProfileMatrixTest FastNavigationLayoutTest. Run CHROMIUM_PATH=/usr/bin/google-chrome node tests/browser/layer_switch.mjs. If new assertions touch additional existing classes, include those affected classes only. Full suite is not run.
- Estimate details: stage work; driver: cross-page/theme/state verification; uncertainty: real iPhone availability and production acceptance.
- Risks or open questions: phone emulation cannot establish real Safari behavior. Record it pending and supply a concrete replay: open Rap Club, activate π, inspect all five pages and Records/Activity, close one disclosure, switch off/on, reload, and revisit after clearing localStorage while retaining the cookie. Verify success and CSS-failure retry; keep production acceptance pending until observed.
- Canonical components/API contracts touched: existing layer browser flow and fixtures, affected tests, UI audit, concept/reference docs, cycle summary/ledger/debug log. No new test framework or dependency.

Verify phone 375px and desktop 1280px on all affected pages. Inspect Underground and Underground Dark, plus a neutral theme; check all Rap Club permitted themes for metadata overflow and readable π states. Include real content, empty and missing data, expanded long details, guest/member differences, keyboard focus, no-script fallback, retained playback/drafts, and cache/static parity across layer cookies. Exercise another enabled profile and flag-off shared consumers. Runtime tables/schema, migrations, and dependency additions are inapplicable because none are planned. Static publication/deployment rendering is affected: compare live and generated page output before release.

Final review: inspect the intended diff, changed dependency inventory (expected zero), unauthorized scope, component duplication, and document links. Record exact passed/failed/pending checks and artifacts in the summary. Local verification, open PR, merge/deploy, real Safari acceptance, and study acceptance are distinct statuses. Do not claim the whole release complete while required external acceptance remains pending.

## Study checkpoint and approval

Step 3 handoff: 2026-12-06 UTC; scope v1/B; original baseline 6c15b8a0d7b8b2e6e9626b57b2e15d0d828fb813; R1/P2; Codex single exposed rater. R1 hashes reverified. Pristine intake remains missing.
Projection: 0.90 → 0.95, new understanding of initial-load failures and storage/request rollback. Original Step 1/2 projections remain intact. Stage estimates are independent stage-work annotations, not additive cycle forecasts or measurements. Stage 1 owns shared fixture setup; Stage 8 owns integrated evidence and closeout. Prior planning and inspection remain part of the cycle projection.
Planning verification: approved history verified; isolated Chromium feasibility probe passed; local links, whitespace, and git diff --check passed. Product tests and full suite not run at this planning handoff. No application files changed. Real Safari and runtime implementation remain unverified.
Next: wait for Approved Step 3. On approval, commit and verify this plan and its authorized bookkeeping before Step 4 setup. No implementation has begun.

*— Codex · 2026-12-06 UTC*
