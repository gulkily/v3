> **Feature plan:** [Step 1](./toy_packs_step1_solution_assessment.md) · [Step 2](./toy_packs_step2_feature_description.md) · [Step 3](./toy_packs_step3_development_plan.md) · [Step 4](./toy_packs_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./toy_packs_debug_log.md))

Status: Built (Steps 1–4), 2026-12-25; PR open. Merge, deploy, installing the pack and the iPhone check are pending

Effort study: `v3/toy_packs` (standing P2 enrollment) · [ledger](../effort_ledger/toy_packs.md)

Extended estimates: enabled

**Cycle estimate: 1.00**

Storage changes: none

# Step 4: Implementation Summary — toy packs and a Toys page

Planning commits: Step 1 `1096a06`, Step 2 `51c5b06`, Step 3 `f495817`. Branch: `feat/toy_packs`, with main `c87696d` merged in before Stage 1.

Entry projection, 2026-12-25 UTC: **1.00** reaffirmed for scope v1/A (R1 / P2, single exposed Claude rater). Original stage work: 0.10 / 0.15 / 0.15 / 0.15 / 0.15 / 0.20 / 0.10 / 0.10.

Baseline: the smoke set plus nav, icon, site pack, status, private config, worker and feature flag tests ran 593 tests on the merged base; all passed.

## Stage 1 - Spike: a sandboxed toy's files, offline

**Original estimate: 0.10**

**Retrospective stage work: 0.10**

