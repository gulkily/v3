> **Feature plan:** [Step 1](./loose_elements_step1_solution_assessment.md) · [Step 2](./loose_elements_step2_feature_description.md) · [Step 3](./loose_elements_step3_development_plan.md) · [Step 4](./loose_elements_step4_implementation_summary.md) · [Inventory](./loose_elements_inventory.md)

# Step 4: Implementation Summary — Everything inside a module

Cycle: `v3/loose_elements`; Mode: staged
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./loose_elements_debug_log.md)
Effort study: `railspike-effort` / `v3/loose_elements`; host ledger [loose_elements.md](../effort_ledger/loose_elements.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.80** (Step 4 entry: Step 3 projection reaffirmed, 2026-12-20)
Storage changes: none
Branch: `feat/loose_elements`. Planning commits: Step 1 `ebfacb9e1`, Step 2 `1ed1fd2a5`, Step 3 `3785f1592`.

## Stage 1 - Loose-elements guard

**Original estimate: 0.15**
**Retrospective: 0.15**

- Changes:
  - New `tests/browser/loose_elements.mjs`. It checks this checkout's local instance and, with `LOOSE_SEED=1`, seeds it with a throwaway GPG key: threads, a reply, an event, an image, a `#pinned` thread and 52 filler threads for a second page. It makes that key root with `./v3 approval seed`.
  - It walks guest and operator, π off and on, at the chosen themes and widths, opens every `<details>`, and exits 1 on any loose element.
  - The allowlist has one entry: Zen strip thumbnails (images; framing them is a design call).
  - One line in `CONTRIBUTING.md` (browser tests).
  - Inventory gains a "Found by the guard" section.
- Verification:
  - Base run (`LOOSE_SEED=1 LOOSE_THEMES=glossdark LOOSE_WIDTHS=1280`) reported 99 loose element groups on 23 routes. That covers every inventory item plus new finds: the Pinned and Latest labels, board page links, the empty tag state, and Recent's Next link.
  - The pagination-error state is dead code (`paginationError` is always null), so it isn't seeded.
- Notes: a `FrontendTestServer`-style fixture wasn't used: it serves one router, not the full app. The guard follows the `docs_landing.mjs` pattern (a running instance named by an environment variable) instead.
- Estimate details: original scope as planned; uncertainty about the fixture resolved by seeding through `quill.py`.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*

## Stage 2 - Account title and Advanced in frames

**Original estimate: 0.10**
**Retrospective: 0.08**

- Changes:
  - `identity.css`: on the Account page, the title header and the Advanced disclosure get the same frame as the account groups (line, panel, rounded corners, row-height summary, inset body).
  - Word97, Chicago and Midnight had already done this per theme; their duplicated layout rules are removed. Their own colours, title bars and bevels stay.
  - No template change: the title gets a frame of its own instead of moving into the identity card. That card has guest and member variants, and three themes already draw the header as a window title bar above it.
- Verification:
  - Guard on `/account/key/`: 0 loose in Gloss Dark and Vaporgeist at 1280 and 390, guest and operator, π off and on; 0 in Word97, Chicago, Midnight, Ochre, Bubblegum and Light at 1280.
  - Screenshots with only Advanced open (the reported view) in six themes, checked by eye.
  - `./v3 test --smoke ProfilePublicDetailsTest Word97ThemeCoverageTest`: 533 run, 533 passed.
  - `tests/browser/account_states.mjs` passed. Full suite not run.
- Notes: deviation from the plan's wording (title in its own frame rather than inside the identity card), same outcome.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
