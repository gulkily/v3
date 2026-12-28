> **Feature plan:** [Step 1](./meditate_first_paint_step1_solution_assessment.md) · [Step 2](./meditate_first_paint_step2_feature_description.md) · [Step 3](./meditate_first_paint_step3_development_plan.md) · Step 4 (not written)

# Step 3: Development Plan — "Meditate…" paints first

Cycle: `v3/meditate_first_paint`; Mode: staged. Follows [meditate_indicator](../meditate_indicator/meditate_indicator_one_shot.md).
Debug mode: enabled — [debug log](./meditate_first_paint_debug_log.md)
Effort study: `railspike-effort` / `v3/meditate_first_paint`; host ledger [meditate_first_paint.md](../effort_ledger/meditate_first_paint.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.90** (was 0.80; see the study checkpoint)
Storage changes: none
Status: Step 3 written 2026-12-28, awaiting approval
Step 2 approval commit: `345de9d`

## Completion Contract

- Normal entry: a person opens a page address from outside the site, with **Meditate while loading** on.
- End-to-end outcome: "Meditate…" paints first, the page follows, and the label says "Ready." and fades.
- Required recovery: a page that fails after the label shows a short message, Details and Retry. A wait over 60 seconds adds Retry beside the label. Turning the flag off restores today's pages.
- External checks: the DreamHost test (Stage 1), and the maintainer's try on his iPhone (Stage 6).
- Release condition: three PRs. PR 1 is Stage 1. PR 2 is Stages 2 to 4. PR 3 is Stages 5 and 6. PR 3 does not wait for the DreamHost result.

## Two details to approve

1. **A dropped connection cannot be told apart from a slow server.** In desktop Chrome, a page whose connection dropped after the label got no signal at all. Step 2 promised a message there. Instead, "Retry" appears beside the label after 60 seconds, and the label stays.
2. **First visits over plain HTTP keep today's behavior.** Browsers say "this is a page opening from outside" only over HTTPS. Without that, the server cannot tell a person from an agent.

## Key Risks

- **High risk: DreamHost holds the early bytes back.** Impact: first visits stay blank. Early check: Stage 1. Mitigation: Stage 1 also tries two workarounds. If all fail, Stage 3 stops and first visits return to the maintainer.
- **High risk: the theme looks different.** With the label first, stylesheets come after it, in the body. Styles that scripts add to the head would then come before them, and could lose. Fourteen places add to the head. Early check: Stage 2 compares every theme before and after. Mitigation: hold the stylesheet order, and fix each place that differs.
- **High risk: an answer changes after the label is sent.** Impact: a lost redirect or cookie. Mitigation: only listed page addresses get the early label; every other address keeps today's path.
- **The worker keeps a bad copy.** An early answer says "OK" even when the page failed, so a device could keep the failure as a page. Mitigation: the worker never asks for an early answer, so it always sees the true status.

## Stage 1 — The DreamHost test page (PR 1)

**Estimate: 0.08**

- Goal: know whether early bytes reach a browser from zenmemes.com.
- Dependencies: none.
- Expected changes: `/diagnostics/first-bytes/` sends a line, waits three seconds, then sends the rest. It has three variants: plain, padded past the usual 64 KB server buffer, and padded with compression off. It reads no site data and is not linked.
- Verification approach: a PHP test for the route. After the maintainer merges and deploys it, Claude times each variant from outside.
- Estimate details: driver: small page; uncertainty: none in the code.
- Risks or open questions:
  - Impact: a public page that holds a server process for three seconds.
  - Early warning / validation: the wait is fixed and short.
  - Mitigation: PR 2 removes the page.
- Canonical components/API contracts touched: the pattern of `DiagnosticsPage.php`, called beside it in `FrontController.php`.

## Stage 2 — One opening, label first

**Estimate: 0.20**

- Goal: with the flag on, every full page starts with the label, ahead of all stylesheets.
- Dependencies: none.
- Expected changes: a `PageOpening` class with `html(): string` and `strip(string html): string`. The opening holds the character set, viewport, manifest and icons, the label and its few style rules, and an end mark. It holds no title, because an early title replaces the real one. `layout.php` prints it first. The label takes the theme's colors from the theme hint cookie only when it is sent early; saved pages use the default colors until the theme loads.
- Verification approach: layout tests with the flag on and off. A browser test that the label paints while the stylesheets are held back. Screenshots of every ZenMemes theme before and after, at 375 and 1280 px, compared by pixel. The app must still install.
- Estimate details: driver: order of styles across themes; uncertainty: how many of the fourteen places differ.
- Risks or open questions:
  - Impact: a theme or the layered interface looks wrong.
  - Early warning / validation: the comparison, before Stage 3.
  - Mitigation: if more than a few places need changes, stop and report before going on.
- Canonical components/API contracts touched: `templates/layout.php`, `TemplateRenderer.php`, `.loading-indicator` in `site.css`, `SavedWaitPage.php` and `StaticArtifactBuilder.php`, which insert before `</head>`.

## Stage 3 — The server sends the opening early

**Estimate: 0.20**

- Goal: a first visit shows the label before the page is built.
- Dependencies: Stage 2, and a Stage 1 variant that works.
- Expected changes: `FrontController` sends the opening just before it starts `Application`. It does so only for a listed page address, opened by a browser from outside or reloaded, on a public site. `RouteServices::sendHtml()` then sends the page without its opening. `sendRedirect()` sends a small script and a plain link instead of a header. Later headers are skipped quietly. Wait pages and errors follow the label, and the label is removed.
- Listed: home, board, threads, tags, people, Recent, Gallery, Calendar, Search, Music, About. Not listed: account, sign-in, messages, tools, local pages, downloads, feeds, images and `/api/`.
- Verification approach: a PHP test per kind of answer: page, redirect, not found, wait page, error, old session cookie. A test that a request without the browser marks gets today's status and headers. A browser test with a 10-second delay.
- Estimate details: driver: answers that change late; uncertainty: headers set deep in controllers.
- Risks or open questions:
  - Impact: a sign-in cookie is lost without an error.
  - Early warning / validation: the test fails if a listed address sets a cookie.
  - Mitigation: take that address off the list. Members-only sites are left out.
- Canonical components/API contracts touched: `FrontController.php`, `RouteServices.php`, `RequestTiming.php`.

## Stage 4 — When the page does not arrive

**Estimate: 0.10**

- Goal: no one is left with an endless label and nothing to do.
- Dependencies: Stage 3.
- Expected changes: the opening carries a short script. If the answer ends without the page, it shows "The page did not load.", Retry and Details. After 60 seconds of waiting, it adds Retry beside the label. The 20-second limit in `layout.php` goes.
- Verification approach: browser tests with an answer cut short, a dropped connection, and a 65-second wait. Without JavaScript the label stays and the page still arrives.
- Estimate details: driver: failure cases; uncertainty: Safari's signals.
- Risks or open questions:
  - Impact: Retry shows on a page that is about to arrive.
  - Early warning / validation: the 65-second test.
  - Mitigation: Retry never acts by itself.
- Canonical components/API contracts touched: `loading_indicator.js`, the Details format of `failure_details.js`.

## Stage 5 — The device paints the label (PR 3)

**Estimate: 0.22**

- Goal: a repeat visit shows the label before the network answers.
- Dependencies: Stage 2 for the opening, Stage 4 for its script.
- Expected changes: the worker keeps the opening. For a listed address opened from outside, or reloaded, it sends the opening at once, then the page as it arrives. A redirect moves the visitor on. Offline, the kept offline page follows the label. A page already on the device, and everything in the installed app's instant mode, answers as today. A link opened in a new tab also gets the label; the page tells the worker about those taps, as it does for early fetches.
- Verification approach: a browser test with the server not answering, a redirect, a wait page, offline, and a normal tap that keeps the old page. The existing `nav_cached_copy`, `owa_launch_bound`, `owa_instant_launch`, `next_page_prefetch`, `offline_compose` and `fast_navigation` tests.
- Estimate details: driver: the worker's many answers; uncertainty: Safari.
- Risks or open questions:
  - Impact: a device still shows the label after the flag goes off.
  - Early warning / validation: a test that switches the flag.
  - Mitigation: the next page that says the flag is off clears the kept opening, so the label shows once at most.
- Canonical components/API contracts touched: `networkFirstNavigation()` in `public/service_worker.js`, `BrowserRuntimeAssetRenderer.php`, which gives the worker the same address list as Stage 3.

## Stage 6 — Live checks and closeout

**Estimate: 0.10**

- Goal: evidence from zenmemes.com and the iPhone.
- Dependencies: PR 2 and PR 3 deployed.
- Expected changes: the loading label concept page, and the first-paint note in `CONTRIBUTING.md`.
- Verification approach: Claude times first visits on zenmemes.com against `/welcome`. The maintainer opens the site in Safari, Firefox and the installed app, each recorded on its own line. Smoke set plus the tests for this work. The full suite is not run.
- Estimate details: driver: waiting on deploys; uncertainty: what the iPhone shows.
- Risks or open questions:
  - Impact: called done without the iPhone.
  - Early warning / validation: one line per browser in the summary.
  - Mitigation: a browser not tried is reported as not tried.
- Canonical components/API contracts touched: documentation only.

## Concepts touched

- Changed: [loading label](../../concepts/loading_indicator.md).
- Used unchanged: [busy page](../../concepts/busy_page.md), [failure details](../../concepts/failure_details.md), [kept page copies](../../concepts/kept_page_copies.md), [high-traffic mode](../../concepts/high_traffic_mode.md).

## Study checkpoint

2026-12-28 UTC, Step 3 handoff: projected total **0.80 → 0.90**, scope v1, same outcome. Reason: new understanding. Stylesheet order across themes and the undetectable dropped connection were not known before. Same rater, references and exposure. Stage figures are stage work and are not added up.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*
