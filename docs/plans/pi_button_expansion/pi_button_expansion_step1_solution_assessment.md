> **Feature plan:** [Step 1](./pi_button_expansion_step1_solution_assessment.md) · [Step 2](./pi_button_expansion_step2_feature_description.md) · [Step 3](./pi_button_expansion_step3_development_plan.md) · [Step 4](./pi_button_expansion_step4_implementation_summary.md)

Debug mode: enabled (project marker present).
Effort study: railspike-effort / v3/pi_button_expansion; standing P2 enrollment; [ledger](.././effort_ledger/pi_button_expansion.md).
Extended estimates: enabled.
**Cycle estimate: 0.90**
Status: Step 1 draft; discussion only; no implementation authorized.
Storage changes: none in any proposed option.

# Pi button expansion: solution assessment

## Original Query

So there are a couple of things we want to do with this button.

a) If it is available, whenever it is pressed, all the extra advanced expandos on the page are automatically expanded.

b) Whatever pages don't have a lot or any change from the button, we want to add stuff to the page that surfaces extra information that can be shown with the buttons.

Let's write Step 1 as a way of beginning the conversation for this.

Unless you have any questions before we do that?

## Problem and current behavior

π reveals advanced sections, but their disclosures stay closed, and several main pages gain little beyond the shared navigation and theme controls.

The [existing inventory](.././layered_interface/layered_interface_base_inventory.md) and [layer concept](../../concepts/layer_setting.md) establish two independent switches. This proposal changes advanced behavior; beginner remains independent.

Feedback search: no matching item found under docs/feedback/items/ for π, pi button, layered interface, or advanced expansion.
Concepts touched: [Layer setting](../../concepts/layer_setting.md), proposed change; progressive disclosure, existing shared guidance to extend explicitly for π.

## Option A — Expansion plus one page

**Estimate: 0.50**

Storage changes: none.

Make π open every designated advanced disclosure on the current page. Add useful advanced information to Gallery first, the Rap Club home page. Keep a candidate inventory for other pages, without treating them as delivered. Gallery could expose image dimensions and post context using existing records.

- Advantage: delivers both requested behaviors through one ordinary journey, with a small review surface.
- Tradeoff: Calendar, Music, Crew, and About still await later work. Gallery data availability and phone density need validation.

## Option B — Expansion plus the main Rap Club pages

**Estimate: 0.90**

Storage changes: none.

Combine automatic expansion with a deliberate information pass across Gallery, Music, Calendar, Crew, and About. Choose a small, useful addition for each page from existing data. Reuse existing advanced sections on Board, thread, and item pages. Inventory account and message pages separately before extending them.

- Advantage: π becomes consistently useful across the main public destinations.
- Tradeoff: requires agreement on each addition and broader phone, theme, and shared-template verification. The candidate list below is provisional.

## Option C — Every page with π

**Estimate: 1.40**

Storage changes: none; any newly discovered storage need requires a separate decision.

Inventory every route where π appears, including account, messages, and Tools. Add meaningful advanced information wherever the difference is small. Apply the same expansion policy throughout. Do not pad pages just to produce a visible change; document pages where no useful addition exists.

- Advantage: follows the broadest reading of “whatever pages.”
- Tradeoff: the route and permission surface exceeds a comfortable single cycle. Split public pages from account, messages, and Tools before planning implementation.

## Recommendation and discussion points

Recommend B as the first release, with these candidate additions for discussion:

| Page | Useful information π could reveal |
| --- | --- |
| Gallery | Image dimensions and source post context beside each tile. |
| Music | Original track URL, who shared it, and when; retain ordinary playback controls. |
| Calendar | Event titles and existing event state on the month view; consider opening Subscribe. |
| Crew | Public identity evidence and links to existing profiles or approval history. |
| About | Existing material about the site's public records, portability, and ways to contribute. |

These are candidates, not approved content or promises of available fields. Avoid invented statistics, duplicated explanations, and empty technical panels.

Three behavior decisions need discussion before Step 2:

- **Pressing π:** recommend opening advanced disclosures when turning advanced on. Does “whenever” also mean opening them on the press that turns advanced off?
- **Returning to a page:** recommend that remembered advanced mode opens its designated disclosures on arrival too. Users can then close individual disclosures.
- **Turning advanced off:** recommend preserving manual choices and undoing only automatic expansion where the disclosure remains visible. Advanced-only sections hide as today.

“Advanced disclosures” needs an explicit inventory. Activity and Records are clear examples. Menus, folded replies, editors, private-key reveals, and sensitive controls must retain their deliberate interactions unless separately chosen. Whether diagnostic Details should participate remains a review question.

## Reuse, completion, and risks

Reuse: [LayerSetting](../../../src/ForumRewrite/View/LayerSetting.php), [switch script](../../../public/assets/layer_switch.js), and [layout](../../../templates/layout.php) own the existing behavior. Extend their contract instead of adding another mode. Reuse [Activity](../../../templates/partials/thread_activity_drawer.php), [Records](../../../templates/partials/post_records.php), and the [disclosure guidance](../../reference/progressive_disclosure.md). Page candidates come from existing Gallery, Music, Calendar, Users, and About templates under templates/pages/.

Keep shared HTML static and decide initial presentation before paint. π changes presentation, never authorization. Other sites with the flag off must retain existing behavior; decide which additions are Rap Club specific before implementation.

Completion: enter through ordinary navigation, press π, see useful information with designated disclosures already open, and switch back without losing work. Verify remembered state, tab synchronization, keyboard use, phone overflow, and loading additional content. Preserve no-script reading and manual disclosure controls; automatic no-script expansion needs explicit feasibility assessment. A failed stylesheet load must offer an honest retry with copyable details and a timeout, rather than silently leaving the wrong view.

Main risks: excessive page height, unintended sensitive reveals, lazy sections triggering expensive work, and conflicts with manual disclosure state. Validate these before dependent implementation. Inspect existing page payloads and read-model fields before promising new information; no schema or dependency additions are proposed.

## Study snapshots and handoff

Cycle: v3/pi_button_expansion; scope v1; baseline 6c15b8a0d7b8b2e6e9626b57b2e15d0d828fb813; reference R1; protocol P2.
Intake: pristine checkpoint missing. The earlier familiarization and this request's source inspection preceded the first rating; no prospective intake score is reconstructed.
Step 1 handoff: 2026-12-06 UTC; Codex, single exposed rater; recommended B total projection 0.90. Options A 0.50 and C 1.40 are independent alternatives, not additive. R1 source hashes verified against the frozen host snapshots. B exceeds the composer-declutter reference because disclosure state and five public destinations need coordinated verification. Exact information choices remain uncertain; revise the projection when those are fixed.
Acceptance: pending; no implementation, measured effort, or completed outcome claimed.
Verification: source and document review passed; local links and whitespace checked, including git diff --check. Only the three authorized draft documents are present as changes. Runtime and full test suites were not run. This step authorizes only this assessment, its debug log, and cycle ledger. Review and revise here; wait for Approved Step 1 before committing or drafting Step 2.

*— Codex · 2026-12-06 UTC*
