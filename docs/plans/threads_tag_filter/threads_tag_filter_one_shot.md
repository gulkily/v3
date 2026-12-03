# Threads tag filter

Cycle: `v3/threads_tag_filter`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](threads_tag_filter_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/threads_tag_filter.md)

**Cycle estimate: unavailable. The design comparison used a 10-point complexity scale. No verified R1 estimate was captured at intake.**

Status: locally verified. Review and deployment pending.

Original request: [Tags as a dropdown filter](https://zenmemes.com/threads/thread-20261130052828-57480fc0), PF-20261130-F03.
Authorization: Ilya selected the compact one-shot option on 2026-11-30: “let's do a, please”. The thread workflow authorizes a branch, PR, and thread reply.
Outcome: On the Threads list, Tags sits beside All and Liked and shows the active tag when selected. Choose a common tag, clear with Any tag, or open the full directory. The tag combines with view and sort. A searchable picker and the Recent filter (PF-20261129-F03) are outside this cycle.

Approach and risks: Use a native disclosure and ordinary links. Filter the listed thread rows by board tags or effective thread labels before pagination, using the same definitions as tag browsing. Keep filter state on view, sort, paging and deep links. Preserve native navigation without scripts and keep the saved Threads board consistent with the URL when offline.
Reuse decisions: Extend BoardPageController, BoardViewOptions, board_toolbar.php and the disclosure in board_sort.php. Reuse TagGrouping for popular tags, the board's existing row data and PageNavigation. Extend the saved board renderer and existing browser checks. The tag directory keeps its existing toolbar.
Completion conditions: Open Threads, pick a single tag and see matching threads plus the selection in the control. Change the view or sort, follow next-page links, then clear the tag. An empty filtered list offers recovery and the directory stays accessible.
Concepts touched: [Tag browsing](../../concepts/tag_browsing.md) covers the new entry point and boundary. Effective tags and no-script reading are reused.
Verification: Run smoke plus affected tests and feedback validation. Exercise phone and desktop toolbar, empty state, sorting and clearing, no-script links, and the offline snapshot where available.
Starting revision: `2ca5bd2801487b31282dec18482779386ac790d8`, branch `feat/threads_tag_filter`.
Planning commit: `c6d0c20e3b7e9b8e521c9758c51227417c994c2a` on GitHub. Its tree matches local planning commit `c927dc5`.

## Dated history

- 2026-11-30: Compared compact and searchable dropdowns. Ilya chose compact after the one-shot recommendation, with the active tag visible.
- 2026-11-30: Built the native picker and added board URL state, matching before pagination, empty-state recovery, and the saved board filter. The active tag stays available in the menu when it falls outside the five common choices.

## Verification and closeout

- `./v3 test --smoke --jobs=1 TagPaginationTest BoardListingQueryTest UsersDirectorySortTest Word97ThemeCoverageTest`: 498 passed of 511. The same 13 smoke failures reproduced on unchanged main (485 of 498 passed). All 15 separately run affected tests passed, including the shared board and directory, the saved renderer contract, and the tag's view, sort, pagination and deep-link behavior. The full suite was not run.
- `tests/browser/tags_toolbar.mjs`: passed across 19 theme settings at 390px and 1280px, with native links and long-tag recovery also checked without JavaScript. `tests/browser/offline_board_toolbar.cjs`: passed on four themes at both widths, including tag selection, clearing, and an empty saved result.
- Feedback check reported no problems. Regenerated the feedback index and checked the diff for whitespace, expected scope, and reused components.

Study history: Intake and execution entry have no comparable R1 projection. Closeout records the delivered scope and verification. Acceptance is pending and no measured labor was recorded.
Commit and publication: Implementation commit reference pending in this record. Deployment and maintainer acceptance pending.

*— Codex · 2026-11-30 UTC*
