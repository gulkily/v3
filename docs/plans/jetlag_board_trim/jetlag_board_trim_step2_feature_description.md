> **Feature plan:** [Step 1](./jetlag_board_trim_step1_solution_assessment.md) · [Step 2](./jetlag_board_trim_step2_feature_description.md) · [Step 3](./jetlag_board_trim_step3_development_plan.md) · [Step 4](./jetlag_board_trim_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./jetlag_board_trim_debug_log.md)

Effort study: `railspike-effort` / `v3/jetlag_board_trim`; [host ledger](../effort_ledger/jetlag_board_trim.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.30**

Approved Step 1 (Option A, Tags link removed too): commit `c3166e161` on `feat/jetlag-board-trim`.

## Problem

The JetLAG HQ board carries controls meant for a busy site: a Liked-first default, Tags / All / Liked / Newest / Oldest / Top links, a View query footer, and the composer above the threads. On a new, small site they get in the way of the threads.

## User stories

- As a JetLAG HQ member, I want the board to show every thread, newest first, so that I never land on a half-empty Liked view.
- As a JetLAG HQ member, I want the threads first and Start a thread after them, so that I read before I post.
- As the operator, I want each of these as its own site-profile setting, so that I can bring one back as the site grows without touching the others.
- As an operator of another site, I want my board unchanged, so that this doesn't touch ZenMemes, chouse or the rest.

## Core requirements

- With `FORUM_SITE_ID=jetlag`, the board with no view in the URL shows All, sorted Newest.
- The JetLAG board shows no Tags, All, Liked, Newest, Oldest or Top links and no View query footer; the markup is not sent, not hidden with CSS.
- The composer comes after the thread list (and after pagination when there is any). A thread posted from it appears at the top of the list.
- The offline board on JetLAG HQ matches: same default, no controls, composer at the bottom.
- Every other profile renders exactly as before. Existing URLs (`/threads/?view=liked&sort=top`, `/tags/`) keep working.

## Delivery scope

Work type: application change. Four optional `jetlag` site-profile settings (default view, board controls, listing query, composer position), validated like `gettingStarted`, and read by the board page, the offline reader and the pending-thread placement.

## Completion boundary

- Normal entry: a member opens jetlaghq.com (or `/threads/`) in a browser or the installed app, online or offline.
- End-to-end outcome: all threads newest first, no control row or query footer, composer at the bottom, a new thread showing at the top.
- Recovery: each setting can be removed from the profile to restore the old behavior.
- Release condition: an open PR; deployment is the maintainer's.

## Risks

- **Pending thread lands at the bottom.** The composer inserts the pending thread right after itself. Impact: a new post appears below the oldest thread. Validate early in the browser; mitigation: place it before the first thread card when the composer is at the bottom.
- **Offline reader ignores profile settings.** It builds its own control row. Impact: offline differs from online. Mitigation: pass the settings on the reader page as data attributes, like `data-tag-links`.
- **Other profiles drift.** The card board is shared with chouse. Mitigation: defaults equal today's behavior; tests cover a profile without the settings.

## Shared component inventory

- `src/ForumRewrite/SiteProfileRegistry.php`: add the settings, accessors and validation next to `gettingStarted`. Reuse.
- `src/ForumRewrite/Http/BoardPageController.php`: default-view choice (`liked` with fallback) reads the profile; `listingQuery` stays null when off. Extend.
- `templates/pages/board.php`: control row, composer position and query footer become conditional. Extend; no new partial.
- `templates/pages/board_list.php` and `partials/board_toolbar.php` (list board): same settings honored so the switches mean the same on any board. Extend.
- `public/assets/offline_reader.js` (`appendBoardControls`, `mountComposer`) and `templates/pages/offline_reader.php`: read the settings from data attributes. Extend.
- `public/assets/browser_signing.js` (`data-pending-thread-position`): reuse with a position meaning "top of the list". Extend.
- `BoardViewOptions` and `/tags/`: unchanged.

## Simple user flow

1. A member opens JetLAG HQ.
2. They see the threads, newest first, with nothing above them but the site header.
3. They scroll to the end and tap Start a thread.
4. They post; the thread appears at the top of the list.

## Success criteria

- Smoke tests plus board and profile tests pass on `jetlag` and on a profile without the settings.
- A browser check on JetLAG (and one other permitted theme) shows no control row or query footer and the composer at the bottom, online and offline.
- ZenMemes and chouse board HTML is unchanged.

## Concepts touched

Site profile (four new optional settings; update `docs/concepts/site_profile.md`), shared composer, offline reader.

*— Claude Opus 5.5 · 2026-12-03 UTC*

## Study checkpoint

2026-12-03T21:35Z — Step 2 handoff. Scope v1 (Tags link folded into "board controls", no scope change). Projected total **0.30**, reaffirmed. Single exposed Claude rater.
