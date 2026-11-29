> **Feature plan:** [Step 1](./music_queue_step1_solution_assessment.md) · [Step 2](./music_queue_step2_feature_description.md) · [Step 3](./music_queue_step3_development_plan.md) · [Step 4](./music_queue_step4_implementation_summary.md)

Cycle: `v3/music_queue`. New cycle; follows `v3/music_slides_open` (PR #473). Mode: staged, because adding tracks from a phone to the room's screen needs a design choice.

Debug mode: enabled ([debug log](./music_queue_debug_log.md))

Effort study: `railspike-effort` / `v3/music_queue`; host ledger [music_queue.md](../effort_ledger/music_queue.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

**Cycle estimate: 0.40**

## Original Query

When it begins, make a queue that's newest first, back forever, but allow people to insert things into the queue from their devices?

## Understood Intent

PR #473 makes the slides one queue: every playable track, newest shared first, with no end. This cycle adds the second half. While the slides run on the room's screen, people in the room use their own phones to put a track into the queue. It should play soon, not land at the far end or at the front of a list nobody is looking at.

"When it begins" reads as: the queue is fixed when the presenter opens the slides; additions made after that are inserted after the track that is playing.

## Problem

The room's screen has no way to learn that someone added a track from their phone, so a track shared during the meeting never comes up.

Concepts touched: [Music section](../../concepts/music_section.md) (A–C: slides gain inserted tracks). [Media embed](../../concepts/media_embed.md) (A–C: unchanged player). [Shared composer](../../concepts/shared_composer.md) (A, B: the `/music/` share box is how phones add). [Reaction record](../../concepts/reaction_record.md) (B: a "play next" mark is a record on a track). Feedback: no matching item in `docs/feedback/items/`.

## Option A – New shares go next

**Estimate: 0.25**

Phones use the share box already on `/music/`. The slides page remembers when it opened and checks the server every few seconds for playable tracks shared since then. Each new one is inserted right after the current slide, in the order shared, and its tile is marked "up next". Nothing new is stored: a track is still a #music thread.

- Pros: no new records or state; the share box people already know is the whole phone side.
- Pros: works for guests and members alike, signed or not.
- Cons: an old track can only be queued by sharing its link again.
- Cons: the phone gets no sign that the room picked it up, beyond the track appearing on the screen.

## Option B – New shares go next, plus "Play next" on any track

**Estimate: 0.40**

Option A, and each track (its `/music/` row and its thread page) gets a "Play next" control. A tap adds a small record to that track, like a like: a reply holding only `#playnext`. The slides page picks up those marks the same way it picks up new shares, and inserts the track next. Marks older than the slides' start are ignored.

- Pros: an old favourite can be queued without reposting it.
- Pros: the mark is an ordinary record in the repository, so it is visible and retractable like other labels.
- Cons: a new kind of mark to name, render and keep out of the reply list (the thread activity drawer already does this for `#like`).
- Cons: guests may need posting allowed for the tap to land.

## Option C – A live session with a join code

**Estimate: 0.80**

Opening the slides starts a session with a short code and a QR on screen. Phones join it, see what is playing, and add, remove or reorder tracks. The server keeps the session's queue.

- Pros: everyone sees the same queue and what plays now; the phone can act as a remote (the later idea from the room setup discussion).
- Cons: new server-side state outside the repository, which v3 avoids for content.
- Cons: much larger; overlaps the phone-remote cycle.

## Recommendation

Option B. It covers both ways people will want to add a track: a new link, and one already on the site. A vertical slice is viable: Option A alone ships first as Stage 1–2, and "Play next" follows in later stages of the same cycle. If you would rather start smaller, A alone is a complete feature. C fits better once the phone remote is wanted.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
