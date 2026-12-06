> **Feature plan:** [Step 1](./pi_button_expansion_step1_solution_assessment.md) · [Step 2](./pi_button_expansion_step2_feature_description.md) · [Step 3](./pi_button_expansion_step3_development_plan.md) · [Step 4](./pi_button_expansion_step4_implementation_summary.md)

Debug mode: enabled; inherited from Step 1.
Effort study: railspike-effort / v3/pi_button_expansion; standing P2 enrollment; [ledger](../effort_ledger/pi_button_expansion.md).
Extended estimates: enabled.
**Cycle estimate: 0.90**
Storage changes: none.
Status: Step 2 draft; Step 1 approved and committed as f335b7e04 on plans/pi-button-expansion. Implementation remains unapproved.

# Pi button expansion: feature description

## Problem and user stories

π currently reveals advanced sections without opening their disclosures. Several main Rap Club pages reveal little useful information beyond shared controls.

- As a visitor, I want π to expose advanced information immediately so I can inspect it without opening each section separately.
- As a Rap Club participant, I want richer context on images, tracks, events, and people so I can explore their sources.
- As a returning visitor, I want my chosen mode applied on arrival so the page already looks ready to use.

## Core requirements

- Turning advanced on opens every designated advanced disclosure on the current page, including nested designated disclosures. Remembered advanced mode does the same before first paint. Later inserted designated disclosures follow the current mode.
- Users can close individual disclosures. Turning advanced off hides advanced-only sections and reverses automatic opening of any remaining visible disclosures. Preserve deliberate manual choices. Turning advanced on again opens all designated disclosures again.
- New public information serves a concrete purpose on each of Gallery, Music, Calendar, Crew, and About. Keep ordinary reading, posting, playback, and navigation available in base mode.
- Preserve independent beginner settings, cookie/storage reconciliation, tab synchronization, and shared static HTML. Other tabs apply expansion when their advanced mode changes; unrelated storage events must not reopen manually closed sections.
- π changes presentation only. Keep action menus, editors, folded replies, secret reveals, and diagnostic Details outside automatic expansion. Diagnostic Details remain closed initially under the existing error contract.

The approval of Step 1 carries forward its recommendation: “press” means activating advanced mode. Turning it off does not expand the page.

## Delivery scope

Work type: application change; Option B from approved Step 1.

Automatic expansion follows the existing feature flag on every site that enables it. New page information is specific to mitrapclub. Flag-off presentation remains unchanged. Shared components must offer this behavior without imposing Rap Club content on other profiles.

| Page | Required advanced information |
| --- | --- |
| Gallery | Image dimensions, author/date, and source post or thread context beside each tile. Preserve existing tile links and accessible image descriptions. |
| Music | Original track link, sharing date, and author context. Retain existing metadata where already visible; add only missing information. Do not invent duration or fetched metadata. |
| Calendar | Month-view event titles and existing event state, including on phones. Open Subscribe when its existing feed feature is available. Do not overwrite the separate remembered title preference. |
| Crew | Public profile identifiers and links to the existing identity/approval evidence for each person. Preserve multiple identities and existing visibility rules. No private approval data. |
| About | A compact advanced section linking to the site's public records, backup/portability, and contribution or agent entry points already available on that instance. Retain club contact and event information in base. |

On Board, thread, and item pages, reuse existing advanced content. Activity and Records participate in automatic expansion. An implementation inventory must identify any other eligible advanced disclosures before coding; matching every disclosure indiscriminately is outside scope.

Account, Messages, and Tools receive no new information in this release. No new destinations, external requests for metadata, dependencies, or storage changes are included. Empty pages show their existing honest empty state without filler panels.

Without JavaScript, π retains its cookie-and-redirect behavior and reveals advanced information. Native disclosures remain manually operable; automatic opening is a scripted enhancement. This is an explicit support boundary, not a claim of no-script automatic expansion.

Concepts touched: [Layer setting](../../concepts/layer_setting.md), changed; [progressive disclosure](../../reference/progressive_disclosure.md), extended with the explicit π exception for designated public details. Update the layer inventory, concept description, and affected UI audit entries alongside implementation.

## Shared component inventory

Reuse decisions:

