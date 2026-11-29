> **Feature plan:** [Step 1](./music_slideshow_step1_solution_assessment.md) · [Step 2](./music_slideshow_step2_feature_description.md) · [Step 3](./music_slideshow_step3_development_plan.md) · [Step 4](./music_slideshow_step4_implementation_summary.md)

Cycle: `v3/music_slideshow`. New cycle. Mode: staged, because "slideshow-like" can mean several different things and the choice is the maintainer's.

Debug mode: enabled ([debug log](./music_slideshow_debug_log.md))

Effort study: `railspike-effort` / `v3/music_slideshow`; host ledger [music_slideshow.md](../effort_ledger/music_slideshow.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

**Cycle estimate: 0.45** (was 0.40; revised for the Friday set)

## Original Query

For https://mitrapclub.com/music it would be nice to have a slideshow-like view.

## Understood Intent

Today `/music/` is a list: twelve rows per page, each a title, who shared it, and a small poster tile that opens a player under the row ([embed_presentation](../embed_presentation/embed_presentation_step1_solution_assessment.md), merged in PR #447). A list is good for scanning. It is weak for listening: a visitor reads titles instead of seeing the music, and moving from one track to the next means scrolling and finding the next small tile.

A slideshow view shows one track at a time, big: the poster, the title, who shared it, one Play control, and Previous / Next. It suits two moments: browsing what the club shares, and showing it to someone on a phone (the in-person demo habit). Whether tracks should advance on their own when one ends is an open question, covered below.

## Revised direction (2026-11-28)

Follow-up from the maintainer: "the top use case is that we want anyone from the club to be able to add links, and then at our friday meeting, we listen through them one by one on the board".

Read as: members share links on `/music/` all week. At the Friday meeting, the slides run on the room's big screen ("the board" read as that screen, not the site's Board page). The room plays the tracks in order, one at a time. So the slides start from the tracks shared since the last meeting, oldest first, and read from across a room. A [mockup](https://claude.ai/artifact/4yK59QXgcd8JxRFWr3K1hP) shows the big-screen slide, the phone share page and a phone slide.

This favours Option A. The night's set gets a readable address, for example `/music/slides/?since=2026-11-21`. Anyone can open it on the room's laptop or on a phone.

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*

## Problem

`/music/` offers no way to go through shared tracks one at a time, large, with a simple way to move to the next one.

Concepts touched: [Music section](../../concepts/music_section.md) (A–C: a second way to view the same tracks). [Media embed](../../concepts/media_embed.md) (A–C: the player and poster at full width). [No-script presentation](../../concepts/no_script_presentation.md) (A: works without script; B, C: falls back to the list). [Page theme](../../concepts/page_theme.md) (A–C: must look right in Underground and the other permitted themes). Feedback: no matching item in `docs/feedback/items/`.

## Option A – A slide page per track

**Estimate: 0.45** (original 0.40; adds the since-a-date set and the big-screen layout)

Each track gets a slide at a readable address, `/music/slides/<thread id>`. The slide fills the column: big poster, title, who shared it, one Play bar, and Previous / Next links to the neighbouring tracks in the `/music/` order. A "Slides" link on `/music/` opens the newest track. The server renders each slide, so links, sharing and the Back button work without script. With script, Previous / Next swap the slide in place, swipe and arrow keys move between slides, and the next poster loads early.

- Pros: every slide has a short, guessable, permanent address, so a track can be shared or bookmarked as a slide.
- Pros: works without JavaScript; script only makes it faster.
- Pros: reuses the existing player bar, poster store and thread order; no new data.
- Cons: needs a new route, page and template, plus the in-place swap script.
- Cons: a playing track stops when the visitor moves to the next slide (this is also true for B and C).

## Option B – A slideshow mode on `/music/`

**Estimate: 0.25**

A "Slides" toggle on `/music/` turns the current page of rows into one big card at a time, with Previous / Next, swipe and arrow keys. The toggle is remembered in this browser, set before first paint. No new address: the page is the same HTML for every viewer, and script changes how it shows.

- Pros: smaller; no route or template, only styles and one script.
- Pros: the list and the slides stay one page, so the share box stays at the top.
- Cons: a slide has no address of its own; sharing gives the whole page.
- Cons: without script the toggle does nothing; slides end at the page's twelfth track.

## Option C – Big swipeable cards in a row

**Estimate: 0.10**

`/music/` gets a strip of large cards that snap into place as the visitor swipes sideways, built with CSS alone.

- Pros: smallest; no script.
- Cons: sideways scrolling, which was set aside for the Zen strip for being hard to use.
- Cons: no Previous / Next or keyboard control; hard to tell where you are.

## Not in this cycle: playing the next track on its own

A "radio" mode that starts the next track when one ends needs to know when a player finished. YouTube reports this only through its player script, and Spotify and Bandcamp not at all. Adding YouTube's script needs dependency approval under `CONTRIBUTING.md`. It fits on top of A or B later as its own cycle.

## Recommendation

Option A, with the Friday set: slides open on the tracks shared since a given date, oldest first, sized for a big screen. It gives each slide an address, works without script, and reuses the player and posters from PR #447. A vertical slice is viable: Stage 1 can ship server-rendered slides with Previous / Next links alone, and the swipe and in-place swap can follow in a later stage. If addresses matter less than size, B is the lighter choice.

*— Claude · 2026-11-28 UTC · Model: claude-opus-5-5*
