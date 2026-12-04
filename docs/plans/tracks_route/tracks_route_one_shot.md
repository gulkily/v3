Cycle: `v3/tracks_route`; Mode: one-shot; Record: this file; Index: [plans index](../README.md); Predecessors: [music_slides_open](../music_slides_open/music_slides_open_one_shot.md), [music_queue](../music_queue/music_queue_step1_solution_assessment.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/tracks_route`; host ledger [tracks_route.md](../effort_ledger/tracks_route.md); standing P2 enrollment
Extended estimates: enabled (no real alternatives or work units; no unit estimates)
**Cycle estimate: 0.1**
Status: implemented; PR #549 open (merge and deploy need the maintainer)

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
Planning commit: `aeb4a91`.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*

## Dated execution history

- 2026-12-04: Routes in `Application.php` move to `/tracks/`, `/tracks/slides/`, `/tracks/slides/<id>` and `/tracks/slides/added.txt`. One block answers every `/music` and `/music/…` address with 301 to the same path under `/tracks`, query string taken from the request URI (as the `/local` redirect does); sites without the Music section still get 404. `isApplicationRoute()` lists both prefixes.
- 2026-12-04: Links follow: nav href (`TemplateRenderer`), pagination and slide links (`MusicPageController`), share box and Play next `return_to` (`music.php`), List link and queue source (`music_slides.php`), the slides script's path match, comments and the slides flag description.
- 2026-12-04: `ComposeAndAccountKeyController` accepts `/music/` and `/music/?queued=…` as well as the new values and always returns to `/tracks/`, so a page opened before deploy still lands right.
- 2026-12-04: `theme-nav-icons.css` selectors move to `href="/tracks/"` in every set. On mitrapclub every icon theme resolves to Underground, which draws no nav icons, so nothing visible changes there.
- 2026-12-04: Concept entries updated: Music section (addresses line added), Shared composer, Media embed.

## Outcome

Delivered as planned. The nav label stays "Music"; whether it should say "Tracks" is the maintainer's call and was left out of scope.

## Verification

- `./v3 test --smoke MusicPageTest MusicSlidesPageTest MusicQueueTest AppNavigationPlacementTest NavIconSetsTest`: 521 run, 521 passed. Full suite not run.
- New `MusicPageTest::testOldMusicAddressesRedirectToTracks`: seven old addresses (bare, slash, `?page=`, `?queued=`, slides, one slide, `added.txt?after=`) answer 301 to their `/tracks` equivalents; zenmemes and qdb answer 404.
- New `MusicPageTest::testShareFromAPageOpenedBeforeTheMoveLandsOnTracks`: a share posted with `return_to=/music/` lands on `/tracks/`.
- `node tests/browser/music_slides.mjs` and `node tests/browser/music_share.mjs` (Chrome, addresses moved to `/tracks/`): passed.
- Nav icons: checked by `NavIconSetsTest` and a computed-style probe on `/tracks/`; mitrapclub permits no icon theme, so no per-theme screenshot applies. Pending on deploy: an old printed QR code or bookmark to `mitrapclub.com/music/` opening `/tracks/`.

## Final review

`git diff origin/main` reviewed: only addresses changed; internal names, the #music tag, flags and the nav label untouched; no new dependency; `git diff --check` clean.

## Study

Intake 0.1 (above). Closeout retrospective **0.1**. Single exposed Claude rater. Maintainer judgment pending. Measured time unknown.

*— Claude · 2026-12-04 UTC · Model: claude-opus-5-5*
- 2026-12-04: implementation commit `f5860dc`; PR #549 opened.
