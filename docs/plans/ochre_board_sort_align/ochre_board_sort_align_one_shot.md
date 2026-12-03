Cycle: `v3/ochre_board_sort_align`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/ochre_board_sort_align`; host ledger [ochre_board_sort_align.md](../effort_ledger/ochre_board_sort_align.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.04**

Status: planned; next permitted action: implement on `fix/ochre-board-sort-align`.

Original request (ilyag, 2026-12-01, https://zenmemes.com/threads/thread-20261201183456-b60c3470): "in ochre theme, the board's buttons look misaligned?" (screenshot), then "that was an old copy of the page, but it's still an issue currently" (second screenshot).

Feedback item: [PF-20261202-B01](../../feedback/items/PF-20261202-B01.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-03 07:41 UTC): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules (small, well-understood, no staged Step 1/2/3 needed) ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Scope: the Ochre board toolbar alignment. Excluded: merge, deploy, other theme redesigns.

Claim: https://zenmemes.com/threads/thread-20261201183456-b60c3470#post-reply-20261203074526-a3bbb3d0 (zenmemes.com keeps no claims thread, so the claim is in the item's thread).

Outcome and work type: application change (CSS). On the board's list toolbar, All, Liked, Tags ▾ and Newest ▾ share one top edge in Ochre, and in every other theme they line up at least as well as before.

Approach and risks:
- Cause (Claude's diagnosis in the thread, reply-20261201191523-0403d1db): All and Liked are flex items, so they lay out as blocks. Tags and Newest are each a `<summary class="nav-link">` inside `<details class="board-sort">`; `.nav-link` makes them inline-block, so they sit on the text baseline of a line box whose strut uses the `<details>` font (the board's size), while Ochre shrinks `.main .nav-link` to 12px. The strut's ascent pushes the summary down by a pixel or two, by an amount that depends on the font's metrics (Verdana on the maintainer's iPhone).
- Fix: `.board-sort > summary { display: block; }` in `site.css`, so the summary no longer sits in a line box with the parent's strut. The `<details>` is already a flex item, so the summary's box is its top edge.
- Risk: the menu (`.board-sort__menu`, absolutely positioned under the details) and the ▾ marker (`::after`) must not move; any theme that relied on the inline-block line box would shift. Checked by a browser test across every theme at desktop and phone widths.

Reuse decisions: the existing rule `.board-sort > summary` in `public/assets/site.css` gets one declaration; no new component, class or template change. The browser test reuses the local-server harness of `tests/browser/theme_ochre.mjs` (fixture `tests/fixtures/parity_minimal_v1`) and the theme discovery of `tests/browser/nav_active_theme_styles.mjs`.

Completion conditions: on `/threads/` in each theme, the toolbar buttons on one row have the same top edge (within 0.5px) at 1280px and 390px; the sort menu still opens under its button. Recovery: revert the one line; no data, schema or template change.

Concepts touched: none.

Verification and recovery plan: new `tests/browser/board_toolbar_align.mjs` (every theme, two widths), run against `main` (expected to fail somewhere) and the branch; screenshots of Ochre before and after; `./v3 test --smoke` plus `ThemeToggleScriptTest`. The reported condition is Verdana on an iPhone; this workspace has no Verdana, so the Ochre replay uses the fonts available here and the iPhone check stays with the maintainer. Full suite not run.

Starting revisions and branch: `fix/ochre-board-sort-align` from `origin/main` `f291472`.

Planning commit: pending.

Study history:
- 2026-12-03 UTC, intake and execution entry: **0.04**, recorded after reading the item and its diagnosis and a first measurement run (not a clean intake). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-03: claimed in the item's thread. Before this plan was written, a measurement run (exploration) wrote the new browser test and tried the one-line fix in `site.css` to see which themes it changes; the `site.css` edit was reverted before the planning commit, and the test file stays out of it. Findings: on `main` with this workspace's fonts, Qdb and Zalgo fail the check and Ochre passes; with the fix, Qdb passes too; Zalgo still differs because it rotates and shifts `.nav-link` on purpose (`theme-zalgo.css`, `nth-child` transforms), which is that theme's look, not this bug.

*Claude · 2026-12-03 UTC · Model: claude-opus-5-5*