- [LayerSetting](../../../src/ForumRewrite/View/LayerSetting.php), [layout](../../../templates/layout.php), [TemplateRenderer](../../../src/ForumRewrite/View/TemplateRenderer.php), and [layer_switch.js](../../../public/assets/layer_switch.js): extend the existing mode and initial presentation contract; no parallel setting or switch.
- [Activity](../../../templates/partials/thread_activity_drawer.php) and [Records](../../../templates/partials/post_records.php): reuse existing disclosures and content. Preserve their actions and authorization checks.
- [Gallery controller](../../../src/ForumRewrite/Http/RecentPageController.php) and [Gallery template](../../../templates/pages/gallery.php): existing tiles carry image dimensions and source post context. RecentPostRepository already supplies author labels and dates.
- [Music controller](../../../src/ForumRewrite/Http/MusicPageController.php) and [thread row](../../../templates/partials/thread_row.php): reuse source links and existing row metadata; extend the shared row only as required.
- [Calendar](../../../templates/pages/calendar.php): reuse event state, titles, Subscribe, and its existing title control; advanced mode adds a temporary view without replacing saved preferences.
- [Profile controller](../../../src/ForumRewrite/Http/ProfilePageController.php), ProfileRepository, [Crew directory](../../../templates/pages/users.php), and [person page](../../../templates/pages/username.php): reuse public identity and approval evidence. The directory needs access to existing profile data; it must not infer identity from a name alone.
- [About content](../../../src/ForumRewrite/ProfilePresentationContent.php) and [About template](../../../templates/pages/about.php): extend the existing profile content contract. The short Rap Club About currently omits the longer technical sections; do not copy another site's prose or hard-code unavailable links.

No new equivalent component is justified by the current inspection. Step 3 must verify data availability and bound query costs before selecting an implementation.

## Flow and completion boundary

1. Open a normal Rap Club page through site navigation with advanced off.
2. Press π. It lights up; useful advanced information appears, and designated disclosures open without another action.
3. Close a disclosure manually, continue reading, or navigate to another page. A newly loaded page follows remembered advanced mode.
4. Turn advanced off. The base presentation returns; drafts, playback, manual choices, and other preferences survive.
5. If switching fails, use the visible retry or reload action. A short message and closed, copyable Details identify the failed step and conditions. Every switch operation that can stall has a named timeout.

Completion requires the ordinary journey across the five pages plus Board, thread, and item disclosures. Release remains pending until the maintainer merges, deploys, and checks the result on the Rap Club site.

Known environment: mitrapclub with the flag enabled, especially phone browsing. Verify the button, expansion, and overflow in phone and desktop layouts. Record real iPhone Safari acceptance separately; Chromium emulation cannot establish Safari recovery.

## Risks and early validation

- Unexpected reveals or actions: review the eligible disclosure inventory before Step 3. Exclude secrets, editors, diagnostics, and action menus; opening content must never submit a form.
- State conflicts and first-paint shifts: validate remembered mode, local closing, other tabs, and Calendar's independent preference before finalizing Step 3. Retain static HTML and preserve focus and scroll through clicks.
- Excessive height or cost: inspect real Gallery and Crew payloads and long identifiers early. Keep metadata compact, contain overflow, and reuse bounded existing reads. No new per-row remote or unbounded history loads.
- Switch failure: validate the current stylesheet failure behavior early. Define bounded retry that keeps the last working view and manual disclosure controls usable, without silently claiming success.

## Success criteria and verification

All five public pages show the specified additional information in advanced mode using existing public data. Activity and Records open immediately on activation. Nested and newly inserted designated content follows the same rule. Manual closing persists until the next activation or page visit.

Verify flag on/off, basic/advanced, beginner on/off, empty/missing data, multiple identities, long values, keyboard controls, phone overflow, and affected themes. Exercise cross-tab changes, retained storage after a reload, no-script manual operation, and stylesheet failure/timeout/retry. Cover shared consumers on other profiles and confirm π never grants access or reveals secrets.

Implementation checks: smoke set plus affected tests only, including LayerSettingTest and the browser layer-switch flow. Record exact selections in Step 3. Full suite remains maintainer-run.

## Approval and study checkpoint

Authorization: user approved Step 1 on 2026-12-06. Verified approval commit f335b7e04 contains the assessment, organization/index changes, debug log, and cycle ledger. No implementation or later-step artifact was included.
Step 2 handoff: 2026-12-06 UTC; scope v1 clarified under B; original baseline 6c15b8a0d7b8b2e6e9626b57b2e15d0d828fb813; R1/P2; Codex single exposed rater. Total projection 0.90 reaffirmed. R1 hashes reverified; pristine intake remains missing. No measured effort or accepted outcome claimed.
Verification: document integrity, local links, and git diff --check passed. Application, browser, and full-suite tests were not run for this planning-only handoff. Runtime feasibility and acceptance remain pending.
Next: review this feature description. Wait for Approved Step 2 before committing it or drafting Step 3.

*— Codex · 2026-12-06 UTC*
