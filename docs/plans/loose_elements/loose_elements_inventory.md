# Loose elements inventory

**Outcome (2026-12-20, Step 4):** every item below is now inside a card or removed. See the [Step 4 summary](./loose_elements_step4_implementation_summary.md). Exceptions: the Zen strip thumbnails (allowlisted) and the items under "Related, not the same problem".

Companion to [Step 1](./loose_elements_step1_solution_assessment.md). Every visible element on a ZenMemes page that sits on the page background instead of inside a module (a card or other framed panel), found on 2026-12-20.

## How this was found

- Local instance at `f7421e1bd` (main), site profile `zenmemes`, almost every feature flag on, seeded with a few threads, a reply, an event, an image and an approved root key `ilyag`.
- Chromium visited 55 routes as a guest and as the signed-in operator, in Gloss Dark and Vaporgeist at 1280 px wide, and again in Gloss Dark at 390 px. A second pass opened every π. Every `<details>` was opened before checking, so content behind disclosures counts.
- An element is loose when it shows text or is a control, and no ancestor inside `<main>` has a background, a border on three sides, a shadow, or a card/dialog/panel class. A control with its own frame (a pill button, an input) still counts when nothing around it is a module.
- Every finding was checked against a screenshot. The same items came up in both themes and at both widths.

## Findings, grouped by shared cause

### 1. List toolbars: `board_toolbar`, `board-filter`, `board-sort`

One shared family; fixing the partials fixes most pages.

| Page | Loose element | Source |
| --- | --- | --- |
| Board `/`, `/threads/` (π on) | All / Liked filter, Sort, Tags filter | `partials/board_toolbar.php` |
| Tags `/tags/` (π on) | All / Liked, Sort, Tags link | `partials/board_toolbar.php` |
| Users `/users/` | Members / Waiting tabs, Sort, search box | `pages/users.php`, `partials/users_tabs.php` |
| Waiting `/users/pending` | Members / Waiting tabs | `pages/users_pending.php`, `partials/users_tabs.php` |
| Profile `/user/<name>` | Threads / Replies / Identities tabs (sit flush on the next card) | `pages/username.php` |
| Search `/search` | Search box and button | `pages/board_search.php` |
| Backlog `/backlog` (also `/backlog/plans`, `/backlog/start`) | Items / Plans tabs, sort row, filter rows, count line | `pages/backlog.php`, `backlog_plans.php`, `backlog_start.php` |

### 2. Beginner shortcuts: `layer_shortcuts`

| Page | Loose element | Source |
| --- | --- | --- |
| Board `/`, `/threads/` (π off) | What's new / Most liked pills and the ✕ | `partials/layer_shortcuts.php` |

### 3. View query footer: `listing_query_footer` (π layer)

| Page | Source |
| --- | --- |
| Board, Recent, Calendar, Gallery, `/tags/<tag>`, Users | `partials/listing_query_footer.php` |

### 4. Navigation and follow-on links under or above a card

| Page | Loose element | Source |
| --- | --- | --- |
| Post `/posts/<id>` | Back to thread | `pages/post.php` |
| Tag `/tags/<tag>` | Back to Tags / Back to Board | `pages/tag.php` |
| Profile `/user/<name>` (operator) | Manage access | `pages/username.php` |
| Agent prompts `/agent/` | Connect your agent | `pages/agent.php` |
| Agents `/agent/start/` | Browse community prompts | `pages/agent_start.php` |

### 5. Empty state outside its card

| Page | Loose element | Source |
| --- | --- | --- |
| Agents `/agent/start/` | "No agents yet." (above the Connect card) | `pages/agent_start.php` |

### 6. Page titles outside the first card

| Page | Loose element | Source |
| --- | --- | --- |
| Account `/account/key/` | "Account" heading | `pages/account_key.php` |
| Themes `/themes/` | "Themes" heading | `pages/themes.php` |

Most other titled pages (Tools pages, Activity, Sign-in check) already put the title inside the first card.

### 7. Account page Advanced section

All of `details#key-advanced` and what it holds (the part in the reported screenshot), source `pages/account_key.php`:

- Advanced summary ("Keys, linking, storage")
- Sign-in check and View profile links
- Keys disclosure: public key label, Copy, key viewer; Private key disclosure: warning, viewer, Restore Private Key, Test lost-key recovery
- Link a public key disclosure: label, textarea, Link identity
- Storage and privacy disclosure: identity hint lines, status line, the "This browser / Server" list

The cards above it (identity, Name/Fingerprint, Save a copy / Use a key) and the remove bar below it are already modules.

### 8. Gallery zoom buttons

| Page | Loose element | Source |
| --- | --- | --- |
| Gallery `/gallery/` | Zoom out / in buttons (and the page π beside them) | `src/ForumRewrite/View/ZoomButtons.php` |

## Found by the guard (Stage 1, 2026-12-20)

States the first seed didn't have, found by `tests/browser/loose_elements.mjs`:

| Page | Loose element | Source |
| --- | --- | --- |
| Board with pinned threads | "Pinned" and "Latest" labels | `pages/board_list.php` |
| Board, page 1 and 2 | "Show older threads" / "Newer threads" links | `partials/page_navigation.php` via `board_list.php` |
| Board, tag with no threads | the empty state (heading and links) | `pages/board_list.php` (`board-empty`) |
| Recent | "Next" page link | `pages/recent.php` |
| Front page | Zen strip thumbnails | `partials/zen_strip.php`: allowlisted (images; framing them is a design call) |

## Related, not the same problem

- **Browser check** `/diagnostics/` renders in `templates/diagnostics.php` with no site theme at all (plain serif page). Its title and "More checks" line are loose, but the real gap is the missing layout.
- **Forte** `/forte` is its own desktop-style app layout; out of scope.

## Clean pages (nothing loose)

Recent, Calendar, Calendar day, Unread, Messages, Sign-in check, About, Lobby, Activity, Invites, Platform Docs, Ports waiting, Staged, New post, Offline Reading, all three thread pages checked, and every Tools page: Tools, Preferences, Deploy, Feature Flags, Import, History, Operations, Outbox, Fastmod, LLM Exchanges, SQLite Viewer, Tag Unlocks, Usage Log, Usage Reports, Visitor Statistics, Bookmarklets, System status, Backup, Local development.

## Not covered

These didn't render locally (flag, site profile or data missing) or need a state the seed didn't have: Guestbook, Discoveries, Support, Music (`/tracks/`), a DM conversation, invite landing pages, Three Taps, the wait page, compose reply on its own page, error and failure states, other site profiles (Rap Club, QDB, chouse, JetLAG). Only Gloss Dark and Vaporgeist were measured; the rest of the 23 ZenMemes themes share the same markup, so the list should hold, but a theme that flattens cards (Ochre) wasn't measured.

*— Claude · 2026-12-20 UTC · Model: Claude Opus 5.5*
