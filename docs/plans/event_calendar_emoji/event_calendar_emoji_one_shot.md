# Events show their date without a calendar emoji — one-shot

Cycle: `v3/event_calendar_emoji`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](event_calendar_emoji_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/event_calendar_emoji`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/event_calendar_emoji.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.02**

Status: implemented; PR open. Next: merge and deploy, on the maintainer's word.

## Request and authorization

The maintainer, 2026-12-25 23:59 ET: "please help me with this one", with a link to the branch `chore/calendar-emoji-item`. That branch only filed the feedback item and is already merged (PR #753), so the request is read as: fix the item. Authorizes a one-shot to a PR. Merging and deploying wait for his word.

Feedback item: [PF-20261225-B09](../../feedback/items/PF-20261225-B09.txt).

## Outcome and work type

Application change: the date line under an event starts with the date. The 📅 before it goes, because an iPhone draws it as a page reading "JUL 17". This covers the thread page, board rows and cards, which share one block.

Storage changes: none.

## Reuse decisions

Edit `templates/definitions/event_block.html` and recompile with `./v3 render-definitions`. The calendar's day page already lists events without the emoji.

Drawing an icon with the event's own day was considered. The date is written right there, so the icon would repeat it; AGENTS.md favors removing.

## Risks

- Board rows are also drawn in the browser from `definitions.js`; the compile step keeps both copies the same.
- Pre-built pages and pages saved on a device keep the emoji until they are refreshed.

## Concepts touched

[Post event metadata](../../concepts/post_event_metadata.md): used unchanged.

## Completion conditions

No event block, from the server or the browser, contains 📅, and the date, times, place and link are otherwise unchanged.

## Verification plan

Smoke set plus the render definition, event and calendar tests; a search for other calendar emoji in shipped files. Full suite not run.

Starting revision: `fddd49e5d` (`main`); branch `fix/event-calendar-emoji`.
Planning commit: `7f2301717`.

## Study history

2026-12-26T05:00Z; scope v1; reference R1. Claude, single exposed rater, after reading the template and tests. Intake **0.02**.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

- Closeout: retrospective scope assessment **0.02**. Maintainer judgment pending.

## Execution history

- `templates/definitions/event_block.html`: the 📅 and the space after it are gone; `event_block.php` and `definitions.js` recompiled.
- Seven saved rows in `tests/fixtures/render_definitions/` regenerated; each differs only by the emoji.
- `EventWhenRecordTest` and `WriteApiSmokeTest` now expect the date first in `event-block__date`.

## Verification

- `./v3 test --smoke` with the three render definition tests, `EventWhenRecordTest`, `EventStatusTest`, `CalendarPageTest` and the two event tests in `WriteApiSmokeTest`: 568 run, 568 passed.
- `./v3 render-definitions --check` passes.
- No calendar emoji (📅, 📆, 🗓) is left in `templates/`, `public/` or `src/`.
- Not checked: a browser or an iPhone, and production after deploy. Full suite not run.

## Outcome

Delivered to a PR: an event's date line starts with its date. Storage changes: none. Final diff reviewed; only the files above, the feedback item and this record changed.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
