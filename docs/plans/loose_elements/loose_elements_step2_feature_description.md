> **Feature plan:** [Step 1](./loose_elements_step1_solution_assessment.md) · [Step 2](./loose_elements_step2_feature_description.md) · [Step 3](./loose_elements_step3_development_plan.md) · [Step 4](./loose_elements_step4_implementation_summary.md) · [Inventory](./loose_elements_inventory.md)

# Step 2: Feature Description — Everything inside a module

Cycle: `v3/loose_elements`; Mode: staged
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./loose_elements_debug_log.md)
Effort study: `railspike-effort` / `v3/loose_elements`; host ledger [loose_elements.md](../effort_ledger/loose_elements.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.75**
Storage changes: none
Feedback: no matching item in `docs/feedback/items/`
Approved Step 1: commit `ebfacb9e1` on `feat/loose_elements` (A + C).
Status: Approved Step 2 (2026-12-20, defaults as written).

## Problem

On 14 ZenMemes pages, toolbars, links, titles, an empty state and the Account page's Advanced section sit on the page background. On textured or dark themes they look unfinished next to the cards around them ([inventory](./loose_elements_inventory.md)).

## Decisions carried from Step 1

Step 1 was approved without answers to its two questions. These defaults apply unless you change them before approving Step 2:

1. **List toolbars go inside the list's module, as its top row.** That covers the filter, sort and tag controls, the beginner shortcuts, the Users tabs and search, and the profile tabs. The View query footer becomes the list's bottom row.
2. **Back links:** AGENTS.md favors removing UI text over moving it. Links that only repeat the main nav are removed ("Back to Board" on a tag page). Links that lead somewhere the nav doesn't move into their card: Back to thread, Back to Tags, Manage access, Connect your agent, Browse community prompts.

## User stories

- As a reader on any theme, I want every page to read as a set of finished panels so that the site looks deliberate rather than half-styled.
- As a member on the Account page, I want the Advanced section to look like the rest of the page so that it reads as part of my account, not leftover text.
- As the operator choosing a theme, I want themes to only need to style cards so that a new theme can't miss a stray toolbar or link.
- As a contributor adding a page, I want a check that names anything I left outside a card so that the problem doesn't creep back.

## Core requirements

- Every item in the inventory ends up inside a module, or is removed under decision 2. No item gets a new framed surface unless nothing exists to hold it.
- Controls keep their behavior and their layer. π-only controls stay π-only, beginner-only controls stay beginner-only, and first paint stays final.
- Each list keeps one module: toolbar, rows and query footer read as one card. This includes the empty and error states and the Pinned and Latest labels, which the seed didn't show.
- The guard opens the main pages in at least two themes, with disclosures and π open, and names anything visible outside a module. A short allowlist covers intended exceptions.
- Nothing changes on other site profiles (Rap Club, QDB, chouse, JetLAG) except through shared partials, and those are checked there too.

## Delivery scope

- Work type: application change (templates, `site.css` and theme CSS where a theme styles the affected classes) plus one new browser check under `tests/browser/`.
- Out of scope: the Browser check page's missing site layout (its own one-shot), Forte, new themes, wording changes beyond decision 2.

## Completion boundary

- Normal entry: open any inventory page from the nav, as guest and as operator, π off and on.
- End-to-end outcome: the guard reports nothing outside a module on the inventory pages in Gloss Dark and Vaporgeist at 1280 and 390 px. Screenshots are checked by eye in those themes plus Word97, Ochre and Bubblegum.
- Recovery: revert the PR. No stored state changes.
- Release condition: PR open with screenshots. You review it in production.

## Risks

- **Phone crowding:** a toolbar inside the list card leaves less width on a phone. Check at 390 px first; if it crowds, the toolbar wraps inside the card rather than moving back out.
- **Theme overrides:** some themes style `.board-toolbar`, `.board-filter` or `.thread-rows` directly. Grep the theme files before Step 3 and list each override to recheck.
- **Unseeded states:** the empty board, pagination, Pinned and Latest labels, and the error line weren't in the seed. The guard's fixture must include them, or they stay unverified.
- **Guard false alarms:** decorative elements (the π, page doodles) may trip the check. Keep the allowlist short, with a reason for each entry.

## Shared component inventory

- `.card` (`public/assets/site.css`): the module. Reused everywhere; no new card type.
- `.thread-rows` (board list box, own border and panel): extended so the toolbar and footer can sit inside the same module.
- `partials/board_toolbar.php`, `users_tabs.php`, `layer_shortcuts.php`, `listing_query_footer.php`: moved, not rewritten. Their markup and classes stay.
- `dialog_pi.php` / `data-pi-scope`: unchanged. Moved controls stay inside their π scope.
- `ZoomButtons.php`: placed inside the gallery's module.
- `tests/browser/floating_surfaces_opaque.mjs`: the model for the guard (site fixtures, every theme). The guard reuses its setup pattern.

## User flow

1. A member opens the Board: the shortcuts, toolbar, rows and View query sit in one card.
2. They open Users, then a profile: tabs and search sit at the top of the list card, and Manage access sits inside it.
3. They open Account and expand Advanced: Sign-in check, View profile and the key disclosures sit inside one Advanced card.
4. They switch themes in Preferences: nothing on these pages floats on the background in any theme.

## Success criteria

- The guard finds zero loose elements on the inventory pages in both themes and both widths, guest and operator, π on and off.
- The Account page in Vaporgeist, the reported screenshot, shows no text on the background below the title card.
- No behavior change: the smoke set plus the touched pages' tests pass. Layer and first-paint tests for the board, users and account still pass.

## Concepts touched

- Card (module): unchanged; now the only surface a page draws on.
- List toolbar and View query footer: moved inside the list module.
- UI check scripts: new guard `loose_elements`.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
