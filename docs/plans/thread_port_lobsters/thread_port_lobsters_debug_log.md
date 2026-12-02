# Debug log: v3/thread_port_lobsters

## 2026-12-02 UTC · one-shot closeout

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

- Lobsters page shape (read-only, user's open tab, `/s/vldbcn`): `li.story[data-shortid]`; comments under `li#comments-<story>` > `ol#story_comments`; each `li.comments_subtree` holds `input.comment_folder_button`, `div.comment[data-shortid]`, `ol.comments`. Byline has two `/~user` links (avatar, then name) and `time[datetime][title][data-at-unix]`.
- Lobsters source (`config/application.rb`) sets `config.time_zone = "Central Time (US & Canada)"`; `how_long_ago_label` prints `%F %T` in that zone and adds `data-at-unix`, so the bookmarklet uses the Unix value. Comment bylines show `last_edited_at`.
- The browser tool refused output containing URLs or query strings ("Cookie/query string data") and failed on uncaught exceptions; probes were reshaped to return counts only and wrapped in try/catch.
- A same-origin `fetch` of the story's `.json` from the tab did not complete; the DOM reader was kept, which also keeps new-window mode inside the user's tap.
- Defect 1: `textOf` on a `<blockquote>` re-entered `walk` on the same element → "Maximum call stack size exceeded". Fixed by walking an element's children.
- Defect 2: `/(^| )comment( |$)/` never matched Lobsters' multi-line `class` attribute, so every comment came out top-level (94 top, depth 1). Fixed with `\s`; recheck gave 12 top-level (matching the page), depth 13.
- Baseline: the focused smoke run had no failures on this branch; no pre-existing failures to fix.
