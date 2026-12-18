> **Feature plan:** [Step 1](./owa_never_blank_step1_solution_assessment.md) · [Step 2](./owa_never_blank_step2_feature_description.md) · [Step 3](./owa_never_blank_step3_development_plan.md) · [Step 4](./owa_never_blank_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./owa_never_blank_debug_log.md))
Effort study: `railspike-effort` / `v3/owa_never_blank`, standing P2 enrollment, reference R1 ([ledger](../effort_ledger/owa_never_blank.md))
Extended estimates: enabled

Status: in progress on `feature/owa-never-blank`.

**Cycle estimate: 0.60** (Step 3 projection, reaffirmed at Step 4 entry)

# Step 4: Implementation Summary — the installed app never opens to a blank screen

Planning gate: Step 1 approval `4922c9d`, Step 2 approval `ef00dbe`, Step 3 approval `a093f09`, all on `main`; branch `feature/owa-never-blank` fast-forwarded to `a093f09` before Stage 1. Replaces one-shot `v3/owa_launch_bound` ([record](https://github.com/gulkily/v3/blob/feature/owa-launch-bound/docs/plans/owa_launch_bound/owa_launch_bound_one_shot.md), PR #694).

Storage changes: none.

## Stage 1 - The device answers every launch at once

**Original estimate: 0.08**

- Changes:
  - Applied the code and tests of #694 (`7bcc47e`) without its plan records: `boundedNetwork`, `wholeAnswer`, held late answers, the Still loading card in `templates/pages/offline_missing.php` and `public/assets/offline_missing.js`.
  - `INSTANT_FALLBACK_MS` is now `0`: a reader route with no kept copy gets the offline reader at once; any other page gets Still loading at once.
  - An answer that already landed is served before any race. When the held answer failed or the server answered with an error, the reload waits for the network instead of showing Still loading again; offline (`navigator.onLine === false`) also skips the race. Both stop a reload loop that the no-wait change exposed.
  - Flag description updated; test wording updated.
- Verification:
  - `./v3 test OwaInstantLaunchWorkerTest`: 20 passed (new: shipped no-wait value, reader at once on a fast network, Still loading at once then the page, no Still loading again after a failed held answer). The harness runs the race at 60 ms for the mechanism tests and at 0 ms for the shipped value.
  - `./v3 test --smoke OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest`: 566 passed. `./v3 test FeatureFlagEvaluatorTest`: 24 passed.
  - Browser: `owa_launch_bound.mjs` ok (Still loading and reader under 1.5 s with a 6 s hold), `owa_resume.mjs` ok, `instant_taps.mjs` ok (failed twice before the loop fix), `nav_cached_copy.mjs` ok.
  - **Known failure:** `owa_instant_launch.mjs`, kept thread on a stalled connection: the page never fires `load`. With no wait, the thread page was first shown as the reader, so its own stylesheets were never fetched; on the stalled connection they wait forever. This is the Stage 2 risk confirmed; Stage 2 fixes it. Passes on `main`.
- Notes: the white stage is very likely stylesheets, not the page; Stage 2 must fetch the assets a kept page names when the copy is kept, not only assets the browser happened to load.
- Estimate details: original scope as Step 3 Revision 1; uncertainty resolved (no conflicts with `main`). Retrospective stage work: **0.10** (the reload loop and the offline case).

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Stage 2 - Assets never wait on the network

**Original estimate: 0.10**

- Changes:
  - `public/service_worker.js`: new hashed-asset store (`ASSET_CACHE`, owned prefix + `assets`). `keepCopy` now reads the copy's HTML and keeps every same-origin `/assets/` stylesheet and script with a 12-hex content hash in its name (`pageAssets`, `keepAssets`). Assets the reader cache already holds aren't fetched twice; unhashed and other-origin assets are skipped.
  - The `/assets/` fetch handler answers a hashed asset from the reader cache, then the asset store, then the network, keeping what it fetches.
- Verification:
  - Validation first, as planned: Stage 1's failing `owa_instant_launch.mjs` step is the held-stylesheet case (stalled server, kept thread whose stylesheets the browser never loaded; `load` never fired). It now passes: `owa_instant_launch: ok`.
  - `./v3 test OwaInstantLaunchWorkerTest`: 21 passed (new: a kept page keeps its two hashed assets, not the unhashed or other-origin ones). `./v3 test OfflineNavigationWorkerTest`: 23 passed.
  - Browser: `owa_launch_bound`, `owa_resume`, `instant_taps`, `nav_cached_copy` all ok.
- Notes: the white stage in the recording is consistent with this: render-blocking stylesheets outside the reader's cache waited on the network with no limit. Inline styles and assets loaded later by scripts aren't covered; none found on the board or thread pages. Pruning moves to Stage 3 with the cache rules.
- Estimate details: original scope as Step 3; retrospective stage work: **0.08** (the validation already existed as Stage 1's failure).

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Stage 3 - Kept copies survive worker updates

**Original estimate: 0.08**

- Changes:
  - `activate` keeps the kept-copy cache and the asset store along with the reader cache; it still deletes other owned caches (an old reader cache). `pruneAssets` then drops hashed assets no kept copy names.
  - Side effect found: before this, every worker update also deleted the instant-launch marker (it lives in the kept-copy cache), so the app wasn't in instant mode until a page rewrote it.
- Verification:
  - `./v3 test OwaInstantLaunchWorkerTest`: 22 passed (new: a version takeover keeps the copy, the marker and the named asset; drops the orphan asset and the old reader cache). `./v3 test OfflineNavigationWorkerTest`: 23 passed.
  - Browser: `owa_instant_launch`, `instant_taps` ok. The other tests that mention `activate` are unrelated (`offline_compose.mjs` and the smoke test don't check cache removal).
- Notes: key changes and the flag turning off still clear kept copies from the page side (`nav_cached_copy.js` on `forum:identity-changed`, `pwa_registration.js` `dropNavCopiesWhenOff`); unchanged.
- Estimate details: original scope as Step 3; retrospective stage work: **0.06**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Stage 4 - Keep every opened page

**Original estimate: 0.08**

- Changes:
  - `navCopyMode`: in instant mode, every same-origin `GET` page gets a kept-copy target, private pages included (maintainer, Step 1 Revision 1). Excluded: the device's own pages (`/offline…`, `/tools/outbox`, compose pages). `keepable` still refuses no-store pages, so Deploy, Import, Getting started and other no-store pages are never kept. The 150-copy limit is unchanged.
  - A landed Still loading answer is now served before the kept-copy lookup, so the reload doesn't send a redundant refresh for the copy it just made.
- Verification:
  - `./v3 test OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest`: 47 passed. New: Messages opens from its copy at once on the second open; `/offline/` and a no-store page are not kept. Updated: pages outside the reader routes are now kept (late answer and fast answer).
  - Browser: `owa_launch_bound`, `owa_instant_launch`, `owa_resume`, `instant_taps`, `nav_cached_copy` all ok.
  - Code check, no forms carry one-time tokens (posts are signed records), so a kept form page can't submit a stale token. No CSRF or nonce fields found in `templates/` or `src/ForumRewrite/Http`.
- Notes: Sign-out: v3 has no separate sign-out. Changing or removing the browser's key goes through `browser_signing.js`, which fires `forum:identity-changed`, and `nav_cached_copy.js` then deletes the kept-copy cache. This was checked by reading the code, not by a new test.
- Correction (found during Stage 6): that note was wrong. v3 does have a sign-out (`clearAuthenticatedIdentity` in `browser_signing.js`), and on a public site it kept every offline cache. Kept copies can now include Messages and Unread, so `forumDropPrivateOfflineCopies` (`pwa_registration.js`) now deletes the kept-copy cache on a public site too and keeps the public reader cache. `./v3 test OfflineNavigationWorkerTest`: 23 passed. The public-site sign-out test was updated: the kept-copy cache is removed and the reader cache stays. Retrospective stage work revised to **0.08**.
- Estimate details: original scope as Step 3; retrospective stage work: **0.07**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Stage 5 - Resume only to kept pages

**Original estimate: 0.10**

- Changes:
  - `templates/layout.php`, owa_resume script: with **Installed app opens instantly** on, a launch at `/` returns to the page left only when a worker is in control and Cache Storage holds a kept copy of it. The page stays hidden while it asks, for at most 150 ms; no worker, no copy, an error or the time limit leaves the launch on `/` and shows it. With the flag off, resume behaves as before.
  - The flag test is rendered by PHP, not read from the `<html>` attribute, so a page with the flag off carries no `data-owa-instant-launch` text (`FastNavigationLayoutTest` checks that).
  - A `leaving` guard stops the `/` page from saving `/` as the page left while it hands over to the resumed page.
- Verification:
  - New in `tests/browser/owa_launch_bound.mjs` (resume on, every request stalled as in the recording): a launch returns to the kept `/search?q=zen` from the device and loads in under 2.5 s with no Still loading; a launch whose page left was never opened stays on `/` and is shown. `owa_launch_bound: ok`.
  - `tests/browser/owa_resume.mjs` now runs with instant launch off (it blocks workers, so it covers resume alone): all checks passed.
  - `./v3 test FastNavigationLayoutTest`: passed after the fix above (it failed once on the attribute text). `./v3 test LocalAppSmokeTest`: passed. Browser: `owa_instant_launch`, `instant_taps`, `nav_cached_copy` ok.
- Notes: with instant launch on and no worker (iOS cleared storage), resume now stays on `/` instead of fetching another page; that cold case belongs to PF-20261218-F01. iPhone timing of the Cache Storage lookup is unmeasured; Stage 6's log will show it.
- Estimate details: original scope as Step 3; retrospective stage work: **0.10**.

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

## Stage 6 - Operator launch log

**Original estimate: 0.12**

- Changes:
  - `public/assets/pwa_registration.js`: in the installed app, the first page of each tab session records one launch: path, what answered (kept copy, network, offline reader, Still loading, not on this device, no worker), headers, whole-page and first-paint times, online state. The last 20 are kept in `localStorage` (`<namespace>-launches`), beside the existing tap times. A launch that resume hands over is logged for the page finally shown (`window.forumResumePending`, set by the resume script while it asks Cache Storage).
  - `templates/pages/offline_health.php` and `OfflineReaderController::health()`: a Launches card carrying the operator fingerprints (`ApprovalPolicy::activeOperatorFingerprints`, public, as on User Access). A before-paint script shows it only when the saved key is in that list (the operator-status test from `app_header.php`). The cached copy of the page keeps the list, so it works offline.
  - `public/assets/offline_health.js`: fills the card (good when the device answered and something showed within 1 s). The copyable report skips hidden cards, so non-operators' reports don't include launches.
  - Found while checking the screenshot: the device's own pages (Offline Reading, outbox, compose) showed Still loading under the no-wait rule. In instant mode they now open from the reader cache at once (`devicePage` in `navCopyMode`).
  - Still loading wording: "is on its way" / "It opens by itself when it arrives", since it now shows on fast connections too.
- Verification:
  - `tests/browser/owa_launch_bound.mjs` extended: the stalled resume launch is logged as a kept copy at `/search?q=zen` with timings; Launches is hidden from a member; with the fixture's operator key it shows rows and the report has a Launches section. Four runs in a row passed after the resume-wait fix (two of three failed before it, logging `/`).
  - `./v3 test OwaInstantLaunchWorkerTest OfflineNavigationWorkerTest`: 48 passed (new: Offline Reading opens from the device). `./v3 test LocalAppSmokeTest UsageNamesTest InvitationIssuanceTest FastNavigationLayoutTest`: 190 passed.
  - Browser: `owa_launch_bound`, `owa_instant_launch`, `owa_resume`, `instant_taps`, `nav_cached_copy` ok.
  - Screenshots checked at 375 px in Gloss: Still loading card and the Launches card. The timestamp wraps on a phone, like the tap times above it.
- Notes: launches are recorded on every device and shown only to operators, as decided in Step 1 Revision 1. A launch with no worker can't record its own timing until a page loads; it shows as "no worker", next to the existing missing-worker list.
- Estimate details: original scope as Step 3; retrospective stage work: **0.14** (the resume race in the log and the device-page fix).

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*
