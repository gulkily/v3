# meditate_first_paint Railspike debug log

## 2026-12-28 UTC — Step 1 handoff
*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

- **Necessary/useful instructions:** AGENTS.md ("staged when approaches need comparing") selected the mode; step1_solution_assessment.md set the structure. Retain.
- **Redundant/unnecessary instructions:** No supported findings.
- **Conflict:** RAILSPIKE.md keeps drafts uncommitted. The maintainer's decision of 2026-12-13 (cycle `open_cycles`) puts unapproved step documents on `main` with an awaiting-approval status; followed that.
- **Sources:** `templates/layout.php`, `loading_indicator.js`, `FrontController.php`, `RouteServices.php`, `public/service_worker.js`, `public/.htaccess`, PRINCIPLES.md; anonymous GET requests to zenmemes.com.
- **Prototype:** a throwaway Node server and headless desktop Chrome, outside the repository; three loads per approach, first-contentful-paint. It did not use v3's own pages.
- **Uncertain assessments:** whether DreamHost passes early bytes; iPhone Safari; whether unstyled content could flash when stylesheets follow the label.

## 2026-12-28 UTC — Step 1 approval
*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

- Approval: "Approved step 1" from the maintainer, on the revision in `6060f21`. He answered the open question with "Stays".

## 2026-12-28 UTC — Step 2 handoff
*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

- **Necessary/useful instructions:** step2_feature_description.md, "Known user or environment" and "Risks": they brought the iPhone and DreamHost checks forward. Retain.
- **Redundant/unnecessary instructions:** No supported findings.
- **Prototype, second run (outside the repository, desktop Chrome):** with stylesheets after the early label, the heading painted at 3616 to 3628 ms, just after the last stylesheet (3613 to 3622 ms), so nothing flashed unstyled. 0.7 s after a tap, an early label had already replaced the old page; today's order had not. "Stays" therefore needs taps to keep today's path.
- **Sources:** `ViewerSessionCookie.php` and `RouteServices.php` skip a cookie without an error once output has begun, which is behind risk 2.
- **Uncertain assessments:** Safari and Firefox; whether DreamHost passes early bytes.

## 2026-12-28 UTC — Step 2 approval
*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

- Approval: "approved step 2" from the maintainer, on the revision in `9a17013`.

## 2026-12-28 UTC — Step 3 handoff
*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

- **Necessary/useful instructions:** step3_development_plan_do.md, "Resolve each material risk before dependent work begins": it put the DreamHost test in its own PR. Retain.
- **Redundant/unnecessary instructions:** No supported findings.
- **Tests outside the repository, desktop Chrome:**
  - A page sent as opening plus full page parses as one page; the later `html` and `body` attributes apply; the manifest is found when it is in the opening. An early title wins over the later one.
  - From outside, `Sec-Fetch-Site` is `none`. A tap, a new tab and a reload all say `same-origin`; a reload also sends `Cache-Control: max-age=0`. The worker sees `isReloadNavigation`.
  - A fetch made by the worker does not carry `navigate` mode, so it never triggers the early answer.
  - Connection dropped after the opening: `readyState` stays `loading` and no event fires, the same as a slow server. An answer that ends early fires `load`.
  - PHP's built-in server passes an early `flush()`; later headers raise a warning.
- **Uncertain assessments:** the DreamHost setup (mod_fcgid is assumed from "FastCGI, not php-fpm"); Safari and Firefox signals.
