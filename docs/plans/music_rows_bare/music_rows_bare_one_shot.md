# Music rows without poster or reply count

Cycle v3/music_rows_bare · One-shot · [Plans](../README.md)

Effort study: `railspike-effort` / `v3/music_rows_bare`; host ledger [music_rows_bare.md](../effort_ledger/music_rows_bare.md). Standing P2 enrollment. Extended estimates: disabled.

**Cycle estimate: 0.05**

Status: implemented, PR open; next permitted action: maintainer merge.

## Original request

"https://mitrapclub.com/music/ this page doesn't need: poster usernames, reply counts. please one-shot to pr" (Ilya, 2026-11-28).

## Authorization

A bounded one-shot through an open PR: what a /music/ row shows. Not authorized: other pages' rows, the share box, the player.

## Outcome

Music rows show the title, the date and the player. The reply count and the poster's name are gone from /music/ only; the Board, Recent, tag and user pages keep them. The thread page still shows both.

## Reuse decisions

- `partials/thread_row.php` gains one optional switch, `rowBare`, next to the Music page's existing `rowPlayer` options. It skips the count paragraph and passes `withAuthor: false` to the existing `$rowMeta` helper (already used that way elsewhere). No CSS change: the count's grid column is `auto` and collapses when the element is absent.

## Risks

- **Pending chip.** `$rowMeta` still appends the Pending pill for an unapproved author; kept, as it is a moderation cue rather than a name.

## Completion conditions

`./v3 test --smoke MusicPageTest BoardListTest` passes, with a new test checking a Music row has no count or poster and keeps the date, while the same thread on the Board still shows both. PR open. Concept [Music section](../../concepts/music_section.md) wording updated. Feedback: no matching item in `docs/feedback/items/`.

Starting revision and branch: `619b53d5e`, `feat/music_rows_bare`.

## Study history

- 2026-11-28 UTC, intake and entry: **0.05**. Claude, single exposed rater. R1 not reverified this session.
- 2026-11-28 UTC, closeout: retrospective **0.05**. Same rater.

## Verification

- Passed: `./v3 test --smoke MusicPageTest BoardListTest` (504 run, 504 passed), including `MusicPageTest::testRowsLeaveOutTheReplyCountAndThePoster`.
- Not run: the full suite; `tests/browser/music_share.mjs` (it checks the share box and players, not the removed elements); a look on the phone.

## Final review

Diff: the switch in `thread_row.php`, one line in `music.php`, one test, one concept sentence, this record, the index and the ledger.

— Claude · 2026-11-28 UTC · Model: claude-opus-5-5
