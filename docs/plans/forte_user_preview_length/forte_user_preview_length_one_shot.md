# Forte Users: a shorter thread and post list in the preview

Cycle: v3/forte_user_preview_length
Debug mode: enabled by the checkout marker
Effort study: railspike-effort, R1, P2. [Ledger](../effort_ledger/forte_user_preview_length.md)
Extended estimates: enabled (no separate stages or options in this cycle)
**Cycle estimate at intake: 0.03** (single exposed Claude rater; the preview template and its controller were read before this estimate).
Storage changes: none

## Request and authorization

On 2026-12-31 the maintainer's screenshot of the user preview at `/forte/users/` showed every thread of a user with 1467 threads. Reported back as a defect; his answer: "it should be more than 20, but probably less than 1467, although 1467 did not seem to cause any issues", then "please do the bugs as 4 one-shots". Sibling cycles: [key history link](../forte_user_key_link/forte_user_key_link_one_shot.md), [thread order](../forte_user_thread_order/forte_user_thread_order_one_shot.md). No matching item surfaced in `docs/feedback/items/`.

## Outcome

The preview lists at most 100 threads and at most 100 posts. When a list is cut, one link under it names the full count ("All 1467 threads") and opens `/forte/user/<name>`, which already lists everything. The counts in the preview header stay the full counts.

## Decision

100: inside the maintainer's range (more than 20, less than everything), and the limit the repository's own paged identity history uses as its ceiling. One constant in the template; easy to change.

## Reuse

Slice in `templates/partials/paned_user_detail_pane.php`; the controller and query stay as they are, because the header counts and the Active/Joined dates need the full lists. The link reuses the existing `/forte/user/<name>` page and plain paragraph markup; no new CSS, script, route or flag (defect fix, no new behaviour to switch off).

## Out of scope

Fetching fewer rows from the database (the maintainer saw no cost at 1467). Paging inside the preview. Thread order (sibling cycle).

## Risks and verification

- Risk: the header counts shrink with the slice. Check: the test asserts the full count in the header.
- `UserAccessTest`: a user with 101 threads gets 100 thread links and "All 101 threads"; a short list gets no such link.
- `./v3 test --smoke UserAccessTest`. Full suite not run.

Concepts touched: Forte users view (user detail pane). No inventory change proposed.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*

Planning commit: 3e5e1131193064443d3af0a327c1fffc5686f6c5

## Verification and outcome (2026-12-31)

- Changed: `templates/partials/paned_user_detail_pane.php` slices both lists to `$previewLimit` (100) and adds the "All N threads" / "All N posts" links. New test `UserAccessTest::testFortePreviewCutsLongListsAndLinksToTheFullOnes` (about 2.7 s: it writes 100 threads).
- Passed: `./v3 test --smoke UserAccessTest`, 542 run, 542 passed. The full suite was not run.
- Passed: header count stays the full count (asserted).
- Pending: no browser check was made in this workspace. The reported condition (ilyag's preview on zenmemes.com) needs a look after deploy.
- Execution entry estimate reaffirmed at 0.03. Closeout retrospective: **0.03**. No scope changes. Maintainer judgment pending, including whether 100 is the right number.

*— Claude · 2026-12-31 UTC · Model: claude-fable-5-2*
