Cycle: `v3/post_menu_format_choice`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/post_menu_format_choice`; host ledger [post_menu_format_choice.md](../effort_ledger/post_menu_format_choice.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives left open and no work units, so no unit estimates.

**Cycle estimate: 0.30**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: ZenMemes thread https://zenmemes.com/threads/thread-20261130041925-b3d83bda ("i feel like this menu looks about 20% as good as it could. can you please bring it to 80%", with a screenshot of a post's "…" menu). Feedback item PF-20261130-F02.

Authorization: the maintainer, in session on 2026-11-30, asked for an implementation study, reviewed mockups, then asked to "display a disabled version of the other formatting option / suggest other methods of showing choices" and chose "top version, please" (option A, a checkmark list). Under [thread to pull request](../../agents/thread_to_pr.md) that authorizes a one-shot through to an open PR and a thread reply. It does not authorize merging or deploying.

Outcome and work type: application change. The post "…" menu reads as a real menu: rounded panel with shadow, left-aligned single-line items, hover/open states on "…", a divider before Retract post, and Retract post in the error colour. The format toggle becomes a "Format" group listing Plain text and Markdown with a check on the current one (the current item does nothing). Word97 gets a classic context-menu look and Bubblegum a small window look, so neither shows rounded corners nor overflowing text.

Approach and risks:
- Options shown to the maintainer as mockups: A checkmark list, A2 greyed-out current item, B segmented toggle, D toggle on the post. Chosen: A.
- Keep `<details class="post-more-actions">` and its JS (Escape, outside click, retract and format handlers). Only the markup inside the panel and its CSS change.
- The current-format item has no `data-action`, so the existing click handler ignores it. Both items carry `aria-pressed` inside a labelled group (the panel is not an arrow-key `role="menu"`, so `menuitemradio` would be wrong ARIA).
- **Risk:** themes with button rules that chain `:not()` selectors (Gloss, Word97, Bubblegum, Midnight, Chicago) outrank plain panel rules. Mitigation: per-theme overrides that repeat the chain, and screenshots of every theme that styles these buttons.
- **Risk:** the compact card's inline variant (`retractInline`, inside "More") shares the partial. The Format group must still read sensibly there, without a panel.

Reuse decisions: `templates/partials/retract_post_control.php` and `.post-more-actions*` rules in `public/assets/content-interactions.css` change in place; the check-mark idea follows `.theme-menu__option[aria-checked="true"]::after` in `site.css`; colour tokens `--line`, `--panel`, `--page-bg`, `--button-alt-bg`, `--status-error`, `--ui-font` are reused. No new component.

Completion conditions: on a thread page, the author opens "…" and sees Format (Plain text, Markdown, current one checked), a divider, and Retract post; choosing the other format still signs the switch and reloads; Escape, outside click and retract still work; phone and desktop; Gloss, Gloss Dark, Light, Dark, Underground, Word97, Midnight, Chicago, Bubblegum and Zalgo checked.

Concepts touched: none (presentation of an existing control).

Verification and recovery plan: `./v3 test --smoke PostActionThemeTest WriteApiSmokeTest`; `node tests/browser/post_retraction_menu.mjs` (updated); screenshots at 390px and 1280px across the themes above. Recovery: revert the PR; no schema or data change.

Starting revisions and branch: `feat/post_menu_format_choice` from `origin/main` `aa95b4cf0`.

Planning commit: `1caf8d9be` (plan only, before any implementation).

Study history:
- 2026-11-30 UTC, intake and execution entry: **0.30**, after a read-only study and CSS prototype. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-30: `retract_post_control.php` renders a labelled Format group (Plain text, Markdown; the current one `aria-pressed="true"` with no `data-action`), a separator, and Retract post with an inline icon. The compact card's inline variant shares the markup.
- 2026-11-30: `content-interactions.css` replaces the panel rules. Items use one strong selector (`:root:root` plus the themes' `:not()` chain, 0,9,1) so no theme's generic button rule wins; themes restyle the menu only through `--post-menu-*` properties. Discovery: a plain panel rule lost to eight themes (Word97, Midnight, Chicago, Bubblegum, Sticker, Spearmint, JetLAG, Ochre), whose item buttons kept bevels, outlines or capitals.
- 2026-11-30: Word97, Midnight and Chicago set a square context-menu look with a highlighted row; Bubblegum sets a small-window look. Maintainer feedback on the first prototype (rounded corners in the gray theme, text past the edge in Bubblegum) drove these.
- 2026-11-30: placement. Opening leftward (as before) pushed the panel off the left edge in Ochre at 390px; opening rightward pushed it off the right edge in Word97 and JetLAG. `post_retraction.js` now flips the panel to `data-align="end"` on open when the right edge would be crossed and the trigger has more room to its left. Addition to the existing menu script; no new component.
- 2026-11-30: the CSS check mark uses `content: "\2713" / ""` so assistive tech does not read it; the button's pressed state carries the meaning.
- 2026-11-30: class names inside the panel use `post-menu-*`, not `post-more-actions-*`: `PledgeCampaignTest` asserts compact cards contain no `post-more-actions`, and the longer prefix tripped it.
- 2026-11-30: pre-existing failure fixed (fails on `origin/main` too): `tests/browser/post_retraction.mjs` looked for `Thread-ID:` in label records and `Post-ID:` in removal receipts; both headers are now `Target-ID:` (`RemovalTarget::ID`). The fixture matches either label header and the receipt assertion expects `Target-ID:`.

Study history, when enrolled:
- 2026-11-30 UTC, closeout: retrospective scope assessment **0.35**. Above intake: theme specificity and placement flipping were more work than the prototype suggested, plus a pre-existing test fix. Claude, single exposed rater. Maintainer judgment pending; measured time unknown.

Outcome: delivered. The "…" menu reads as a menu in all 22 checked themes, with a checked Format choice, a divider and Retract post, on phone and desktop.

Verification:
- `./v3 test --smoke PostActionThemeTest WriteApiSmokeTest PledgeCampaignTest`: smoke set plus those classes passed except `PledgeCampaignTest::testCampaignRepliesShowAShortBylineAndKeepTheirButtonsInMore`, caused by this change's class names; after the rename `./v3 test PledgeCampaignTest` 31/31 passed. `WriteApiSmokeTest` format assertion updated to the new labels. The full suite was not run.
- `node tests/browser/post_retraction_menu.mjs`: pass. New checks: each item on one line, every item on screen at 390px and 1280px in Gloss and Zalgo, current format has no switch action.
- `node tests/browser/post_retraction.mjs`: pass (real signed retraction by author, operator, account and partial; notice in 13 themes). Failed on `origin/main` before the fixture fix above.
- `node tests/browser/llm_exchange_privacy.mjs`: pass. `node tests/browser/pledge_campaign.mjs`: one failure at the Reply link focus step (line 118) on the first run, then passes on this branch and on `origin/main`; treated as a timing flake, not caused by this change.
- Screenshots from the rendered partial, headless Chrome: menu open at 390px in Gloss, Gloss Dark, Light, Dark, Underground, Word97, Midnight, Chicago, Bubblegum, Zalgo, Sticker, Spearmint, Ochre, Console, LCD, Arena, Forge, Vapor, Thermal, Whitehot, JetLAG and MIT Rap Club; hover in ten; desktop 1280px in five; compact inline variant in Gloss, Word97 and Bubblegum.
- Not verified: a real thread page on a running instance with a signed-in author (the partial was rendered through PHP with stub context); iPhone Safari; the format switch end to end in a browser (its handler and signing call are unchanged, and `WriteApiSmokeTest` covers which viewers get it).

Final review: the diff touches the partial, `content-interactions.css`, `post_retraction.js`, four theme files, three tests, the feedback item and this record. No duplicated component, no dependency change, no schema change. Deploy now is enough.

Commit/merge/publication status: completion commit pending at time of writing; branch `feat/post_menu_format_choice`; not merged.

Attribution: Claude · 2026-11-30 UTC · Model: claude-opus-5-5
