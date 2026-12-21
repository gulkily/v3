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

## Stage 3 - Board and tag lists as one card

**Original estimate: 0.15**
**Retrospective: 0.12**

- Changes:
  - `templates/pages/board_list.php`: one card (`card stack board-list__module`) holds the toolbar, beginner shortcuts, empty state, Pinned and Latest labels, rows, page links and View query. The composer moved above the card (or stays below it when the site puts it at the bottom), so it stays its own card.
  - The π scope moved from the section to the list card, since everything it reveals is in the list.
  - `templates/pages/tags.php`: the toolbar is the top row of the tags card.
  - `site.css`: inside the list card, the toolbar keeps 44 px clear of the π as a margin, so themes that frame the toolbar as a strip (Word97, Midnight, Chicago) don't run under it. Themes otherwise unchanged; their strip toolbars read as a toolbar inside a window.
  - `board.php` (card board, QDB) untouched: not in the inventory.
- Verification:
  - Guard on `/`, `/threads/`, `?view=all`, page 2, an empty tag, and `/tags/`: 0 loose in Gloss Dark and Vaporgeist at 1280 and 390, both roles, π off and on.
  - Screenshots checked by eye in nine themes (π off) and six (π on), plus 390 px in Gloss Dark and Word97.
  - Browser checks passed: `dialog_pi.mjs`, `board_toolbar_align.mjs` (23 themes, both widths), `compose_layout_stability.mjs`, `board_compose_focus.mjs`.
  - `./v3 test --smoke BoardListTest BoardListingQueryTest TagsIndexMemoryTest LocalAppSmokeTest`: 531 run, 531 passed. Full suite not run.
- Notes:
  - The composer now sits above the list's controls instead of between them and the rows. A pending new thread still lands at the top of the list (`browser_signing.js` looks for rows inside the composer's parent; checked by `board_compose_focus.mjs` publishing a thread).
  - The pagination-error branch is dead code, now inside the card too.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*

## Stage 4 - Users, Waiting, profile and Search

**Original estimate: 0.10**
**Retrospective: 0.16** (two browser tests already failing on the base commit had to be fixed)

- Changes:
  - `users.php`: the page section is the card (tabs, sort, search, rows, View query). "No members yet." is a plain line, since it's already inside the card.
  - `users_pending.php`: the section is the card holding tabs, feedback, the empty state and the table; the inner articles lost their own `card` class. The user-access cards (replaced keys, waiting for private access, access history) follow it as sibling cards in a stack instead of nesting inside it.
  - `username.php`: the tabs and the three panels share one card. Manage access moved into the person's head card.
  - `board_search.php`: the section is the card (box, results, empty state, page links).
  - `site.css`: the Users toolbar keeps clear of the π by margin, like the board.
- Verification:
  - Guard on `/users/`, `/users/pending`, `/user/<name>`, `/search` (empty, results, no match): 0 loose in both themes, both widths, both roles, π off and on.
  - Screenshots by eye in six themes.
  - `users_profile.mjs` passed. `./v3 test BoardSearchTest MembersOfflineSnapshotTest PersonIdentityOrderTest UserAccessTest UsersDirectorySortTest`: 19 run, 19 passed.
- Pre-existing failures fixed (both failed identically on `3785f1592`):
  - `board_search.mjs`: Engagify's nags (by design) covered the controls the test clicks. The test now blocks Engagify's nag script, so its layout is still checked.
  - `approval_review.mjs`: its fixture didn't load `failure_details.js`, which the real page does, so a failure threw instead of showing in the row. It now loads it, and its markup follows the new card. Both now pass.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*

## Stage 5 - Remaining View query footers and gallery zoom

**Original estimate: 0.08**
**Retrospective: 0.06**

- Changes:
  - `recent.php`: the section is the card (rows, empty state, page links, View query).
  - `gallery.php`: the image gallery's section is the card (zoom buttons, grid, empty state, page links, View query). The Zen meme gallery variant stays unframed, since its memes are cards themselves.
  - `calendar.php`: the months are separate cards, so View query gets a small π-only card of its own (the only place the Step 1 "strip" fallback was needed).
