Cycle: `v3/post_menu_format_choice`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/post_menu_format_choice`; host ledger [post_menu_format_choice.md](../effort_ledger/post_menu_format_choice.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives left open and no work units, so no unit estimates.

**Cycle estimate: 0.30**

Status: planned; next permitted action: implementation.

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

Study history:
- 2026-11-30 UTC, intake and execution entry: **0.30**, after a read-only study and CSS prototype. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Attribution: Claude · 2026-11-30 UTC · Model: claude-opus-5-5
