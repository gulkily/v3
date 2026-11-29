> **Feature plan:** [Step 1](./music_queue_step1_solution_assessment.md) · [Step 2](./music_queue_step2_feature_description.md) · [Step 3](./music_queue_step3_development_plan.md) · [Step 4](./music_queue_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./music_queue_debug_log.md))

Effort study: `railspike-effort` / `v3/music_queue`; host ledger [music_queue.md](../effort_ledger/music_queue.md). Standing P2 enrollment.

Extended estimates: enabled.

**Cycle estimate: 0.45**

Step 3 approved 2026-11-29 ("approved step 3"). Branch `feat/music_queue` from `8272a89f9`. Planning commit `6a17678f0`. Step 4 entry: **0.45**, reaffirmed from Step 3.

## Stage 1 - Additions answer and flag

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `ReadModel/TagPage.php`: `addedSince(PDO, tag, afterUtc, limit = 200)`. Shares: listed #music roots first posted after the time. Marks: replies in those threads after the time whose body mentions `#playnext` (the listed-roots SQL joined to a second `posts` row). Oldest first.
  - `MusicPageController::added(after)`: keeps playable threads (`MediaEmbedDetector`) and marks that are hashtag-only and carry `playnext` (`ThreadLabels::isTagOnly`, `fromBody`). Plain text: `Checked-At`, `Next-After`, then one block per addition (`Thread-ID`, `Kind`, `Added-At`, `Href`). `Next-After` reaches two minutes back from now (never before the request's `after`), so a record that reaches the read model late is still seen; the slides drop repeats.
  - Unreadable `after`: 400 with `Error:` and `Detail:` naming the step `music queue added`.
  - Route `/music/slides/added.txt`, before the slide route; `Cache-Control: no-store`; 404 without the Music page or either flag.
  - `FORUM_MUSIC_QUEUE_ENABLED` ("Music queue"), on by default, requires Music slides.
  - `music_slides.php`: with the queue on, the root carries `data-music-queue-opened-at` (server time at render) and `data-music-queue-src`.
- Verification:
  - New `MusicQueueTest`: a share after the time and a bare `#playnext` mark on a 2025 track appear, oldest first; a share before the time, a mark before it, a text-only post, a mark with other words and a mark on a non-music thread do not; bad `after` answers 400 with Details; the slides carry the queue attributes; flag off answers 404 and drops them; zenmemes answers 404.
  - `./v3 test --smoke MusicQueueTest MusicSlidesPageTest MusicPageTest FeatureFlagEvaluatorTest`: 511 run, 511 passed. Full suite not run.
  - Check cost: two indexed, time-bounded queries; each test answer returns in a few milliseconds. A timing against mitrapclub's real data is pending deploy.
- Notes: none.
- Estimate details: original scope: the two queries and their edges; uncertainty low. Unchanged.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
