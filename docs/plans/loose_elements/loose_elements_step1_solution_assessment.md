> **Feature plan:** [Step 1](./loose_elements_step1_solution_assessment.md) · [Step 2](./loose_elements_step2_feature_description.md) · [Step 3](./loose_elements_step3_development_plan.md) · [Step 4](./loose_elements_step4_implementation_summary.md) · [Inventory](./loose_elements_inventory.md)

# Step 1: Solution Assessment — Everything inside a module

Cycle: `v3/loose_elements`; Mode: staged
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./loose_elements_debug_log.md)
Effort study: `railspike-effort` / `v3/loose_elements`; host ledger [loose_elements.md](../effort_ledger/loose_elements.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.70**
Storage changes: none
Feedback: no matching item found in `docs/feedback/items/`
Status: Approved Step 1 (2026-12-20, A + C as recommended; the two open questions unanswered, carried to Step 2 with defaults).

## Original Query

There are still a lot of page elements that are not inside of a module, which looks off or bad depending on theme. Let's make a comprehensive list of these and a plan to fix them, please.

(Sent with a screenshot of the Account page: the Advanced section, Sign-in check, View profile, Keys, Link a public key and Storage and privacy sit on the page background.)

## Problem Statement

About 20 kinds of element on 14 pages sit on the page background, where textured or dark themes make them look unfinished; the full list is in the [inventory](./loose_elements_inventory.md).

## Concepts touched

- Card (module): used unchanged in A, B and C.
- List toolbar (`board_toolbar`, `board-filter`, `board-sort`): changed in A and B.
- View query footer and beginner shortcuts (π layer): changed in A and B.
- UI check scripts (`tests/browser/`): new guard in C.

## Option A — Fold each loose element into the card it belongs to

**Estimate: 0.55**

Each element moves inside the module it serves. A list's toolbar becomes the top row of the list's card and its View query footer the bottom row; the beginner shortcuts join the composer card. Back links and follow-on links move into the card they lead from or to. Account and Themes titles go inside their first card, as Tools pages already do. The Account Advanced section becomes one card. Agents' empty state moves into its own card. Search becomes a card holding the box and its results.

- Matches the pattern most pages already follow; no new look to design.
- Shared partials carry most of it: the toolbar, the footer and the shortcuts fix seven pages.
- Pages with a list card and a separate toolbar need small markup moves on each page.
- Driver: about 14 templates plus checks in several themes. Uncertainty: the board's π toolbar inside the list card may crowd a phone.

## Option B — Give each loose piece its own slim module

**Estimate: 0.35**

Leave the markup where it is and give the shared loose pieces (toolbar, shortcuts, query footer, zoom buttons, link lines) a slim framed strip in `site.css`, so each becomes a small module of its own.

- Fewest moves; one CSS change covers many pages.
- Stacks of strips (toolbar strip, then card, then footer strip) look busier than one card.
- Themes that style `.card` would need to style the strips too, or they drift apart.
- Driver: CSS across 23 themes. Uncertainty: how each theme takes a new framed surface.

## Option C — A guard that names loose elements

**Estimate: 0.25**

Turn the script behind the inventory into `tests/browser/loose_elements.mjs`: it opens the main pages in a few themes, opens every disclosure and π, and lists any visible element with no module around it. Run by hand like the other browser checks, with a short list of allowed exceptions.

- Stops new loose elements from creeping back.
- Makes "done" checkable for A or B.
- Fixes nothing by itself.
- Driver: seeding the pages it needs. Uncertainty: false alarms from decorative elements.

## Recommendation

**A + C** (estimate 0.70). A gives each page one coherent card per job; C keeps it that way. Use B's strip only where nothing exists to fold into (if any page turns up like that).

It splits well into vertical slices, each shippable alone: the Account page (the reported case), the list toolbar family with the footer and shortcuts, the one-off links, titles, empty state and zoom buttons, then the guard. If you'd like these tracked as an epic checklist, say so. The Browser check page's missing site layout is a separate one-shot.

Questions that change the plan:
1. Board toolbar: inside the list card's top row (A), or its own strip above it (B)?
2. Back links ("Back to thread", "Back to Tags | Back to Board"): move into the card, or remove them, since the nav and browser Back already cover them?

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
