# Layer shortcuts show the selected sort: one-shot record

Cycle: `v3/layer_shortcuts_active`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/layer_shortcuts_active`; host ledger [layer_shortcuts_active.md](../effort_ledger/layer_shortcuts_active.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

Storage changes: none.

**Cycle estimate: 0.05**

Status: implemented and committed; next permitted action: maintainer review.

Original request (the maintainer, 2026-12-05, https://zenmemes.com/threads/thread-20261205175120-c6392ece): "on rap club theme, these buttons should display selected state: What's new Most liked"

Feedback item: [PF-20261206-B01](../../feedback/items/PF-20261206-B01.txt).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-06 19:49 UTC): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Scope: the beginner-layer shortcuts partial and the two board templates that include it. Excluded: theme CSS, the advanced board controls, merge and deploy.

Claim: https://zenmemes.com/threads/thread-20261205175120-c6392ece#post-reply-20261206195700-294b0813 (zenmemes.com keeps no claims thread, so the claim is in the item's own thread).

Outcome and work type: template fix. With the layered interface on, the What's new and Most liked shortcuts on the board show which one is the page you are on, in every theme that styles `.nav-link.is-active` (mitrapclub and underground among them).

Approach and risks:
- Cause (Claude's reply, reply-20261206181332-de4f21c7): `templates/partials/layer_shortcuts.php` prints both links as plain `nav-link` and is never given the current view, sort or tag.
- Fix: `board.php` and `board_list.php` pass `view`, `sort` and `tag` into the partial; a shortcut is active when its target (`all`/`newest` or `all`/`top`, no tag) matches what the page shows, and then gets `is-active` and `aria-current="true"`, as `board_sort.php` marks its options.
- Risk: low; the HTML depends only on the URL, not the viewer, so first paint stays final.

Reuse decisions: reuse the `.nav-link.is-active` class and `aria-current="true"` from `templates/partials/board_sort.php`; no new CSS, no new helper. The test extends `LayerSettingTest::testLayerStylesheetRouteAndPageLinkFollowTheFlagOnAnySite` next to the Stage 5 shortcut asserts.

Completion conditions: `/threads/?view=all&sort=newest` marks What's new and not Most liked; `?view=all&sort=top` the reverse; a tagged or liked view marks neither. Recovery: revert the commit.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke LayerSettingTest`; render the mitrapclub board in a browser with the flag on and check the active shortcut is styled. Full suite not run.

Starting revisions and branch: `fix/layer-shortcuts-active` from `origin/main` `6c15b8a`.

Study history:
- 2026-12-06 UTC, intake and execution entry: **0.05**. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-12-06: claimed in the item's thread; plan written and committed.
- 2026-12-06: `layer_shortcuts.php` loops over the two shortcuts and marks the one whose view, sort and tag match the page with `is-active` and `aria-current="true"`; `board.php` and `board_list.php` pass `view`, `sort` and `tag` in. Labels stay unescaped fixed text so the markup of an unmarked link is unchanged.
- 2026-12-06: `LayerSettingTest` checks both sorts on mitrapclub (card board) and zenmemes (list board), and that a tag filter marks neither on the list board (the card board ignores `?tag`).

Reuse decisions confirmed: as planned.

Enhancement requests: none.

Verification:
- `./v3 test --smoke LayerSettingTest`: 511 run, 511 passed. Full suite not run.
- Browser (Playwright, local `php -S` with FORUM_SITE_ID=mitrapclub and the layered interface flag on, phone width): `?sort=newest` and `?sort=top` each fill the matching shortcut in the default Underground theme; the active and inactive shortcut backgrounds also differ in Mitrapclub, Underground Dark and Gloss.
- Not checked: the maintainer's phone on production.

Outcome: delivered. The board's What's new and Most liked shortcuts show which one you are on.

Final review: diff touches the shortcuts partial, the two board templates' include line, one test, the feedback item, this record, its debug log, its ledger file and the plans index. No CSS, server logic, storage or dependency change.

Study history, closeout:
- 2026-12-06 UTC, closeout: retrospective scope assessment **0.05**; as estimated. Claude, single exposed rater. Maintainer judgment pending; measured time unknown.

*Claude · 2026-12-06 UTC · Model: claude-opus-5-5*
