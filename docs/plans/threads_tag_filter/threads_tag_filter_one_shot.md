# Threads tag filter

Cycle: `v3/threads_tag_filter`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](threads_tag_filter_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/threads_tag_filter.md)

**Cycle estimate: unavailable. The design comparison used a 10-point complexity scale. No verified R1 estimate was captured at intake.**

Status: approved for implementation.

Original request: [Tags as a dropdown filter](https://zenmemes.com/threads/thread-20261130052828-57480fc0), PF-20261130-F03.
Authorization: Ilya selected the compact one-shot option on 2026-11-30: “let's do a, please”. The thread workflow authorizes a branch, PR, and thread reply.
Outcome: On the Threads list, Tags sits beside All and Liked and shows the active tag when selected. Choose a common tag, clear with Any tag, or open the full directory. The tag combines with view and sort. A searchable picker and the Recent filter (PF-20261129-F03) are outside this cycle.

Approach and risks: Use a native disclosure and ordinary links. Filter the listed thread rows by board tags or effective thread labels before pagination, using the same definitions as tag browsing. Keep filter state on view, sort, paging and deep links. Preserve native navigation without scripts and keep the saved Threads board consistent with the URL when offline.
Reuse decisions: Extend BoardPageController, BoardViewOptions, board_toolbar.php and the disclosure in board_sort.php. Reuse TagGrouping for popular tags, the board's existing row data and PageNavigation. Extend the saved board renderer and existing browser checks. The tag directory keeps its existing toolbar.
Completion conditions: Open Threads, pick a single tag and see matching threads plus the selection in the control. Change the view or sort, follow next-page links, then clear the tag. An empty filtered list offers recovery and the directory stays accessible.
Concepts touched: [Tag browsing](../../concepts/tag_browsing.md) covers the new entry point and boundary. Effective tags and no-script reading are reused.
Verification: Run smoke plus affected tests and feedback validation. Exercise phone and desktop toolbar, empty state, sorting and clearing, no-script links, and the offline snapshot where available.
Starting revision: `2ca5bd2801487b31282dec18482779386ac790d8`, branch `feat/threads_tag_filter`.
Planning commit: pending.

## Dated history

- 2026-11-30: Compared compact and searchable dropdowns. Ilya chose compact after the one-shot recommendation, with the active tag visible.