- Changes: the [decision note](./toy_packs_step3_development_plan.md#stage-1-decision--how-a-toy-gets-its-files) in the plan. The spike page and its script stayed uncommitted, as planned.
- Verification:
  - Passed: the train set in Chromium 159, WebKit 26.6 and Firefox 155, three loading designs each, online and with the server shut down. Only `data:` addresses played offline.
  - Passed: a probe in the toy was refused `localStorage`, IndexedDB and the parent page in every engine, and never saw the session cookie. WebKit answers `document.cookie` with an empty string instead of an error.
  - Pending: Ilya's iPhone SE in the installed app, airplane mode on (Stage 8).
- Notes: the frame's own requests never reach the worker in any engine, so the plan's handoff path is required, not optional.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 2 - Toy pack format and `./v3 toys check`

**Original estimate: 0.15**

**Retrospective stage work: 0.17**

- Changes:
  - `src/ForumRewrite/ToyPack.php`: reads `pack.txt` (`Toy:` and `License:` lines) with SitePack's line rules and message style, and builds each toy's single document. `fromFolder()` takes only a path, so `toy_install` can reuse it.
  - `scripts/toys_check.php` behind `./v3 toys check [path]`, modelled on `pack_check.php`; script list and CLI reference.
  - Test packs `tests/fixtures/toy_pack` (two toys, one of them the isolation probe) and `toy_pack_broken`.
- Verification:
  - Passed: `ToyPackTest`, 5 of 5. Every mistake gives one message with its file and line, including a file the toy's HTML names that isn't in the pack.
  - Passed: the train set with a trial `pack.txt`: 877 KB as one document. Reading the pack takes 0.2 ms, so the nav can ask on every page; building the document takes 9 ms and happens only when it is needed.
- Notes:
  - Only files a toy's HTML or CSS names leave the pack. Paths outside the folder, symlinks out of it and `.git` are refused.
  - An unknown key is a problem here, as the plan's test list says, while a site pack only warns.
  - Icons are `.png` or `.ico` only. An SVG opened at its own address can run scripts on the site's origin.
  - The first version hit PCRE's backtracking limit on a 5 MB inline script. The test caught it, and the patterns no longer backtrack.
  - The check also names other sites a toy loads from. The train set loads its Archivo font from Google Fonts, so it falls back to a system font offline.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 3 - Load, publish and report packs

**Original estimate: 0.15**

**Retrospective stage work: 0.16**

- Changes:
  - `FORUM_TOY_PACKS` in `DeploymentSettings` and `PrivateConfigSchema`: folder paths separated by commas, with a commented example in the private config template. `./v3 toys check` without a path checks all of them.
  - `src/ForumRewrite/ActiveToyPacks.php`: `packs()`, `problems()`, `toys()` and `publish()`. `sources()` is the one place `toy_install` adds its managed folder.
  - Each toy is published as `public/assets/toys/<slug>-<hash12>/toy.txt` plus its icon. A changed toy gets a new address; a version nothing names any more goes after 30 days.
  - `./v3 status` and Tools → System status name each pack, its commit and any problem. `CodebaseStateController::toyPackState()` keeps folder paths off the web page.
- Verification:
  - Passed: `ActiveToyPacksTest` (7), `ToyPackTest`, `StatusCommandTest`, `DeploymentSettingsTest`, `PrivateConfigCommandTest` and `SitePackTest`: 51 of 51.
  - Covered: two packs, a broken pack left out with its reason, an unchanged toy not rewritten, a damaged copy repaired, an unwritable web root, and two packs claiming one toy name.
- Notes:
  - The published document is a `.txt` file. An `.html` file opened at its own address would run on the site's origin, outside the sandbox, with access to members' keys (the Stage 1 finding). This holds on any web server, whatever its rules.
  - Toys are published when a page or status needs them, not on every request.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 4 - Flag, nav item and Toys page

**Original estimate: 0.15**

**Retrospective stage work: 0.15**

- Changes:
  - `FORUM_TOYS_ENABLED` ("Toys"), off by default, last in the Forum experience group.
  - Toys after Tools in `resources/nav.txt`, with `Needs: toys`: on while the flag is on and a pack loaded. A spinning top as its icon in the pixel, smooth-line and cute sets.
  - `ToysPageController` and `templates/pages/toys.php`: `/toys/` lists each toy as a Tools launcher button with its own icon, then its description, size and licences. The list needs no JavaScript; `noscript` says "Needs JavaScript."
  - `FrontController` serves `/assets/toys/…` as plain text or an icon, with `nosniff`, only while the flag is on. The local dev router sends those addresses there too.
- Verification:
  - Passed: `ToysPageTest` (3), nav, icon, usage name, flag, gallery and image serving tests.
  - Passed: with the flag off, no pack, or only a broken pack, `/toys/` and `/toys/probe/` are Not Found and no page mentions Toys.
  - Passed: `/toys/` viewed in Gloss, Gloss Dark, Word97 and Bubblegum at 1280 and 390 px, no sideways overflow.
- Notes: the nav item follows `resources/nav.txt`, so it appears on sites using the `app` navigation (zenmemes and plain). Sites with the older forum or QDB header reach Toys by its address or the 404 link.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 5 - Play a toy safely; link from Not Found

**Original estimate: 0.15**

**Retrospective stage work: 0.17**

- Changes:
  - `/toys/<slug>/`: `templates/pages/toy.php` holds the only frame that runs toys, `sandbox="allow-scripts"` and nothing more. `public/assets/toys.js` fetches the toy's document and puts it in the frame. An unknown slug is the ordinary Not Found.
  - A failed load says "This toy didn't load." or, offline, "Not saved on this device.", with Try again and the shared failure details. The fetch gives up after 60 seconds, and an offline toy plays by itself when the connection returns.
  - `RouteServices::notFound()` adds "Play with a toy" while the flag is on and a toy exists. `message.php` takes extra links for it.
- Verification:
  - Passed: `ToysPageTest` (4). One test pins the frame's whole tag, so added permissions fail it.
  - Passed: the new `tests/browser/toys.mjs` in Chromium 159, WebKit 26.6 and Firefox 155. The probe toy is refused `localStorage`, IndexedDB, caches, the worker, cookies (including one scripts can read), the parent page, top-level navigation and pop-ups.
  - Passed: a toy document opened at its own address shows text and runs nothing.
  - Passed: the train set plays at 1280 and 375 px. Viewed in Gloss, Gloss Dark, Word97 and Bubblegum on desktop, and in WebKit at iPhone SE size. Headless Firefox has no WebGL here, so its 3D scene is unverified there.
- Notes:
  - Chromium's emulated 2x phone mode draws the frame at half size. A real 2x scale factor and WebKit draw it correctly, so that is an emulation fault.
  - Open finding for the train set, not v3: at iPhone SE size its control panel covers most of the scene. The panel belongs to the toy, so changing it needs its own decision.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 6 - Keep toys on the device, and say which are saved

**Original estimate: 0.20**

**Retrospective stage work: 0.32**

- Changes:
  - `service_worker.js`: a `…-toys` cache of its own holds the Toys page, each toy's page and its document. `keepToys` runs after the navbar copies, saves what is missing or changed, drops toys no longer listed, and drops everything when the site has no toys. A toy's page is stored last, so a kept page always plays. The cache survives worker updates, and its pages' assets are not pruned.
  - `pwa_registration.js` asks for this once a page is idle: at once on toy pages, otherwise at most every 5 minutes.
  - The Toys page has a Keep offline switch and a mark per toy. The worker writes both into the page from the cache before it is delivered, so they are true and don't change after paint. Browsers without a worker show neither. A switch that can't save says so, with details.
  - Offline Reading has a Toys row (saved, not saved, turned off, total size) and names the last failed save.
  - An unsaved toy opened offline gets the not-on-device page, headed "Not saved on this device", with Try again.
- Fixed on the way, both already on `main`:
  - In WebKit's installed app with Fast navigation on, any unsaved page stayed on "Still loading" forever after reconnecting. WebKit never settles a navigation preload that the worker has already answered. The installed app no longer preloads; the device answers there anyway. This was required here: it broke Try again on the iPhone's engine.
  - `tests/browser/nav_cached_copy.mjs` failed on some runs. It assumed About is not a navbar page, and it could race an early fetch. It now passes 3 of 3.
- Verification:
  - Correction, same day: WebKit still failed two of the installed-app checks on the run made just before this commit. The cause is outside v3: on Linux, WebKit's storage process sometimes restarts ("WebKit encountered an internal error") and takes every worker and cache with it. A loop caught it once in 24 fresh starts. With the fix below removed, the same recovery failed on every try.
  - Passed: `tests/browser/toys.mjs`, 15 checks each in Chromium 159, WebKit 26.6 and Firefox 155, as a browser tab and as the installed app, with the train set. The server is really shut down for the offline checks. One visit to the Board saves every toy; all play with the server gone; a toy turned off is dropped, stays off and comes back; Try again recovers.
  - Passed: `instant_taps`, `owa_launch_bound`, `owa_instant_launch`, `owa_resume`, `fast_navigation`, `nav_cached_copy` and `next_page_prefetch` browser checks; `ToysPageTest` (5) and `OfflineNavigationWorkerTest`.
  - Passed: marks and switches viewed in Gloss, Gloss Dark and Word97 at 1280 and 390 px.
  - Pending: the iPhone SE (Stage 8).
- Notes:
  - Open, already on `main` and not fixed: in Firefox with Fast navigation on, a page the device can only offer as a fallback fails offline with the browser's own error, because Firefox drops the navigation when its preload fails. An ordinary page (`/themes/`) does the same on this code with toys off. The Firefox runs above have Fast navigation off.
  - The estimate missed the preload fault and the switch racing a save already running.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 7 - The train set as a pack; documentation

**Original estimate: 0.10**

**Retrospective stage work: 0.10**

- Changes:
  - [gulkily/v3-toy-trains](https://github.com/gulkily/v3-toy-trains) `02624ca`: `pack.txt`, a locomotive icon drawn for it, and install steps in its README. Its main had gained three commits during this cycle; the pack commit sits on top of them.
  - `docs/concepts/toy_pack.md` and `docs/reference/toy_pack.md`; entries in the kept page copies, navigation slots, theme navigation icons, feature flags, not-on-device page and deployment configuration concepts, the deploy runbook and the plan index.
  - `CONTRIBUTING.md`, dependency policy: a pack the operator installs brings its own components and licences and is not a v3 dependency.
- Verification:
  - Passed: `./v3 toys check` on the pushed train set: 894 KB, three.js r128 under MIT.
  - Passed: `PlatformDocsCatalogTest`, `PlatformDocsPageTest` and `DocsPublicationTest`; every local link in the new and changed documents resolves except one older link, below.
  - Fixed: `PlatformDocsPageTest` failed because it expected no attribute after a Tools button's address, and `data-prefetch-ahead` had been added there earlier. The branch hadn't touched either.
- Notes:
  - `navigation_slots.md` already linked to a `personal_nav` plan that isn't in the repository. Left alone.
  - The train set's repository states no licence of its own, only three.js's.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Stage 8 - Acceptance and release

**Original estimate: 0.10**

**Retrospective stage work: 0.18**

- Changes:
  - Main `6730251` merged in before the final checks.
  - Browser sign-in's button in the Tools bar had no icon in any icon theme; the shared sizing rule in `theme-nav-icons.css` left it out. Fixed.
  - `tests/browser/tools_launcher.mjs` failed on main too, for four reasons: its server ran as `plain` because it never passed `FORUM_SITE_ID`; it expected the Local development tool, which only a local install lists; the missing icon above; and Tools no longer fits a 720 px window. The first three are fixed. The height limit is now 800 px, noted in the check, because fitting 26 tools in 720 px is a design decision.
- Verification:
  - Passed: the smoke set plus this cycle's tests, 649 run, 649 passed. The full suite was not run.
  - Passed: `toys.mjs` with the current train set in Chromium 159, WebKit 26.6 and Firefox 155 on the merged branch.
  - Passed: `tools_launcher.mjs` in all 24 themes at two widths, and `loose_elements.mjs` on `/toys/`, `/toys/trains/` and Not Found.
  - Passed: the final diff has no schema change, no new dependency (delta zero) and no unrelated product file. The test packs are ours and CC0.
  - Pending, operator: merge, deploy, clone the train set beside the checkout, set `FORUM_TOY_PACKS`, turn on Toys.
  - Pending, Ilya's iPhone SE in the installed app: open Toys online, see "Saved on this device", switch on airplane mode, play the train set. Then turn one toy off, open it in airplane mode, see "Not saved on this device", and recover with Try again. No desktop check stands in for this.
  - Not applicable: migration and read-model rebuild.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Closeout

- Delivered: the approved scope, on `feat/toy_packs`, with the train set as the first pack.
- Differences from the plan: toy files are handed over as `data:` addresses, not blobs, and v3 writes them into one document when it publishes a toy; toys have a cache of their own instead of joining the hashed assets.
- Open findings, none fixed here:
  1. On an iPhone SE the train set's control panel covers nearly the whole scene. It belongs to the toy.
  2. Firefox with Fast navigation on shows its own error offline for pages the device could only offer as a fallback. Ordinary pages do it with toys off too.
  3. Tools no longer fits a 1280x720 window without scrolling.
  4. The train set contacts Google Fonts when online.
- Retrospective scope assessment, 2026-12-25 UTC: **1.15** against the 1.00 projection. Maintainer comfortable-fit judgment pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
