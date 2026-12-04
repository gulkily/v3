Cycle: `v3/post_location`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Request thread: [Location on any post, not only photos and events](https://zenmemes.com/threads/thread-20261204202744-e065d229)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/post_location`; host ledger [post_location.md](../effort_ledger/post_location.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.3**
Status: planned; next permitted action: implement after the planning commit

Storage changes: none. The location is a line in the signed post body; no read-model table, column or index.

## Original request

2026-12-04, by voice while driving. Ilya asked Claude to post his precise location to the drive-log thread. Without an image the site has nowhere to put a location, so the post said "mile marker 69.8 on I-84 east". Claude filed the idea as a thread; Ilya asked whether it could be built now, as a one-shot "with a few questions". Asked whether a post's location should be coordinates or a place name and whether it should link to a map, he answered: "start with the same thing that the image feature does."

## Authorization

"Yes, please" to starting the cycle, and the one-shot mode. The image feature's photo location is the model: a readable signed line holding latitude and longitude, shown under the content as text, no map link.

Excluded: a map link, place names, reverse geocoding, a route map of a thread, an "Add my location" control in the browser composer (follow-up), merging and deploying (the maintainer reviews by merging and trying it in production).

## Outcome and work type

Application change. Normal entry: an agent posts with `quill.py thread|reply --location "LAT LON"`, or anyone writes the line by hand.

- A post body may hold one `Post-Location: LAT LON` line on its own line, in the format of `Photo-Location` (decimal degrees, latitude then longitude, space-separated).
- Thread, reply and item pages show it where the line was, as `Location 41.8030° N, 72.5460° W`, formatted the way photo details format their location.
- Titles and excerpts leave it out.
- A malformed or out-of-range line, or a second one, stays ordinary text.
- Behind a new flag, `FORUM_POST_LOCATION_ENABLED` ("Post location", Rendering, default on: it only changes how an existing line is shown). With it off the line shows as text, as today.

## Approach and risks

- Rendering hooks into `MediaEmbedRenderer::render`, which already splits the body around `Audio-v1` and `Image-v1` lines and renders each side. The location line is split the same way.
- Risk: a post that mentions the line as an example (this cycle's own thread did) gets rendered as a location. Mitigation: only a whole line in the exact format counts; prose around it does not.
- Risk: the line leaks into titles. Mitigation: `ThreadTitle` strips it, with a test.

## Reuse decisions

- Format and display: `ImageReference::photoDisplay`'s Location formatting is moved into a public helper both use, so the two never drift.
- Rendering: the existing split-and-render pattern in `MediaEmbedRenderer::render` and the `post-photo-details` styles' `meta` label; no new card component.
- Client: `quill.py`'s existing body handling; the option appends one line before signing.
- Flag: `FeatureFlagRegistry`, as every rendering flag.

## Completion conditions

- End to end: `quill.py reply --location "41.80296 -72.54595"` posts a reply whose page shows `Location 41.8030° N, 72.5460° W`, not the raw line.
- Recovery: a bad `--location` value is refused by quill.py before anything is signed, with the expected format in the message.
- Release: PR merged and deployed by the maintainer.

## Concepts touched

New concept page `docs/concepts/post_location.md`; [Photo details](../../concepts/photo_details.md) gains a link.

## Verification and recovery plan

New `PostLocationTest` (parsing, rendering, flag off, titles); quill.py `--location` check; smoke set plus `MediaEmbedRendererTest`, `ImageReferenceTest` if present, `FeatureFlagEvaluatorTest`. Full suite not run (maintainer runs it).

Starting revision and branch: `feat/post-location` from `5ec6f61`.
Planning commit: pending.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
