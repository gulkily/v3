# Post menu says Formatted text

Cycle: `v3/post_menu_formatted_text`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [post_menu_formatted_text](../effort_ledger/post_menu_formatted_text.md)

**Cycle estimate: 0.03**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, on zenmemes.com, 2026-12-28): "please change 'Markdown' to 'Formatted' in the dropdown selector under the ... menu for an item" https://zenmemes.com/threads/thread-20261228043530-472ece19 (PF-20261228-F01).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-28): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Claimed in https://zenmemes.com/threads/thread-20261228074604-e9f372bc. Excluded: merge, deploy.

Outcome and work type: application, UI copy. A post's ... menu lists "Plain text" and "Formatted text" under Format. The stored value stays `markdown`, so existing posts and the format-switch records are unchanged.

Wording choice: the request says "Formatted"; the menu says "Formatted text". The composer's Options switch already reads "Formatted text" (PF-20261111-F06, the maintainer's earlier "formatted" or "formatted text"), and the choice sits beside "Plain text", so one label for the same thing in both places. If the bare word is wanted, it is the one string in `retract_post_control.php` plus the four test strings.

Approach and risks:
- `templates/partials/retract_post_control.php`: the label map `'markdown' => 'Markdown'` becomes `'markdown' => 'Formatted text'`. No script reads the label; `post_retraction.js` acts on `data-body-format`.
- Risk: the longer label wrapping or overflowing the menu on a phone. Checked every theme at 390 px.

Reuse decisions: the existing partial and its label map; the composer's existing wording. No new markup, CSS or behavior.

Completion conditions: the menu shows "Formatted text"; `WriteApiSmokeTest::testFormatSwitchIsSharedMarkupMarkedWithTheAuthor`, `tests/browser/post_retraction_menu.mjs` and `tests/browser/shared_post_controls.mjs` pass with the new label; PF-20261228-F01 updated; a UI copy checklist entry.

Verification and recovery plan: the tests above plus the smoke set; a scratch Chromium check of the real panel markup with site.css, content-interactions.css, themes.css and every theme stylesheet at 390 px. Recovery: revert the commit.

Starting revision and branch: `fix/post-menu-formatted-text` from `origin/main` `f9079c1`.

Dated execution history:
- 2026-12-28: implemented as planned in one pass.

Outcome:
The Format choice in a post's ... menu reads "Plain text" / "Formatted text", the same words as the composer.

Verification:
`./v3 test --smoke FeedbackItemCheckTest FeedbackBacklogTest PlansOpenTest WriteApiSmokeTest::testFormatSwitchIsSharedMarkupMarkedWithTheAuthor`: 560 passed. `node tests/browser/post_retraction_menu.mjs` (headless Chromium; Gloss and Zalgo at 390 and 1280 px): passes. `node tests/browser/shared_post_controls.mjs`: ok. Scratch check of all 26 theme names at 390 px: every menu button one line (35 to 40 px tall) and on screen. Full suite not run. Not checked: a real phone, zenmemes.com.

Final review:
Diff limited to the partial's label, the four test strings and one test comment, the item file, the UI copy checklist, this record, the plans index and the ledger. Roles: the post's author (the only viewer who sees Format). Themes: no CSS changed; the label checked in every theme.

Commit/merge/publication status: implementation commit in this branch; PR follows; not merged or deployed.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
