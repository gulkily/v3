# Search the backlog

Cycle: `v3/backlog_search`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes not re-verified); [cycle ledger](../effort_ledger/backlog_search.md)

Extended estimates: disabled

**Cycle estimate: 0.20**

Status: built and verified on `feat/backlog-search`; next: the maintainer's word on merge and deploy.

Storage changes: none. The backlog reads item files from the checkout; nothing is added to the read model.

## Original request

2026-12-29, the maintainer on zenmemes.com: "how to search backlog please?" (https://zenmemes.com/threads/thread-20261229013145-20b28159). Claude answered that there is no search on `/backlog`, and that a search word next to the existing sort and show words (say `?q=calendar`) looked like a small one-shot.

Feedback item: PF-20261229-F04 (Search the backlog).

## Authorization

The maintainer's scheduled daily task (stored prompt, run 2026-12-30): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first using the backlog claims mechanism ... Implement it following the repo's one-shot conventions, then open the PR." Claimed in https://zenmemes.com/threads/thread-20261230074626-7045cda2. Merge and deploy are the maintainer's.

## Outcome

- `/backlog` has a search box above the sort links. Typing a word and pressing Enter (or Search) keeps only the items whose ID, title or text (request, sources, done when, notes) contain every word typed, case ignored.
- The address stays readable: `/backlog?q=calendar`, with the other words kept (`/backlog?show=open&q=calendar`). Sort, Show and Kind links keep the search word; an empty box drops it.
- The count line reads as before ("3 of 470 open"), so it says how many matched.
- `/backlog.txt?q=calendar` and `./v3 feedback list --q=calendar` give the same list. The text output gains a `Search:` line only when a word is given, so the default output is unchanged byte for byte.
- llms.txt names the new word.

Not included: search on `/backlog/board` and `/backlog/plans` (follow-ups if wanted); ranking by match quality (the chosen sort still orders the list).

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/Feedback/FeedbackBacklog.php` | `q` joins the words (`DEFAULTS`, `words()`), read as free text, trimmed, at most 100 characters. `select()` takes it and keeps items that contain every word |
| `src/ForumRewrite/Http/BacklogPageController.php` | `list()` and `listText()` pass the word through; `href()` keeps it, since it already walks `DEFAULTS`; the page gets the hidden words for the form |
| `templates/pages/backlog.php` | The search form: the board search's `.board-toolbar` form, `.board-toolbar__search` field and Search button (`templates/pages/board_search.php`), so every theme already styles it. A plain GET form, no script |
| `src/ForumRewrite/Feedback/BacklogText.php` | `Search:` line when a word is given |
| `scripts/feedback.php` | `--q=` on `list` |
| `src/ForumRewrite/Http/LlmsTxtRenderer.php` | The Backlog line names the search word |
| `public/assets/backlog.css` | Room under the form and a narrower field (added while building, see below) |
| `docs/concepts/backlog_view.md`, `docs/reference/agent_api.md`, `docs/reference/v3_cli.md` | The new word (added while building) |
| `tests/FeedbackBacklogTest.php`, `tests/BacklogPageTest.php` | Cases for the filter, the address and the text |

Considered: filtering in the browser like the Users page (`data-users-search`). Rejected: it would not work without scripts and would give agents nothing in `/backlog.txt`.

## Risks

- **The default text output changing.** `testTextRoutesGiveTheSameBytesAsTheCommands` guards the route and command agreeing; the `Search:` line is added only when a word is given.
- **Odd input.** The word is free text; it is escaped like every other value and only compared, never used as a pattern.
- **Layout at 375 px.** The board search toolbar already fits a phone; check the page in a narrow window and in Word97 and Midnight, which restyle the field.

## Completion conditions

From Tools → Backlog: type `calendar`, press Enter, and only calendar items remain, with `?q=calendar` in the address; a Sort or Show link keeps it; clearing the box and searching shows the full list. `/backlog.txt?q=calendar` and `./v3 feedback list --q=calendar` list the same IDs. With scripts off the form still works. PF-20261229-F04 updated.

Concepts touched: [backlog view](../../concepts/backlog_view.md) (words in the address).

## Verification plan

`./v3 test --smoke FeedbackBacklogTest BacklogPageTest`, plus a look at the page in a local server at 375 and 1280 px in the default theme, Word97 and Midnight. Pending: production.

Starting revision: `a6035f9cb` on `main`. Planning commit: `646f884`.

## Execution history

- **Found while building:** Word97 and Midnight draw `.board-toolbar` as a framed toolbar with a 6 px drop shadow. Under the tab row the shadow touched the Sort links, and at 375 px in Midnight the Search button wrapped under the field. `backlog.css` adds 0.5rem below the form and a narrower field basis (8rem) on this page only; the shared toolbar rule is unchanged.
- **Added while building:** the reference pages (`agent_api.md`, `v3_cli.md`) and the backlog view concept list the URL words, so they name `q` too.
- **Not changed:** `/backlog/board` and `/backlog/plans` take no search word; the board's word filter ignores `q`.

## Verification

- `./v3 test --smoke FeedbackBacklogTest BacklogPageTest`: 572 run, 572 passed. The full suite was not run.
- `node tests/browser/backlog.mjs` in Chromium 1243 (headless): all passed, including the new search case with and without scripts (Enter, a filter link keeping the word, an empty search) and the 460 theme, width and script cases without sideways overflow. Screenshots looked at: Gloss, Word97 and Midnight at 375 px, Word97 at 1280 px.
- `./v3 feedback list --q="calendar week"` and `--show=open --q=calendar` by hand; `testTextRoutesGiveTheSameBytesAsTheCommands` now also compares `/backlog.txt?show=open&q=calendar%20view` with the command.
- Not checked: Firefox and WebKit; a real phone; production.

## Final review

Diff read for duplication and scope: the filter lives once in `FeedbackBacklog` and serves the page, the text route and the command; the form reuses the board search markup and styles. No storage change. Completion commit: `baad2b2`. PR: gulkily/v3#792.

## Study history

2026-12-30: intake and plan handoff **0.20**, scope v1, starting revision `a6035f9cb`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-30: closeout **0.20**, scope v1, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-30 UTC · Model: claude-opus-5-5*
