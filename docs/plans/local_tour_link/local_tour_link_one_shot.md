# Local tour link

Cycle: `v3/local_tour_link`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](local_tour_link_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/local_tour_link.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: planned; next permitted action: implement on `fix/local_tour_link`.

Original request: a loose end from the plain default site work: on a plain local `./v3 start`, `/assets/tour.html` still answers with a link to `/assets/tour/`, which is missing. Ilya by voice, 2026-11-30: "can we just like quickly fix that?" PF-20261130-B06.
Authorization: that request, 2026-11-30. It authorizes a one-shot fix through an open PR. Excluded: merging, deploying, other tour changes.
Outcome and work type: application. On a site without a tour, the local development server answers 404 for `/assets/tour.html`, as production already does. ZenMemes keeps its tour.

Approach and risks: `FrontController` already hides `tour.html` when the site profile has no tour, and Apache sends `.html` assets through `index.php`. The PHP development router (`public/router.php`) serves every file under `/assets/` directly, so it skips that check. Send `/assets/tour.html` through `index.php` in the router. Risk: none beyond the one path; other assets keep the static shortcut.
Reuse decisions: reuse `FrontController::resolveRawPublicAssetPath`'s existing tour guard; no new rule.
Completion conditions: plain local server answers 404 for `/assets/tour.html`; with a tour profile it still serves the redirect page.
Concepts touched: [tour snapshot](../../concepts/tour_snapshot.md), [local development server](../../concepts/local_development_server.md), used unchanged.
Verification and recovery plan: `WebServerRoutingTest` plus the smoke set; replay with `php -S` and `public/router.php` before and after.
Starting revision and branch: `3b241093816442fb200c5da8454d557f26353ea1`, `fix/local_tour_link`.
Planning commit: pending.

## Dated history

- 2026-11-30: Reproduced: `php -S ... public/router.php` answers 200 for `/assets/tour.html` and 404 for `/assets/tour/`.

*— Claude · 2026-11-30 UTC*
