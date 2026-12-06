Cycle: `v3/post_records_source_links`; Mode: one-shot; Record/index: [plans index](../README.md). Follows [post_records](../post_records/post_records_step4_implementation_summary.md) and [post_file_windows](../post_file_windows/post_file_windows_one_shot.md).

Effort study: `railspike-effort` / `v3/post_records_source_links`; host ledger [post_records_source_links.md](../effort_ledger/post_records_source_links.md). Standing P2 enrollment.

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review (PR).

Original request: the maintainer in session, 2026-12-06, about https://mitrapclub.com/posts/thread-20261205224646-d469e912: "1) one of the source links goes to 'Invalid source path' message 2) i want the same popup windows with the file content as other pages, instead of going straight to the file". No matching feedback item.

Outcome and work type: application change.
1. The Records table's Format row linked `/source/current/records/post-formats/…`, which `SourcePathValidator` did not list, so `/source/*` answered 400 "Invalid source path". The validator now accepts `records/post-formats/post-format-*.txt` (and its `.asc`). The other families the Records table links were already listed.
2. The Records table carries `data-file-windows`, so its source/receipt links open in the same file windows as the post's details table (`public/assets/file_windows.js`, already loaded on the post page).

Reuse decisions: no new component. `file_windows.js` is reused unchanged; its click handler already covers any `[data-file-windows] a[href^="/source/"]`. The Kind links go to `/records/…` pages and are not affected.

Noticed, not changed: `SourcePathValidator` also omits `records/post-timestamps/` (.json), `records/key-retirements/` and the private-access confirmation families. The approval history links key-retirement records, so that link likely shows the same error. Left alone because the private-access families need a decision about what is public.

Known limitation: file windows open below their table. The Records table sits low on the page, so its windows are clamped to the bottom of the screen and can cover the lower rows' links until closed.

Verification:
- `./v3 test --smoke CanonicalRecordParsersTest WriteApiSmokeTest::testPostPageListsItsRecordsBehindTheFlag`: 506 run, 506 passed. New `testPostFormatRecordsAreServableSourcePaths`; the Records test now checks the attribute and that each source link renders a record. The full suite was not run.
- Live mitrapclub post page in headless Chromium at 390px and 1100px with the attribute added in the page: a Records source link opens a file window with the record text; the page does not navigate.
- Not checked: the Format link end to end on production (needs deploy); Firefox and iPhone Safari.

Commit/merge/publication status: branch `fix/post-records-source-links`; not merged.

Attribution: Claude · 2026-12-06 UTC · Model: claude-opus-5-5
