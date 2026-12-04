Cycle: `v3/tracks_route`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessors: [music_slides_open](../music_slides_open/music_slides_open_one_shot.md), [music_queue](../music_queue/music_queue_step1_solution_assessment.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/tracks_route`; host ledger [tracks_route.md](../effort_ledger/tracks_route.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.1**
Status: planned; next permitted action: implement on `feat/tracks_route`

## Original request

2026-12-04, ahead of a MIT Rap Club event where the site will be shown to members: "We should rename (and redirect) /music to /tracks? Or /share? Or ?" Claude recommended `/tracks` with `/music` redirecting permanently; the maintainer answered "One shot, please."

## Authorization

The reply authorizes a one-shot for the recommended rename: `/music` → `/tracks` with permanent redirects. Mode: one-shot, because the outcome is clear and mechanical. Excluded: renaming the nav label "Music", the `#music` tag, the `musicSection` profile key, internal names (`MusicPageController`, `music.php`, the `music` nav section, CSS classes) and the feature flags. Merging and deploying stay with the maintainer.

## Outcome and work type

Application change. Normal entry: mitrapclub.com → Music in the nav, or a shared link or QR code.

- The page lives at `/tracks/`; the slides at `/tracks/slides/` and `/tracks/slides/<thread id>`; the queue's additions at `/tracks/slides/added.txt`.
- Every old `/music…` address answers 301 to the same `/tracks…` address, query string kept (`?page=`, `?queued=`, `?after=`). Printed QR codes and bookmarks keep working.
- All links the site writes (nav, share box `return_to`, Play next, slide links, the slides script) point at `/tracks/`.
- The nav icon follows the new address in every icon set.

## Approach and risks

- Redirects follow the existing Inbox → Unread precedent (`sendRedirect(..., 301)` in `Application.php`).
- Risk: a page cached or open before deploy posts the share box with `return_to=/music/` or `/music/?queued=…`. Mitigation: the composer still accepts those values and maps them to `/tracks/`.
- Risk: the slides script's `added.txt` poll or path regex breaks on old open tabs. Mitigation: the old `added.txt` address redirects (fetch follows 301); an old tab still works until reloaded.
- Risk: a nav icon lost because the CSS selectors key on `href="/music/"`. Mitigation: update every set; `NavIconSetsTest`.

## Reuse decisions

- Redirect: `RouteServices::sendRedirect` with 301, as `/inbox` → `/unread` and User Access → Users › Waiting.
- Routes, controller, templates, script, styles, flags: the existing music ones, renamed paths only.

## Completion conditions

- End to end: Music in the nav opens `/tracks/`; sharing a track returns to `/tracks/`; Play all opens `/tracks/slides/`; Next/Previous stay under `/tracks/slides/`.
- Recovery: `/music`, `/music/?page=2`, `/music/slides/<id>` and `/music/slides/added.txt?after=…` land on the `/tracks` equivalents; sites without the Music section still 404 on both.
- Release: PR merged and deployed by the maintainer.

## Concepts touched

[Music section](../../concepts/music_section.md) and [Shared composer](../../concepts/shared_composer.md): addresses change; behavior unchanged.

## Verification and recovery plan

Update `MusicPageTest`, `MusicSlidesPageTest`, `MusicQueueTest`, `AppNavigationPlacementTest` and the browser tests `music_share.mjs`, `music_slides.mjs` (and `media_embed_browser.mjs` if it uses the address); add a redirect test; run them with the smoke set plus `NavIconSetsTest`. Full suite not run (maintainer runs it).

Starting revision and branch: `feat/tracks_route` from `40e4b4a`.
Planning commit: pending.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*

## Dated execution history
