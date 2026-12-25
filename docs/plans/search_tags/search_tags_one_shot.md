# Search finds threads by tag and label

Cycle: v3/search_tags; Mode: one-shot; [Plans index](../README.md); [board search checklist](../board_search_checklist.md) item 6
Debug mode: enabled (project marker; [log](search_tags_debug_log.md))
Effort study: railspike-effort, R1/P2 scope v1; [ledger](../effort_ledger/search_tags.md)
Extended estimates: enabled; one bounded change, no separate work units

**Cycle estimate: 0.08**

Status: built and locally verified; next permitted action: maintainer review of the PR.

Storage changes: none. The query reads `threads.board_tags_json` and `threads.thread_labels_json`, which tag pages already read. No table, column, index or schema version changes.

Original request: "feature request: search should cover tags and labels also", [ZenMemes thread](https://zenmemes.com/threads/thread-20261225024701-95e14c66) by ilyag (the title is the whole post). Feedback: PF-20261225-F01.

Authorization: on 2026-12-24 (America/New_York) the maintainer pasted the thread. The agent described the change below and asked whether to build it as a one-shot, open the PR and reply in the thread. He answered "yes, please." Merging and deploying are excluded.

## Outcome

Application change. On `/search?q=`, a thread also matches when it carries a tag or label equal to the query. `rapclub` and `#rapclub` both find threads tagged rapclub, including threads whose tag was added later by a reply or a label. Title and opening-post matching stays as it is.

Excluded: reply text (checklist item 2), a plain-text endpoint (item 3), combining a tag filter with other words (item 4), and QDB search.

## Approach and risks

- **Whole tag, not substring (chosen).** A substring rule would make "art" list everything tagged "smart". Substring matching on tags was considered and rejected for that reason.
- **Leading #:** removed for the tag comparison only. Text still matches the query as typed, so `#rapclub` keeps finding posts that contain "#rapclub".
- **Order and paging:** unchanged; matches join the same latest-activity list, so a thread that matches both ways appears once.
- **Cost:** the tag check runs only for threads whose title and body did not match, over short JSON lists in a scan that already happens.
- **Eligibility:** retracted, hidden-score and identity bootstrap threads stay excluded by `ThreadKeysetPage::listedRootsSql()`.

Reuse: `TagPage` already holds the "carries this tag as a board tag or label" condition. Move it to `ThreadKeysetPage`, which both lists share, so search and tag pages cannot disagree. No new UI, copy, route or component.

Concepts touched: [Collection selection](../../concepts/collection_selection.md), changed: board thread search now covers tags and labels.

## Verification and recovery plan

- New `BoardSearchTest` cases: board tag, label, leading #, case, whole-tag rule, no duplicates, retracted and bootstrap exclusion, a bare "#", numbered pages and `with=` links.
- `TagPaginationTest` for the moved condition, then the smoke set. Full suite not run, per AGENTS.md.
- Recovery: a query-only change; reverting the commit restores the old results with no rebuild.

Starting revision: eb9d1d2143d1ac73b7dd3b743fa6639e1720a05d on main; branch feat/search-tags.
Planning commit: 7428ca8fd947fe928d0ac01c6c8d2a702c087011.

## Study history

- Intake, 2026-12-25T02:55Z: 0.08 whole-cycle projection, scope v1, R1/P2. One exposed rater (Claude), after reading the search and tag page source while answering the maintainer's question, so no pristine intake exists.
- Execution entry, 2026-12-25T02:55Z: 0.08 reaffirmed; no scope revision.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Dated execution history

- 2026-12-25: `TagPage` and `ThreadSearchPage` now share `ThreadKeysetPage::carriesTagSql()`. No scope change.
- 2026-12-25, schema decision: CONTRIBUTING's wording also counts "a query that depends on" a core column as a schema change. No version bump was made. Both columns are in every version 59 model, tag pages already read them, the schema fingerprint is unchanged, and a bump would only cost a needless production rebuild. `retracted_posts_hidden_from_listings` made the same call.
- 2026-12-25, observation: `like` and `flag` are stored as thread labels, so searching "like" now also lists liked threads, as `/tags/like/` does. Kept, because the request names labels. Excluding reaction labels from search would be a small follow-up.

## Outcome

Delivered as scoped. Replies' own text, tag-plus-text filters and an agent endpoint remain on the board search checklist.

## Verification

| Check | Result |
| --- | --- |
| New `BoardSearchTest` cases on the old code | 2 of 2 failed, as expected |
| `./v3 test --smoke BoardSearchTest TagPaginationTest QdbPageTest` | 544 of 544 passed (PHP 8.3 CLI) |
| Public zenmemes.com archive of 2026-12-25, rebuilt locally (2,696 threads) | See below |
| `tests/browser/board_search.mjs`, themes gloss and midnight | Passed: 4 theme and width checks and the no-JavaScript flow |

Threads found on the zenmemes.com archive:

| Query | Before | After | Tag page | Tagged threads missed after |
| --- | --- | --- | --- | --- |
| agenta11y | 6 | 50 | 50 | 0 |
| rapclub | 20 | 47 | 40 | 0 |
| #rapclub | 13 | 40 | 40 | 0 |
| meta | 340 | 608 | 582 | 0 |
| art | 370 | 371 | 2 | 0 |

No query returned a thread twice. A first page took 1 to 4 ms and a query with no match took 7 ms, against 1 to 7 ms and 5 ms before.

Not verified: the full suite, the other themes (no template or CSS changed), PHP FastCGI, and the live site after deployment.

Final review: diff limited to the three read-model classes, their test and this cycle's documents.
Commit/merge/publication status: completion commit pending; not merged or deployed.

- Closeout, 2026-12-25T02:59Z: scope v1 delivered. Retrospective scope assessment 0.08, same rater; maintainer acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
