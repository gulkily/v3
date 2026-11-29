> **Feature plan:** [Step 1](./music_slideshow_step1_solution_assessment.md) · [Step 2](./music_slideshow_step2_feature_description.md) · [Step 3](./music_slideshow_step3_development_plan.md) · [Step 4](./music_slideshow_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./music_slideshow_debug_log.md))

Effort study: `railspike-effort` / `v3/music_slideshow`; host ledger [music_slideshow.md](../effort_ledger/music_slideshow.md). Standing P2 enrollment.

Extended estimates: enabled.

**Cycle estimate: 0.50**

Step 3 approved 2026-11-28 ("approved step 3"). Branch `feat/music_slideshow` from `6a8187f76` (main moved on from the Step 1 starting revision `619b53d5e`; nothing in between touches the music page). Planning commit `0f20b4926`. Step 4 entry: **0.50**, reaffirmed from Step 3.

Enhancement requests carried from Step 3: `music_room_setup` (sound check, speaker picker, full screen, keep awake, test pattern, mic check) stays a follow-up cycle; nothing from it is built here.

## Stage 1 - The set and a plain slide

**Original estimate: 0.12**
**Retrospective: 0.12**

- Changes:
  - `ReadModel/TagPage.php`: `since(PDO, tag, DateTimeImmutable from, limit = 200)` returns IDs of listed #music threads first posted at or after the instant, oldest first. Same membership SQL as `/music/` and `/tags/music`.
  - `Http/MusicPageController.php`: `slides(?threadId, since)` returns status plus HTML or a redirect location. `since` is a local day in the site's calendar time zone; absent means the last 7 days. Only the current thread and up to 9 tile neighbours are loaded. `slidesHref()` and `defaultSince()` are public for the `/music/` entry.
  - `Application.php`: `/music/slides/` and `/music/slides/<thread id>`, gated by `musicSection` and the flag; a thread outside the set gets a 303 to the set's start.
  - `templates/pages/music_slides.php`: date form, "3 / 9", title linking to the thread, who shared it and when, Previous and Next links. Unreadable date: short message, link to the last week, closed Details naming the step and value (HTTP 400).
  - `FeatureFlagRegistry.php`: `FORUM_MUSIC_SLIDES_ENABLED` ("Music slides"), on by default, Rendering group.
  - `SiteProfileRegistry.php`: mitrapclub gets `calendarTimeZone` `America/New_York`. The only other reader is the calendar's .ics feed, which now carries Eastern times for mitrapclub.
- Verification:
  - `./v3 test --smoke MusicSlidesPageTest MusicPageTest FeatureFlagEvaluatorTest`: passed (509 run). Full suite not run.
  - New `MusicSlidesPageTest`: order and the 23:30-Eastern edge; untagged threads left out; Next/Previous keep the day; default last-week set; empty set; impossible date (400, Details); redirect for a thread outside the set; 404 on other sites and with the flag off.
- Notes:
  - First draft compared times with `julianday()` to accept offset timestamps. Records reject anything but `…Z` (the test write failed on `+00:00`), so plain text comparison is exact and keeps the index-friendly form.
- Estimate details: original scope: route, query, errors; uncertainty low. Unchanged.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
