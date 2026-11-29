Cycle: `v3/music_slide_open_player`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [music_queue](../music_queue/music_queue_step4_implementation_summary.md) (PR #477, merged)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/music_slide_open_player`; host ledger [music_slide_open_player.md](../effort_ledger/music_slide_open_player.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.05**
Status: implemented and verified locally; next permitted action: PR (merge and deploy need the maintainer)

## Original request

2026-11-29, after PR #477 was merged: "this looks great. one request: just on this page, the embed should auto-open/auto-display, since it's going to be the only one on the page, and it's the main purpose of the page. (should not auto-play if we can help it, but be one click away from playing)"

## Authorization

A small, clear change to merged code, on the Music slides page only. Mode: one-shot, because the outcome is fixed and the change is a few lines in one script. Merging and deploying stay with the maintainer.

## Outcome and work type

Application change. On `/music/slides/`, a slide's player is open as soon as the slide shows: on first load and after Back or Forward. It loads without the start request, so the provider's own play button is one click away. Next, Previous, a tile tap, the arrow keys and a swipe keep starting the track, as approved in `music_slideshow`.

Excluded: posts, `/music/` rows and every other page keep the closed poster or bar. Without JavaScript nothing changes, because the player frame needs the script to load.

## Approach and risks

`music_slides.js` opens the slide's `details[data-media-embed-card]` without the `tapped` mark, so `media_embed_inline_player.js` loads the frame without `autoplay=1` (`withAutoplay` adds it only for a tap). Moves that start a track keep marking it tapped.

Risk: a browser may start a track anyway (some providers remember a viewer's autoplay setting). Mitigation: none needed from us; we never send the start request on these opens.

## Reuse decisions

`media_embed_inline_player.js` unchanged: its toggle handler already loads without autoplay when the open was not a tap. `music_slides.js` gains one `show()` beside `start()`.

## Completion conditions

- First load: the player frame is loaded, its address has no `autoplay=1`.
- Back: the same.
- Next and arrow keys: the frame's address carries `autoplay=1`, as before.

## Concepts touched

[Music section](../../concepts/music_section.md): the Slides paragraph notes the player is open on arrival.

## Verification and recovery plan

`tests/browser/music_slides.mjs` updated (first load and Back open without autoplay; moves still autoplay); `MusicSlidesPageTest`, `MediaEmbedInlinePlayerScriptTest`, smoke set.

Starting revision and branch: `feat/music_slide_open_player` from `463b80636`.
Planning commit: `4fcd7682d`.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-11-29: `music_slides.js` gains `show()`: opens the slide's player without the tapped mark. Called once the page has loaded, and after a swap that does not start a track (Back, Forward). Moves that start a track still call `start()`.
- 2026-11-29, correction: the first try opened the player as soon as the script ran, then on `DOMContentLoaded`. In the browser test both left the frame empty: the player script had not taken the open yet. Opening on `load` fills the frame every time.
- 2026-11-29: a tile tap keeps starting its track, as approved in `music_slideshow` (the first draft of this record listed it with arrivals; corrected before code).

## Outcome

Delivered as planned. Not changed: the open player's own bar (Close and the provider link) stays as on post pages.

## Verification

- `node tests/browser/music_slides.mjs`, passed: in Underground and Underground Dark at 1920, 1280 and 390 the player frame is loaded on arrival and spans the media column at 16:9 or taller; on arrival its address has no `autoplay=1` and the player is not marked tapped; Back loads the player without a start request; Next, ArrowRight and the queue inserts still send `autoplay=1`. Screenshot at 1280 reviewed (a stub frame stands in for YouTube).
- `./v3 test --smoke MusicSlidesPageTest MediaEmbedInlinePlayerScriptTest`: passed. Full suite not run.
- Pending on deploy: that YouTube shows its own play button and does not start on arrival in desktop Chrome and on the iPhone.

## Final review

`git diff origin/main` reviewed: one script, the browser test, the concept file and this record; no new dependency.

## Study

Intake 0.05. Closeout retrospective **0.05**. Single exposed Claude rater. Maintainer judgment pending. Measured time unknown.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
