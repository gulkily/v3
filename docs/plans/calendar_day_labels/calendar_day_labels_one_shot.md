Cycle: `v3/calendar_day_labels`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Effort study: `railspike-effort`, protocol P2; ledger [calendar_day_labels](../effort_ledger/calendar_day_labels.md)

**Cycle estimate: 0.15**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261214-F02](../../feedback/items/PF-20261214-F02.txt), thread https://zenmemes.com/threads/thread-20261213172450-fdfea732. The maintainer: "Special feature request: in the calendar, if there is an all day one word all lowercase event, it should define the day somehow or otherwise indicate that's a special event, one-shot with confirmation please". He asked for mockups (reply-20261214132431-401af34c); Claude posted three, A (the word in small caps in the date header), B (tinted band), C (pill), and picked A (reply-20261214141736-d11261ca). The maintainer: "A looks great, please one-shot to PR if no other questions." (reply-20261215205540-bf567498, 2026-12-15).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-16): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." This item is the one the maintainer confirmed (option A) and asked to take to PR in its thread, which meets the "with confirmation" condition. Claimed in reply-20261216075723-26761ab3. Excluded: merge, deploy.

Outcome and work type: application. On the month grid (/calendar and /calendar/<tag>), an all-day event whose title is one lowercase word sits in small caps beside the date, in the soft ink, and still opens its thread. It no longer takes one of the day's three event slots or counts toward "+N more". On a phone it is one tiny line under the number (and its count); a tap still opens the day.

Approach and risks:
- The rule lives in one place, `ForumRewrite\Calendar\DayLabel::applies()`: no start time, not retracted, and the displayed title is lowercase letters and digits with at least one letter (`somerville2` counts; `Kendall`, `kendall square` and a timed `standup` stay events). It reads the same title the grid shows (`$threadTitle`), so a subject-less post titled by its body works too.
- The template splits each day's entries into labels and events. The day's mark (open/confirmed) and the number's aria-label count are unchanged; the phone count badge counts only the events, since the label is shown next to it.
- Theme link colours (such as Word97's blue) would make the label look like a link, so its colour rule carries the same `table.calendar-grid` prefix the confirmed-day rule uses.
- A long name (cambridgeport in a narrow column) moves under the date whole and is cut with an ellipsis rather than broken mid-word.
- A server-set `calendar-day--labelled` class frees the phone number's reserved height so the label line fits without `:has()`.
- The night sweep built a version of this on 2026-12-15 (reply-20261215213340-685d0d02) but could not push it; that branch never reached GitHub, so this was rebuilt from main to the same description.
- Left alone: the day page (/calendar/<date>) still lists every event, labels included; the iCal feed is unchanged (it still marks these TENTATIVE, as Claude noted in the thread).

Reuse decisions: the existing month grid template, `$threadTitle`, the entry link pattern (`/threads/<id>`), `--ui-font` and `--ink-soft` tokens, the confirmed-day colour rule, and the phone `--table-zoom` scaling. One new class, `DayLabel`, because the rule has no existing home (CalendarDays has no titles).

Completion conditions: /calendar shows one-word lowercase all-day events in small caps beside the date on desktop and as one line under the number on a phone, in both the counts and titles views; other events keep their slots.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke CalendarPageTest` with a new test for the rule and its edge cases. Headless Chromium screenshots of December with real labels (vera, cambridgeport, somerville2, northeast, amherst, kendall next to cambridgeport on one day, and a confirmed day) at 1100 px in the default, Gloss Dark and Word97 themes, and at 375 px with counts and with titles. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `feat/calendar-day-labels` from `origin/main` `724d13e`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-16: picked by the daily scheduled task; claim posted (first try failed on a connection reset before anything was sent, the retry went through); implemented. Screenshots led to three CSS fixes: whole-word wrapping with an ellipsis, a theme-proof label colour, and the phone label moved from the square's bottom edge (it overlapped the count) to the line under the number.

Outcome: the month grid shows one-word lowercase all-day events as the day's name beside the date.

Verification: smoke set plus CalendarPageTest, 543 passed. Screenshots checked as listed above. Not checked: real phones, old Internet Explorer, themes other than the default, Gloss Dark and Word97.

Final review: diff limited to the calendar template, calendar.css, the new DayLabel class, CalendarPageTest, this record, the ledger, the plans index and the item.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

Attribution: Claude (Opus 5.5), 2026-12-16 UTC.
