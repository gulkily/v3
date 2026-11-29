Cycle: `v3/music_slides_open`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessor: [music_slideshow](../music_slideshow/music_slideshow_step4_implementation_summary.md) (PR #468, merged)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/music_slides_open`; host ledger [music_slides_open.md](../effort_ledger/music_slides_open.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.15**
Status: implemented; PR #473 open (merge and deploy need the maintainer)

## Original request

2026-11-28, after PR #468 was merged: "i think instead of friday listen, it should just extend infinitely, we can decide when to cut. please restrict it to things that have a playable component"

Asked which way the slides should run, the maintainer answered: "when it begins, make a queue that's newest first, back forever, but allow people to insert things into the queue from their devices?"

## Authorization

The first message asks for a bounded change to merged code: no week cut-off, playable tracks only. The answer fixes the order: newest first, back forever. Mode: one-shot, because the outcome is clear and small. Inserting into the queue from other devices needs a design choice (how a phone reaches the room's screen), so it is a separate staged cycle, `music_queue`, starting at Step 1. Merging and deploying stay with the maintainer.

## Outcome and work type

Application change. Normal entry: mitrapclub.com → Music → the link under the share box, or `/music/slides/`.

- The slides are every #music thread whose post has a playable link (YouTube, Spotify, SoundCloud, Bandcamp, TikTok), newest shared first, with no end. Next goes to older tracks; Previous to newer ones. Text-only #music posts are left out.
- `/music/slides/` opens on the newest track; `/music/slides/<thread id>` opens one. The date form and `?since=` go away; an old `?since=` address still opens (the value is ignored).
- The "Friday listen · N tracks since …" link becomes "Play all · N tracks", shown when there is at least one playable track.
- Unchanged: in-place moves, Next starts the track, Back never starts one, the flag, no-script links.

Excluded: inserting into the queue from other devices (`music_queue`); a setting for the start point.

## Approach and risks

- Order by `root_post_created_at` descending (when it was shared), not by latest activity like `/music/`, so a reply does not move an old track to the front.
- Playable is decided by `MediaEmbedDetector` on `body_preview`, as the `/music/` rows already do. One query reads IDs and previews newest first; PHP keeps the playable ones. Risk: a large archive makes each slide read every #music preview. Early validation: count of #music threads on mitrapclub (tens today). Mitigation: a cap of 2,000 previews, recorded here; revisit if the club passes it.
- Risk: removing `since` breaks a bookmarked address. Mitigation: the parameter is ignored, never an error.

## Reuse decisions

- Membership: `TagPage::base()` membership SQL, extended with a newest-first read that returns IDs and previews (replaces `since()`, which has no other caller).
- Playable test: `MediaEmbedDetector` (same as `MusicPageController::page()`).
- Page, script, styles, flag: the existing `music_slides.php`, `music_slides.js`, `music-slides.css`, `FORUM_MUSIC_SLIDES_ENABLED`.

## Completion conditions

- End to end: the link opens the newest playable track; Next walks back through older ones until the oldest; Previous returns; text-only posts never appear.
- Recovery: no playable track shows "No tracks yet"; a thread that is not playable or not in the set redirects to `/music/slides/`.
- Release: PR merged and deployed by the maintainer.

## Concepts touched

[Music section](../../concepts/music_section.md): the Slides paragraph changes (order, playable only, no date). [Media embed](../../concepts/media_embed.md): used unchanged.

## Verification and recovery plan

`MusicSlidesPageTest` rewritten for the new order and filter; `MusicPageTest` link test updated; `tests/browser/music_slides.mjs` updated (newest first, Next goes older, a text-only post absent); `music_share.mjs` rerun; smoke set. Projector and iPhone checks from `music_slideshow` stay pending on deploy.

Starting revision and branch: `feat/music_slides_open` from `dcfb654f9`.
Planning commit: `f6f659932`.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-11-29: `TagPage::since()` replaced by `newestShared()` (IDs and previews, newest shared first, capped at 2,000). `MusicPageController::slides()` keeps only threads whose preview has a recognized player link; `slidesHref()` drops `since`; the default-week helpers are gone. `Application.php` no longer passes `since`; an old `?since=` address opens the queue.
- 2026-11-29: `music_slides.php` loses the date form and the unreadable-date error (nothing left to read); the empty state is "No tracks yet". The text-only branch on a slide is gone, since such posts have no slide. `music-slides.css` loses the form styles.
- 2026-11-29: `/music/` link: "Play all · N tracks" (all playable tracks).
- 2026-11-29, correction: the merged `MusicPageTest` Friday listen test, and its replacement at first, failed inside the smoke run but passed alone. Each wrote posts after a first render and relied on a second `Application` refreshing the read model, which does not happen after other smoke tests run. The replacement writes all posts before its first render. Not investigated further: why the refresh depends on earlier tests.
- 2026-11-29: `mitrapclub`'s `calendarTimeZone` stays; its calendar feed still uses it.

## Outcome

Delivered as planned: the slides are every playable #music track, newest shared first, with no end; "Play all" replaces Friday listen. Inserting tracks from other devices is the separate staged cycle `music_queue` (Step 1 next).

## Verification

- `./v3 test --smoke MusicSlidesPageTest MusicPageTest FeatureFlagEvaluatorTest`: 509 run, 509 passed. Full suite not run.
- `MusicSlidesPageTest`: newest share first; a 2025 track included; text-only post and untagged video left out; a reply does not move an old track forward; Previous newer, Next older; old `?since=` address opens; empty queue; text-only thread redirects.
- `node tests/browser/music_slides.mjs`: passed (fixture now in queue order with a text-only post; Play all names 9 tracks; no-script links; the rest of the earlier checks unchanged). Screenshot at 1920 in Underground reviewed.
- `node tests/browser/music_share.mjs`: passed.
- Pending on deploy, carried from `music_slideshow`: projector readability, sound on Next in desktop Chrome, iPhone behaviour.

## Final review

`git diff origin/main` reviewed: changes stay in the slides controller, query, template, styles, link, tests and concept file; no leftover `since` handling; no new dependency.

## Study

Intake 0.15 (above). Closeout retrospective **0.15**. Single exposed Claude rater. Maintainer judgment pending. Measured time unknown.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
- 2026-11-29: implementation commit `e87f95f0a`; PR #473 opened.
