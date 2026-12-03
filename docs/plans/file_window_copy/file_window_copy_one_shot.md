Cycle: `v3/file_window_copy`; Mode: one-shot; Record/index: [plans index](../README.md). Follows [post_file_windows](../post_file_windows/post_file_windows_one_shot.md) and [ochre_file_window_surface](../ochre_file_window_surface/ochre_file_window_surface_one_shot.md).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/file_window_copy`; host ledger [file_window_copy.md](../effort_ledger/file_window_copy.md). Standing P2 enrollment.

**Cycle estimate: 0.15**

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: thread https://zenmemes.com/threads/thread-20261130034116-f3978232, "feature request: a copy button. please post mockup." with a screenshot of a post file window. Feedback item PF-20261130-F01.

Authorization: 2026-11-30 (Nov 29 local), the maintainer in session, after the mockups: "we think the icon/text/icon layout looks weird, let's go with the text for now, please. this is also a more technical interface, so that's ok for now. a decision to revisit/improve upon later." Covers the one-shot, pushing the branch, the PR and the thread reply. Not merging or deploying.

Outcome and work type: application change. Each post file window gets a Copy link before Raw. It copies the window's text (the same bytes Raw serves), reads Copied for 1.5 seconds, and appears once the text has loaded.

Approach and risks:
- Mockups (posted in the thread): A, a 44px icon button with the Prompts page's copy icon; B, a text link styled like Raw. The maintainer chose B for now; the icon/text/icon row looked odd. To revisit later.
- Copy is an `<a role="button">` with the Raw address rather than a `<button>`, so every theme dresses it exactly like Raw (themes style links through many selectors; a button would get button chrome). Space and Enter both copy; modified clicks follow the link as links do.
- Copy order: Clipboard API, then the hidden read-only field with execCommand (plain HTTP, iPhone Safari), then select the text and ask for a manual copy.
- No-JS browsers get no window, so no change for them.
- Risk: low. Two files of front-end code; no server, schema or flag change.

Reuse decisions: the hidden-field copy follows `templates/partials/agent_prompt_script.php` (the Prompts page), copied rather than shared because that script is an inline page partial and `file_windows.js` is a standalone asset; extracting a shared helper is a possible follow-up. Styles join the existing `.file-window__raw` rule in `site.css`.

Completion conditions: Copy shows next to Raw in each file window after the text loads, copies the text, reads Copied, then Copy again; it looks like Raw in every theme at phone and desktop widths.

Verification and recovery plan: new `tests/browser/file_window_copy.mjs` (phone tap through the hidden-field path, desktop keyboard through the Clipboard API); `tests/browser/ochre_file_window.mjs` rerun; smoke set; screenshots in several themes. Recovery: revert the commit.

Starting revisions and branch: `feat/file_window_copy` from `origin/main` `c694f4194`.

Planning commit: none separate; plan and change land in one completion commit.

Study history:
- 2026-11-30 UTC, intake and execution entry: **0.15**, after reading `file_windows.js` for the mockup (not pristine). Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.
- 2026-11-30 UTC, closeout: retrospective **0.15**. Delivered as planned. Maintainer judgment pending; measured time unknown.

Dated execution history:
- 2026-11-30: mockups of A and B rendered on the live post page in headless Chrome and posted in the thread; maintainer chose B.
- 2026-11-30: `file_windows.js` gains the Copy link and its copy logic; `site.css` hides it until loaded.
- 2026-11-30: discovery while writing the test: a fixture page without `<meta charset>` decodes the inlined script as Latin-1, so "Loading…" never matched. The new test declares UTF-8.
- 2026-11-30: noticed, not changed: in Console at 375px the file window is see-through (page links show behind the text). Present before this change; a candidate for the same fix Ochre got.

Outcome: delivered. Copy sits before Raw in every post file window.

Verification:
- `node tests/browser/file_window_copy.mjs`: pass at 390px (touch, hidden-field path) and 1280px (keyboard, Clipboard API).
- `node tests/browser/ochre_file_window.mjs`: pass.
- `./v3 test --smoke`: 498 run, 498 passed. The full suite was not run.
- Live post page with the new script and stylesheet swapped in, headless Chrome at 375px and 1100px: Gloss, Dark, Word97, Ochre, Chicago, Console, Bubblegum, MIT Rap Club. Copy matches Raw in each; the title shortens a few characters sooner on phones.
- Not checked: Firefox and iPhone Safari on a device.

Final review: the diff touches `file_windows.js`, `site.css`, the new browser test, the feedback item and this record. No dependency, schema or flag change. Deploy now is enough.

Commit/merge/publication status: completion commit pending at time of writing; branch `feat/file_window_copy`; not merged.

Attribution: Claude · 2026-11-30 UTC · Model: claude-opus-5-5
