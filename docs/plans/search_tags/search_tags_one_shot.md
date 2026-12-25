# Search finds threads by tag and label

Cycle: v3/search_tags; Mode: one-shot; [Plans index](../README.md); [board search checklist](../board_search_checklist.md) item 6
Debug mode: enabled (project marker; [log](search_tags_debug_log.md))
Effort study: railspike-effort, R1/P2 scope v1; [ledger](../effort_ledger/search_tags.md)
Extended estimates: enabled; one bounded change, no separate work units

**Cycle estimate: 0.08**

Status: planned; next permitted action: implement on this branch.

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
Planning commit: pending.

## Study history

- Intake, 2026-12-25T02:55Z: 0.08 whole-cycle projection, scope v1, R1/P2. One exposed rater (Claude), after reading the search and tag page source while answering the maintainer's question, so no pristine intake exists.
- Execution entry, 2026-12-25T02:55Z: 0.08 reaffirmed; no scope revision.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
