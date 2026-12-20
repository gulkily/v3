> **Feature plan:** [Step 1](./loose_elements_step1_solution_assessment.md) · [Step 2](./loose_elements_step2_feature_description.md) · [Step 3](./loose_elements_step3_development_plan.md) · [Step 4](./loose_elements_step4_implementation_summary.md) · [Inventory](./loose_elements_inventory.md)

# Step 3: Development Plan — Everything inside a module

Cycle: `v3/loose_elements`; Mode: staged
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./loose_elements_debug_log.md)
Effort study: `railspike-effort` / `v3/loose_elements`; host ledger [loose_elements.md](../effort_ledger/loose_elements.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.80**
Storage changes: none
Feedback: no matching item in `docs/feedback/items/`
Approved: Step 1 `ebfacb9e1`, Step 2 `1ed1fd2a5`, both on `feat/loose_elements`.
Status: Approved Step 3 (2026-12-20).

## Completion Contract

- **Normal entry:** each inventory page from the nav, as a guest and as the operator, with π off and on, at 1280 and 390 px.
- **End-to-end outcome:** `tests/browser/loose_elements.mjs` reports nothing outside a module on those pages in Gloss Dark and Vaporgeist. Screenshots in Word97, Ochre and Bubblegum are checked by eye. A list's toolbar, rows, page links and View query read as one card. The Account Advanced section is one card.
- **Required recovery:** revert the PR. No stored state, flags or records change.
- **Deployment / external:** none beyond a normal deploy. Other site profiles get a screenshot pass on Board and Users, since they share the partials.
- **Release condition:** PR open on `feat/loose_elements` with before/after screenshots and the guard's output. You review it in production.

## Key Risks

- **High risk: theme overrides break.** Word97, Chicago, Midnight, Bubblegum, Spearmint, Gloss and Ochre style `.board-toolbar`, `.board-filter`, `.board-sort` or `.thread-rows` directly. Wrapping these in a card can double borders or paint a panel on a panel. Early validation: Stage 3 screenshots in each of those themes. Mitigation: a single rule for a list inside a card (like the existing `.card > .thread-rows`), so themes inherit it.
- **Phone crowding.** A toolbar inside the card has less width at 390 px. Validate in Stage 3; the toolbar wraps inside the card.
- **Layer and first paint.** Moved controls must stay inside their π scope and beginner layer, and nothing may shift after paint. Validate with the existing `dialog_pi.mjs` and layer tests after Stages 3 and 4.
- **Guard noise.** Decorative pieces (π, doodles) can trip the check. Keep a short allowlist, with a reason per entry.

## Stage 1

**Estimate: 0.15**

- Goal: the guard exists and lists today's loose elements, so every later stage has a number to drive down.
- Dependencies: none.
- Expected changes: new `tests/browser/loose_elements.mjs`, carrying the audit rule from the inventory (visible text or control, no module ancestor in `<main>`). It opens every `<details>` and π. It uses a fixture instance seeded with threads, a reply, an event, an image, an approved operator key, an empty tag, a second page of threads, a pinned thread and a pagination error. Allowlist and themes are at the top of the file. Usage goes in the browser tests section of `CONTRIBUTING.md`.
- Verification approach: run it on the base commit; its output matches the inventory plus whatever the unseeded states add. Record any new finds in the inventory.
- Estimate details: driver: fixture seeding; uncertainty: whether `FrontendTestServer` or an existing router can serve the full app with an operator session.
- Risks or open questions:
  - Impact: a weak fixture hides states.
  - Early warning / validation: the empty board and page links must show in its screenshots.
  - Mitigation: seed through the same calls `quill.py` uses.
- Canonical components/API contracts touched: setup pattern from `tests/browser/floating_surfaces_opaque.mjs` and `account_states.mjs`; `tests/Support/FrontendTestServer.php`, or a router like `*_browser_router.php`.

## Stage 2

**Estimate: 0.10**

- Goal: the reported page. The Account title sits in the first card and Advanced becomes one card.
- Dependencies: Stage 1.
- Expected changes: `templates/pages/account_key.php` moves the title into the identity card's top row and gives the Advanced disclosure the card class. `account.css` and `identity.css` drop or adjust anything that styled Advanced as bare. Gloss, Chicago, Midnight and Word97 overrides of `.account-key-advanced` get rechecked.
- Verification approach: guard shows zero on `/account/key/` for guest and member; screenshot in Vaporgeist matches the reported view with everything framed; `account_states.mjs` and the account tests pass.
- Estimate details: driver: four theme overrides; uncertainty: the guest state's card order.
- Risks or open questions: the title inside a card changes the page's heading rhythm against other You-menu pages; compare with Sign-in check, which already does this.
- Canonical components/API contracts touched: `.card`; existing `account-card` and `account-group`.

## Stage 3

**Estimate: 0.15**

- Goal: Board and tag listings, where one card holds the beginner shortcuts, toolbar, rows, page links, empty or error state and View query.
- Dependencies: Stage 1.
- Expected changes: `templates/pages/board_list.php` and `board.php` wrap those parts in one card around the existing `.thread-rows`. The composer stays its own card. Add one `site.css` rule for the toolbar and footer inside a card, beside the existing `.card > .thread-rows` rule. Theme files that style these classes get adjusted only where the screenshots show doubling.
- Verification approach: guard zero on `/`, `/threads/`, `/tags/`, π on and off. Screenshots in all seven overriding themes at both widths. `dialog_pi.mjs`, `board_toolbar_align.mjs` and the board tests pass.
- Estimate details: driver: seven theme overrides; uncertainty: Zen strip and visitor intro placement.
- Risks or open questions: see Key Risks (themes, phone, layers).
- Canonical components/API contracts touched: `partials/board_toolbar.php`, `layer_shortcuts.php`, `listing_query_footer.php`, `page_navigation.php` (moved, unchanged); the `.card > .thread-rows` module pattern used by Messages and Unread.

## Stage 4

**Estimate: 0.10**

- Goal: people lists. Users, Waiting and a profile hold their tabs, sort and search inside the list card, with Manage access inside the profile card. Search holds its box and results in one card.
- Dependencies: Stage 3's rule.
- Expected changes: `templates/pages/users.php`, `users_pending.php`, `partials/users_tabs.php`, `username.php` and `board_search.php`.
- Verification approach: guard zero on `/users/`, `/users/pending`, `/user/<name>` and `/search` for both roles; member search and tab tests pass; 390 px screenshots.
- Estimate details: driver: four templates; uncertainty: the search page with no results.
- Risks or open questions: the profile tabs currently sit flush on the next card; the merged card must not lose the selected-tab look.
- Canonical components/API contracts touched: `board-toolbar`, `board-filter`, `.card`.

## Stage 5

**Estimate: 0.08**

- Goal: the remaining lists. Recent, Calendar, Gallery and Users carry their View query inside the card, and the gallery's zoom buttons sit inside its module.
- Dependencies: Stage 3's rule.
- Expected changes: the pages that include `listing_query_footer.php`, plus the Gallery template's placement of `ZoomButtons`.
- Verification approach: guard zero with π on for those pages; listing query tests pass.
- Estimate details: driver: several small templates; uncertainty: the Gallery grid's edge-to-edge images inside a card.
- Risks or open questions: the gallery may want images flush to the card edge; match the Zen strip's treatment.
- Canonical components/API contracts touched: `listing_query_footer.php`, `src/ForumRewrite/View/ZoomButtons.php`.

## Stage 6

**Estimate: 0.10**

- Goal: one-offs, decided per Step 2.
  - Moved into their card: Back to thread (post page), Back to Tags (tag page; Back to Board removed), Connect your agent, Browse community prompts.
  - "No agents yet." moves into its card, the Themes title into the first card, and the Backlog tabs, filters and count into its list card.
- Dependencies: Stage 1.
- Expected changes: `templates/pages/post.php`, `tag.php`, `agent.php`, `agent_start.php`, `themes.php`, `backlog.php`, `backlog_plans.php`, `backlog_start.php`.
- Verification approach: guard zero on those pages; backlog and agent page tests pass.
- Estimate details: driver: eight templates; uncertainty: Backlog's sticky Start bar.
- Risks or open questions: removing Back to Board is a navigation change. Mention it in the PR so you can veto it.
- Canonical components/API contracts touched: `.card`; Backlog's `board-filter`.

## Stage 7

**Estimate: 0.08**

- Goal: whole-site confirmation and the PR.
- Dependencies: Stages 2–6.
- Expected changes: allowlist finalized; inventory updated with outcomes; ledger, debug log, Step 4 summary and plans index updated.
- Verification approach:
  - Guard zero in both themes, both widths, both roles, π on and off.
  - Screenshots by eye in Word97, Ochre and Bubblegum, plus Board and Users on the Rap Club and QDB profiles.
  - `./v3 test --smoke` plus the tests named above. Full suite not run.
  - Final diff review against the boundary.
- Estimate details: driver: theme sweep; uncertainty: low.
- Risks or open questions: a theme that flattens cards (Ochre) may still read as loose. Record it rather than restyling the theme in this cycle.
- Canonical components/API contracts touched: none new.

## Concepts touched

- Card (module): now holds every list's controls; inventory entry updated to say so.
- List toolbar and View query footer: placement changed, markup unchanged.
- UI check scripts: new `loose_elements` guard.

## Study checkpoint

Step 3 handoff **0.80** (Step 2 was 0.75): the plan adds Backlog's controls and the theme sweep across seven overriding themes. Stage estimates aren't summed. Single exposed Claude rater.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
