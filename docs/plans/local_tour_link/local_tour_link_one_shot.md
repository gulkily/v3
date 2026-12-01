# Local tour link

Cycle: `v3/local_tour_link`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](local_tour_link_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/local_tour_link.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: locally verified. Review and deployment pending.

Original request: a loose end from the plain default site work: on a plain local `./v3 start`, `/assets/tour.html` still answers with a link to `/assets/tour/`, which is missing. Ilya by voice, 2026-11-30: "can we just like quickly fix that?" PF-20261130-B07 (first filed as B06, renumbered when merging main).
Authorization: that request, 2026-11-30. It authorizes a one-shot fix through an open PR. Excluded: merging, deploying, other tour changes.
Outcome and work type: application. On a site without a tour, the local development server answers 404 for `/assets/tour.html`, as production already does. ZenMemes keeps its tour.

Approach and risks: `FrontController` already hides `tour.html` when the site profile has no tour, and Apache sends `.html` assets through `index.php`. The PHP development router (`public/router.php`) serves every file under `/assets/` directly, so it skips that check. Send `/assets/tour.html` through `index.php` in the router. Risk: none beyond the one path; other assets keep the static shortcut.
Reuse decisions: reuse `FrontController::resolveRawPublicAssetPath`'s existing tour guard; no new rule.
Completion conditions: plain local server answers 404 for `/assets/tour.html`; with a tour profile it still serves the redirect page.
Concepts touched: [tour snapshot](../../concepts/tour_snapshot.md), [local development server](../../concepts/local_development_server.md), used unchanged.
Verification and recovery plan: `WebServerRoutingTest` plus the smoke set; replay with `php -S` and `public/router.php` before and after.
Starting revision and branch: `3b241093816442fb200c5da8454d557f26353ea1`, `fix/local_tour_link`.
Planning commit: `b39d3913ce108e1779c9bd535b5e0c4c8416de87`.

## Dated history

- 2026-11-30: Reproduced: `php -S ... public/router.php` answers 200 for `/assets/tour.html` and 404 for `/assets/tour/`.

- 2026-11-30: `public/router.php` now sends `/assets/tour.html` through `index.php`; every other asset keeps the static shortcut.

## Verification and closeout

- Replay with `php -S 127.0.0.1:8099 -t public public/router.php`: before, `/assets/tour.html` 200 with a link to a missing `/assets/tour/`; after, 404. With `FORUM_SITE_ID=zenmemes`, still 200. `/assets/site.css` still 200.
- `./v3 test --smoke WebServerRoutingTest`: 498 of 498 passed. The full suite was not run.
- Final review: one-line routing change plus a test assertion; no new rule.

Commit and publication: implementation commit reference pending in this record. Deployment does not change production (Apache already routes `.html` through `index.php`).

*— Claude · 2026-11-30 UTC*