- Verification:
  - Guard on `/recent/`, `/calendar`, `/gallery/`: 0 loose in both themes, both widths, both roles, π off and on.
  - Screenshots with π on in six themes.
  - `./v3 test CalendarIcsTest CalendarPageTest GalleryPageTest ListingQueryTest RecentPostTest`: 46 run, 46 passed. `calendar.mjs` and `dialog_pi.mjs` passed.
- Notes: Users' View query was covered in Stage 4 (inside the Users card).

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*

## Stage 6 - One-offs

**Original estimate: 0.10**
**Retrospective: 0.14** (one Stage 5 regression in a test, a Word97 paragraph style, and the tag page's View query)

- Changes:
  - **Post page:** "Back to thread" is a one-line card. The post card is a shared partial, and the facts card above it is π-only, so there's no card to fold it into.
  - **Tag page:** "Back to Tags" moved into the title card under the heading. "Back to Board" removed (it repeats the nav), as Step 2 decided. View query got a small π-only card, since each thread is its own card.
  - **Agents:** the agents list section is a card, so "No agents yet." and the toolbar sit inside it. "Browse community prompts" moved into the prompts card, and "Connect your agent" into the prompts card on `/agent/`. Both carry `card-links`, so Word97 doesn't draw them as a document box (it styles a bare `.card > p`).
  - **Themes:** the title is a title card.
  - **Backlog:** Items/Plans tabs, sort and filter rows and the count line moved into the list card. On Plans they sit in a header card. On Start, the How tabs and the Backlog link moved into the prompt card (or the "Nothing to start" card).
  - Test updates for the intended layout:
    - `QuoteCardDisplayNumberTest` and `LocalAppSmokeTest`: Back to Tags is now above the threads.
    - `LayerSettingTest`: the back link's class.
    - `BoardListTest`: gallery class from Stage 5. That regression was missed in Stage 5, which didn't run `BoardListTest`.
- Verification:
  - Guard on `/agent/`, `/agent/start/`, `/tags/meta`, `/themes/`, `/backlog`, `/backlog/plans`, `/backlog/start?items=…` and a post page: 0 loose.
  - Screenshots in Vaporgeist and Word97.
  - `./v3 test QuoteCardDisplayNumberTest LayerSettingTest AgentsPageTest BacklogPageTest BacklogClaimsTest TagPaginationTest ThemeCatalogPageTest LocalAppSmokeTest PostActionThemeTest BoardListTest OfflineSnapshotPresentationTest`: 279 run, 279 passed.
  - `backlog.mjs` (368 theme/width cases) and `connect_agent_invite.cjs` passed.
- Notes:
  - In Word97 a title-only card draws as a title bar over an empty body (Themes, like the existing `#tag` title card). It's left as is.
  - The offline reader's own tag page still shows both back links; it's a separate renderer and wasn't in the inventory.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*

## Stage 7 - Theme sweep, checks and PR

**Original estimate: 0.08**
**Retrospective: 0.08**

- Changes:
  - Guard routes now include `/backlog/start`.
  - Inventory marked with outcomes; plans index, ledger and debug log updated.
- Verification:
  - Final guard on 24 routes: 0 loose in Gloss Dark and Vaporgeist at 1280 and 390, guest and operator, π off and on. Also 0 in Word97, Ochre and Bubblegum at 1280.
  - Screenshots checked by eye per stage in Gloss Dark, Vaporgeist, Word97, Chicago, Midnight, Ochre, Bubblegum, Spearmint, Gloss and Light.
  - Other site profiles: Board, Gallery/home and Users on Rap Club and QDB. Users is one card on both. Their boards use the card board (`board.php`), which this cycle didn't touch.
  - `./v3 test` (smoke set): 526 run, 526 passed. Per-stage named tests and browser checks are listed above. Full suite not run.
  - Final diff review: templates, `site.css`, `identity.css`, three theme files (duplicate rules removed), tests and plans. No storage, JavaScript or route changes.
- Follow-ups (not in this cycle):
  - **Card board:** Rap Club, QDB and the card view still show the beginner shortcuts (What's new / Most liked / ✕) on the page background.
  - **Browser check:** `/diagnostics/` has no site layout.
  - **Offline reader:** its tag page keeps both back links.
  - **Zen strip:** whether its thumbnails get a frame (allowlisted in the guard).

**Cycle retrospective: 0.85** (Step 3 projection 0.80): two pre-existing browser-test failures fixed in Stage 4, and one missed test run caught in Stage 6.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
