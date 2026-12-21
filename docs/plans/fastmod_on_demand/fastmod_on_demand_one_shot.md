Cycle: v3/fastmod_on_demand · one-shot · [plans](../README.md) · [page serving item 7](../page_serving_checklist.md)
Debug mode: enabled
Effort study: railspike-effort · R1 / P2 · [ledger](../effort_ledger/fastmod_on_demand.md)
Extended estimates: enabled

**Cycle estimate: 0.36**

Storage changes: none
Status: Authorized for implementation after the planning commit
Branch: `perf/fastmod-on-demand` from freshly fetched `origin/main` at `24ebe9810`
Feedback: [PF-20261111-B26](../../feedback/items/PF-20261111-B26.txt), first visits
Predecessor: [PR #717](https://github.com/gulkily/v3/pull/717) deployed, [measurements](../page_serving_timing/page_serving_timing_one_shot.md)
Planning commit: pending

# Skip Fastmod work on reads independent of derived labels

Original request: “quite responsive. please proceed”

Authorization: 2026-12-21 UTC. Ilya reported the deployed site responsive and authorized the proposed item 7. Open a separate follow-up PR. No deployment, schema, policy, new score source, publishing, UI or parent Step 3 changes.

## Approach and boundaries

The ordinary GET path prepares a private score overlay during metadata validation. Even moving that call leaves QDB dispatch requesting the overlay before route selection. Keep one connection and make the need for derived labels a property of the reader.

- Extend `Http/RouteServices`. Keep `pdo()` as the safe default that prepares `Scoring/FastmodMetaRead` once per connection. Expose a way to reuse that connection without triggering preparation. A rebuild that replaces the file must reset both the connection and its preparation state. Keep docs restrictions, busy timeouts and existing fallback for unavailable scores.
- In `Application`, use that access for metadata, profile resolution and QDB viewer votes. Defer QDB thread reads to the existing route services in `Qdb/QdbExperience`. Preserve rejection, aliases and QDB results.
- Use it for `Http/RecentPageController` lists, thumbnails and post location, including standard Gallery. Keep Zen Gallery tag-aware. `Calendar/CalendarQuery` checks human approval labels independently of Fastmod's meta mapping. Preserve effective labels whenever a calendar tag is supplied. Unfiltered calendar results carry event, title and author fields.
- Ordinary board search uses `ReadModel/ThreadSearchPage` and `templates/pages/board_search.php`. Its rows omit the board's extra label line. `Http/ApiTextController::listIndex()` emits ID, title and reply count. Verify both with real derived labels before retaining either change. Keep board, tag, filtered calendar and thread reads on the default path.
- Update [effective tags](../../concepts/effective_tags.md) and [page timing](../../concepts/page_timing.md). Reuse [calendar](../../concepts/calendar.md) and [Fastmod scoring](../../concepts/fastmod_scoring.md) unchanged. Record the previous release observations in the epic.

## Verification and recovery

Check real application requests with automatic tagging on, signed out and signed in, including pagination, alternate views, QDB, actual tag membership and file replacement. Use existing request timings to prove the skipped work. Compare output with the default reader and sample local latency. Run the smoke set and affected tests. Review the diff, links and feedback. Roll back a reader to `pdo()` if it starts using effective labels. No migration or purge. Post-deploy timing and phone replay stay pending.

## Study history

2026-12-21 UTC · v1 / R1 / P2 · baseline `24ebe9810`. Single exposed Codex rater after production samples and code inspection. All three frozen hashes verified. Intake and execution entry **0.36** for shared connection lifecycle, reader selection, cross-profile checks and evidence. No blind intake. This child covers item 7 alone.

*— Codex · 2026-12-21 UTC*
