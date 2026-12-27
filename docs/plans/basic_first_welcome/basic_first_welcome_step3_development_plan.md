> **Feature plan:** [Step 1](./basic_first_welcome_step1_solution_assessment.md) · [Step 2](./basic_first_welcome_step2_feature_description.md) · [Step 3](./basic_first_welcome_step3_development_plan.md) · [Step 4](./basic_first_welcome_step4_implementation_summary.md)

# Step 3: Development Plan — The welcome page

Cycle: `v3/basic_first_welcome`; Mode: staged. Item 9 of the [basic-first epic](../basic_first_checklist.md).
Debug mode: enabled — [debug log](./basic_first_welcome_debug_log.md)
Effort study: `railspike-effort` / `v3/basic_first_welcome`; host ledger [basic_first_welcome.md](../effort_ledger/basic_first_welcome.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.55** (reaffirmed)
Storage changes: none
Status: Step 3 approved 2026-12-26 ("approved step 3")

## Completion Contract

- Normal entry: a person opens the bare site address with the flag on.
- End-to-end outcome: they see the checks, press Enter and reach `/home/`. Later visits to `/` go there directly.
- Required recovery: a failed check is named, with Details. "Full site" always works as a plain link. Turning the flag off restores `/`.
- External check: the maintainer opens the page in the IE6, IE7 and IE8 VMs.
- Release condition: two PRs, both merged with the flag off. The first holds Stages 1 and 2, so IE6 can be tested before the rest is built. The maintainer turns the flag on.

## Key Risks

- **High risk: IE6 stops on a script error.** Impact: no message, so no MVP. Early check: the first PR alone, in the IE6 VM at `/welcome/`. Mitigation: one inline script in IE6's own language level; everything newer loads only after the browser check passes.
- **High risk: the web server keeps sending the old `/`.** Impact: the flag seems to do nothing. In high-traffic mode Apache sends a saved copy before v3 runs. Early check: Stage 5, with high-traffic mode on. Mitigation: with the flag on, `/` is not saved, and turning the flag on removes the saved copy.
- **The installed app loses its place.** Impact: it opens on the board instead of the last page read. The script that returns it runs only at `/`. Mitigation: Stage 6 makes it run at `/home/` too.
- **Session refresh outside the full layout.** Traced on 2026-12-26: `PrivateSiteAuth.authenticateInPlace()` works without the layout's markers, and `ForumKeyBootstrap.loadIdentityScripts()` can load the signing scripts. The risk is now low. It still needs a browser test in Stage 7.

## Stage 1 — The page and the browser check

**Estimate: 0.10**

- Goal: `/welcome/` shows the welcome in every browser and tells old ones about the version under construction.
- Dependencies: none.
- Expected changes: a `WelcomePage` class with `matches(method, path)` and `render(projectRoot)`, called in `FrontController` beside `DiagnosticsPage`; one template; one inline script. The script adds the browser result and, on success, the Enter button. Without scripts the page shows the connection line and the links.
- Verification approach: a PHP test for the markup, the route and the no-script content. A script test under node with fakes, as for `diagnostics.js`. The maintainer opens it in IE6.
- Estimate details: driver: writing for IE6 without one to test on here; uncertainty: its script errors.
- Risks or open questions:
  - Impact: IE6 shows an error box.
  - Early warning / validation: the IE6 VM, before Stage 3 starts.
  - Mitigation: the rules of `diagnostics.js`, each check in its own `try`.
- Canonical components/API contracts touched: follows `DiagnosticsPage.php` and `templates/diagnostics.php`; no shared code changes.

## Stage 2 — The full home page at `/home/`

**Estimate: 0.06**

- Goal: `/home/` always shows what `/` shows today.
- Dependencies: none.
- Expected changes: `Application` treats `/home/` as the home page, including a site's gallery, discoveries or QDB home, and `/home/?view=…`. `/home` works like `/threads`. The route list and access rules gain it.
- Verification approach: tests that `/home/` and `/` match for each kind of home page, and that members-only sites protect it.
- Estimate details: driver: several home page kinds; uncertainty: QDB, which has its own router.
- Risks or open questions:
  - Impact: one kind of site gets the wrong home page.
  - Early warning / validation: one test per kind.
  - Mitigation: one shared "is this the home page" rule in place of repeated path checks.
- Canonical components/API contracts touched: home routes in `Application.php`; `QdbExperience.php`.

## Stage 3 — The site check

**Estimate: 0.06**

- Goal: the page says whether the site is working, and gives Details when it is not.
- Dependencies: Stage 1 passed in IE6.
- Expected changes: a small second script, loaded only after the browser check passes. It asks the server for its state, with a time limit. Busy and failed answers show a short message, Details and "Try again".
- Verification approach: script tests for good, busy, failed and slow answers. One run against a local server during a rebuild.
- Estimate details: driver: honest failure states; uncertainty: which address reports a rebuild.
- Risks or open questions:
  - Impact: the page says "Site works" during a rebuild. Step 2 named `/api/version`, which answers without the database.
  - Early warning / validation: try `/api/read_model_status` during a rebuild first.
  - Mitigation: use whichever existing address reports the rebuild; add no new one without asking.
- Canonical components/API contracts touched: an existing status address, unchanged; the Details format of `failure_details.js`.

## Stage 4 — The flag, `/` and Enter

**Estimate: 0.09**

- Goal: with `FORUM_BASIC_FIRST_ENABLED` on, a bare `/` is the welcome page until Enter is pressed.
- Dependencies: Stages 1 to 3.
- Expected changes: the flag, off by default. A bare `/` with no query shows the welcome page. Enter sets a cookie for 400 days, the same as the session, and opens `/home/`. At `/` only, the page reads the cookie before anything shows and goes on. The header's site name links to `/home/` when the flag is on. A fresh local copy keeps Getting started at `/`.
- Verification approach: flag on and off; `/?view=…` and the feed unchanged; a browser test of first visit, Enter and second visit.
- Estimate details: driver: many callers of `/`; uncertainty: low.
- Risks or open questions:
  - Impact: a loop between `/` and `/home/`.
  - Early warning / validation: a test that `/home/` never sends anyone back.
  - Mitigation: only `/` reads the cookie; `/welcome/` never moves on by itself.
- Canonical components/API contracts touched: `FeatureFlagRegistry.php`; `app_header.php`; `FrontController.php`.

## Stage 5 — Saved copies

**Estimate: 0.08**

- Goal: the flag takes effect at once in every serving mode, and `/home/` is as fast as `/` is today.
- Dependencies: Stage 4.
- Expected changes: `/home/` can be saved in high-traffic mode and in the static files. With the flag on, `/` is not saved, and an existing copy is removed when the flag changes. Apache's rules gain `home`. A server that has not updated them still works through PHP.
- Verification approach: high-traffic and static tests, with the flag switched both ways.
- Estimate details: driver: three serving layers; uncertainty: a flag set in the server's configuration changes nothing through the site.
- Risks or open questions:
  - Impact: an old copy of `/` stays.
  - Early warning / validation: switch the flag with a saved copy in place.
  - Mitigation: the regular high-traffic refresh also removes it.
- Canonical components/API contracts touched: `HighTrafficRoute.php`, `HighTrafficMode.php`, `StaticArtifactInvalidator.php`, `public/.htaccess`.

## Stage 6 — The installed app and offline

**Estimate: 0.07**

- Goal: the installed app still returns to the last page read, and still opens offline.
- Dependencies: Stage 4.
- Expected changes: the return script in `layout.php` runs at `/home/` as well as `/`. The offline worker treats `/home/` as it treats `/`. The app's start address does not change.
- Verification approach: worker and return-script tests; an offline launch in Chromium with the flag on, before and after Enter.
- Estimate details: driver: the worker's rules; uncertainty: apps already installed with an older worker.
- Risks or open questions:
  - Impact: a blank or wrong launch.
  - Early warning / validation: the offline launch test. An iPhone check stays with the maintainer.
  - Mitigation: the flag stays off for zenmemes.com until the installed app question is answered.
- Canonical components/API contracts touched: `templates/layout.php`; `public/service_worker.js`.

## Stage 7 — The session check

**Estimate: 0.10**

- Goal: a member with a saved key is signed in by the time they press Enter.
- Dependencies: Stage 3.
- Expected changes: the second script asks `/api/auth_status`. A valid session shows "Signed in as" and the name. With no session but a saved key, it loads the existing signing scripts and signs in. With a lost key and a live session, `key_bootstrap.js` does its usual work. Anyone else is a guest. Enter never waits for this check.
- Verification approach: a browser test for each case: signed in, expired session, lost key, guest and failed refresh.
- Estimate details: driver: four cases across existing scripts; uncertainty: the signing library's load time on a phone.
- Risks or open questions:
  - Impact: a slow or failed refresh makes the page look broken.
  - Early warning / validation: time it on the slow-network setting.
  - Mitigation: a time limit, then a short message with Details. If the existing scripts need changes beyond small ones, stop and split this stage into its own cycle.
- Canonical components/API contracts touched: `private_site_auth.js`, `key_bootstrap.js`, used unchanged.

## Stage 8 — Old browser replay and closeout

**Estimate: 0.06**

- Goal: evidence that the MVP works where it was reported broken.
- Dependencies: all stages.
- Expected changes: the word-address rule in `PRINCIPLES.md`; the welcome page concept entry; the epic checklist, including what is left of item 8.
- Verification approach: the maintainer opens the site in IE6, IE7 and IE8, each recorded separately. Smoke set plus the tests for this work. The full suite is not run.
- Estimate details: driver: documentation; uncertainty: none.
- Risks or open questions:
  - Impact: the cycle is called done without old-browser evidence.
  - Early warning / validation: each browser has its own line in the summary.
  - Mitigation: a browser not tested is reported as not tested.
- Canonical components/API contracts touched: documentation only.

## Open question

Does the installed app open on the welcome page too? Still open. It does not block building. It must be answered before the flag is turned on for zenmemes.com.

## Concepts touched

- New: welcome page. Changed: [high-traffic mode](../../concepts/high_traffic_mode.md), [kept page copies](../../concepts/kept_page_copies.md), [feature flags](../../concepts/feature_flags.md).
- Used unchanged: [viewer session](../../concepts/viewer_session.md), [failure details](../../concepts/failure_details.md).

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
