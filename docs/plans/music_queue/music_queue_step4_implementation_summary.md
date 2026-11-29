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

## Stage 2 - The client queue on the slides

**Original estimate: 0.14**
**Retrospective: 0.14**

- Changes:
  - `music_slides.js`: with `data-music-queue-src` present, checks `added.txt` every 10 seconds (8-second timeout) from the page's server-side opening time, moving `after` to each answer's `Next-After` (never before opening). Each new addition (by thread, kind and time) goes into an up-next list unless it is the current slide or already queued; its slide is fetched ahead.
  - Moves now go through one `move()`: Next, ArrowRight and a left swipe take the first up-next track (saving the slide's own Next as the resume point), then the resume point, then the slide's Next. A track already played from Up next is skipped when the queue reaches it. Previous, ArrowLeft and a right swipe retrace the slides shown, falling back to the slide's own Previous. Tiles still jump. Back and Forward never start a track.
  - "Up next" line under the bar, naming queued tracks from their prefetched slides; redrawn after each swap.
  - Two failed checks in a row show "New tracks aren't arriving. Still trying." with a closed Details (step `music queue check`, error, time waited, `after`, online state); the next good check clears it.
  - `music_slides.php`: disabled Previous and Next carry `data-music-slides-step`, so Next on the last slide still plays queued tracks.
  - `music-slides.css`: Up next line in the accent colours; notice styles.
- Verification:
  - `music_slides.mjs` queue block (Playwright clock for the 10-second checks), passed: a `#playnext` mark posted before opening is never inserted; a guest share and a guest `#playnext` mark posted after opening appear as "Up next: Queued Artist – Shared During The Meeting · Jay Electronica, Ronald Reagan – Real Magic", in the order added; Next plays the share with `autoplay=1`, then the marked track; Up next empties; Next resumes at the track after the one that was current; Previous retraces marked, shared, then the original slide; walking the queue on skips the already-played marked track; an aborted check twice shows the notice with Details, a good check clears it. Screenshot at 1280 reviewed.
  - The rest of `music_slides.mjs` passed unchanged except one step: after a Previous, the test no longer taps the player open, because Previous already starts it (it had closed the autostarted player).
  - `./v3 test MusicQueueTest MusicSlidesPageTest MediaEmbedInlinePlayerScriptTest`: passed.
- Notes:
  - A guest `#playnext` reply posted with a plain form on mitrapclub succeeded in the browser fixture; Stage 3 adds the button and the return.
  - The queue lives in one browser tab: a reload starts a new queue from that moment.
- Estimate details: original scope: queue and history edge cases; uncertainty medium. Unchanged.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

## Stage 3 - Play next on /music/ rows

**Original estimate: 0.10**
**Retrospective: 0.10**

- Changes:
  - `thread_row.php`: optional `rowAction` slot, drawn under the row.
  - `music.php`: each playable row gets a plain Play next form posting a reply with body `#playnext` to `/compose/reply`, returning to `/music/?queued=<thread>`. The row named by `queued` shows "Queued" instead. Text-only rows get nothing; the queue flag (or slides flag) off hides it.
  - `MusicPageController::page(page, queued)` and its route pass `playNext` and `queuedId`.
  - `ComposeAndAccountKeyController::resolveComposeReplyReturnTo`: on a site with the Music page, a return of exactly `/music/?queued=<this thread>` is honoured, like the guestbook's and support wall's returns; anything else still goes to the thread.
  - `site.css`: the button sizes to its label (44px tall); in a closed-player row it sits under the title.
- Verification:
  - `MusicPageTest::testPlayNextOnPlayableRowsPostsAMarkAndComesBackQueued`: form on playable rows only; Queued row; a signed-out POST stores a `#playnext` reply and returns to `/music/?queued=…`; a forged return for another thread goes to that thread; flag off hides the button.
  - `music_slides.mjs`: tapping Play next at 390px lands on `/music/?queued=…` with the row marked Queued and nothing scrolling sideways; screenshot reviewed. The queue block's guest marks use the same form fields. Passed.
  - `music_share.mjs`: passed. `./v3 test --smoke MusicPageTest MusicQueueTest MusicSlidesPageTest FeatureFlagEvaluatorTest`: passed. Full suite not run.
- Notes:
  - Deviation: Play next always posts as guest. It is a plain form, and the share box's lazy signing binds to the composer, not to other forms. Signing it is a follow-up if the maintainer wants marks attributed.
  - A `#playnext` reply is a reply: it moves its track to the top of `/music/`, which sorts by latest activity, and it shows in the thread unless `FORUM_THREAD_ACTIVITY_DRAWER_ENABLED` is on. That flag's value on mitrapclub is not in the repository; the maintainer decides.
- Estimate details: original scope: compose return rule and row slot; uncertainty medium. Unchanged.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

## Stage 4 - Concept update and the meeting replay

**Original estimate: 0.05**
**Retrospective: 0.05** (work in this session; the replay is pending)

- Changes: `docs/concepts/music_section.md` Queue paragraph and source links; ledger closeout.
- Verification:
  - Concept links resolve; `git diff --check origin/main` clean.
  - Final diff review against `origin/main`: changes stay in the slides and Music page, their controller, `TagPage`, the reply return rule, styles, flag, tests and docs; no new dependency.
  - **Pending, needs deploy and a meeting:** the room laptop runs Play all signed out; one phone shares a link and another taps Play next as a guest; both reach Up next and play. Also pending: one `added.txt` timing on mitrapclub's data, and the projector and iPhone checks carried from `music_slideshow`.
- Notes: none.
- Estimate details: unchanged.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

## Closeout

- Stages 1–4 done, one commit each after the planning commit `6a17678f0`.
- Completion Contract: additions, Up next, resume and skip, Previous, failure notice and recovery, Play next with its return, and both flags are covered by `MusicQueueTest`, `MusicPageTest`, `MusicSlidesPageTest` and `tests/browser/music_slides.mjs`. Release and the meeting replay are pending.
- Tests run: `./v3 test --smoke MusicPageTest MusicQueueTest MusicSlidesPageTest FeatureFlagEvaluatorTest` (512 passed); `MediaEmbedInlinePlayerScriptTest`; `node tests/browser/music_slides.mjs`; `node tests/browser/music_share.mjs`. Full suite not run. No baseline failures met.
- Open for the maintainer: whether Play next should be signed (it posts as guest now), and whether to turn on the thread activity drawer on mitrapclub so `#playnext` replies fold away.
- Retrospective scope assessment: **0.45**, matching Step 3. Single exposed Claude rater. Maintainer judgment pending. Measured time unknown.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
