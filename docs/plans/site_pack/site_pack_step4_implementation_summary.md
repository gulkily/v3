> **Feature plan:** [Step 1](./site_pack_step1_solution_assessment.md) · [Step 2](./site_pack_step2_feature_description.md) · [Step 3](./site_pack_step3_development_plan.md) · [Step 4](./site_pack_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./site_pack_debug_log.md)

Effort study: `railspike-effort` / `v3/site_pack`; [cycle ledger](../effort_ledger/site_pack.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.95**

Storage changes: none.

Step 4 entry (2026-12-12): Step 3 approved by the maintainer (by voice, "approve step three") and committed in `e30db8a`; planning gate verified (Steps 1–3 committed in `4267226`, `12fd95b`, `e30db8a`). Step 3 projection **0.95 reaffirmed** at entry, same rater and exposure.

Chronology note: a work-in-progress commit with the `SitePack` class alone (`a8503d6`) was pushed before this summary existed, because a repository hook asked for untracked files to be committed while Stage 1 was paused. It holds no tests or wiring; Stage 1's commit below completes it. Nothing was amended.

## Stage 1 - Pack reader and check

**Original estimate: 0.15**

- Changes:
  - `src/ForumRewrite/SitePack.php`: `fromDirectory()`, `problems()`, `warnings()`, `isUsable()`, `profile()`, `themes()`, `about()`, `value()`, `assets()`, `commit()`. Reading never throws; each mistake names `pack.txt` (or `about.txt`) and its line. Unknown keys are warnings. A theme without its own stylesheet uses its counterpart's, the way Gloss Dark uses Gloss's (`themes/<name>.css`).
  - `pack.txt` keys as planned (`Schema: site-pack-v1`, `Site-ID`, `Display-Name`, `App-Name`, `Default-Theme`, `Auto-Light`, `Auto-Dark`, `Permitted-Theme`, `Theme: name | label | mode | counterpart`, `Favicon`, `Calendar-Time-Zone`, `Site-Description`, `Busy-Title`, `Busy-Text`); `about.txt` through `AboutFile`.
  - `scripts/pack_check.php` and `./v3 pack check <path>` (exit 0 usable, 1 problems, 2 usage), in `Key: value` lines; listed in `scripts/README.md` and the `./v3` usage text.
  - Fixtures: `tests/fixtures/site_pack/` (Test Garden: two themes sharing one stylesheet, two built-in themes, About, favicon) and `tests/fixtures/site_pack_broken/` (one mistake per line).
  - `commit()` asks `git rev-parse HEAD` in the pack folder (only when it has a `.git`), so worktrees and packed refs work; the first draft read `.git/HEAD` by hand.
- Verification:
  - `SitePackTest` (5 tests: good pack as a profile, every broken line named, missing folder/files and bad schema, the CLI's output and exit codes, the commit of a pack that is its own repository): passed.
  - `./v3 test --smoke SitePackTest AboutFileTest`: 530 run, 530 passed.
  - `./v3 pack check` on both fixtures by hand: the good pack lists its site, themes, About, favicon and assets; the broken one lists nine problems and one warning, exit 1.
  - `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - `./v3 pack check` needs a path for now; Stage 2 can default it to `FORUM_SITE_PACK` once the key exists (`DeploymentSettings::value()` refuses unknown keys).
  - Discovery for Stage 2: `SiteProfileRegistry::validate()` rejects permitted themes `ThemeRegistry` doesn't know, and pack themes join `ThemeRegistry` only in Stage 3. Stage 2 will register the pack's themes with the registry first (moving that part of Stage 3 earlier) or validate the pack profile after them; to be decided at Stage 2's start and recorded there.
- Estimate details: original scope as Step 3 Stage 1; uncertainty low; no revisions. **Retrospective stage-work assessment: 0.15**, as planned.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 2 - Pack becomes the site

**Original estimate: 0.15**

**Revised estimate (2026-12-12): 0.20** — scope change approved by the maintainer by voice ("Yes, please", answering whether to go on with the pack's themes registered early): the part of Stage 3 that adds pack themes to `ThemeRegistry::all()` moved into this stage, because `SiteProfileRegistry::validate()` refuses a profile whose permitted themes the theme list doesn't know. Stage 3 keeps stylesheet paths, counterparts and the asset copy. Same rater; driver: the extra registry change and its recursion guard.

- Changes:
  - `FORUM_SITE_PACK` in `DeploymentSettings::KEYS` and `PrivateConfigSchema` (with a template example). In the private file it must be absolute, like the other paths; an environment value may be relative to the checkout.
  - New `src/ForumRewrite/ActiveSitePack.php`: reads the setting once per process; `pack()` (usable pack or null), `path()`, `error()`, `reset()` for tests.
  - `SiteProfileRegistry`: the shipped list is now `builtIn()`; `all()` adds the pack's profile after validating it beside `plain`; `active()` returns the pack's profile whenever `FORUM_SITE_PACK` is set and loads, ignoring `FORUM_SITE_ID` (and its unknown-ID error), else `plain`; `packError()` gives the loader's or the validation's reason. Test replacement profiles (`setProfilesForTesting`) leave the pack out.
  - `ThemeRegistry`: the shipped list is now `builtIn()`; `all()` adds the pack's themes (marked `'pack' => true`); new `isBuiltInName()`, which `SitePack` uses so reading a pack never asks for the pack.
  - `SitePack::profile()` carries the plain site's `presentationSlots` (profiles require them; caught by the new fallback path during this stage: status showed "requires presentation slots" instead of loading).
  - `./v3 status`: `FORUM_SITE_PACK` line with the resolved path, `Site pack commit:`, and a `WARN  Site pack not in use; the site shows plain. …` line with the reason; `FORUM_SITE_ID` says when it comes from the pack or is ignored. `./v3 pack check` with no path checks the configured pack.
  - Concept pages: `site_profile.md` (site packs) and `deployment_configuration.md` (`FORUM_SITE_PACK`).
- Verification:
  - `SiteProfileRegistryTest::testASitePackIsTheSiteAndFallsBackToPlainWithItsError`: pack active and beating `FORUM_SITE_ID=zenmemes`, built-ins still listed, pack themes known but not built-in; broken pack and missing folder fall back to `plain` with the reason; unset is unchanged.
  - `StatusCommandTest::testStatusNamesTheSitePackAndWhyItIsNotInUse`: the status lines for a good pack, a broken pack and none.
  - `./v3 test --smoke StatusCommandTest SiteProfileRegistryTest SitePackTest ThemeRegistryTest PrivateConfigSchemaTest`: 550 run, 550 passed. `BackupFeatureFlagTest DeploymentSettingsTest LlmsTxtRendererTest PrivateConfigCommandTest PrivateConfigSchemaTest`: 51 passed.
  - Local server with `FORUM_SITE_PACK=tests/fixtures/site_pack`: the board shows "Test Garden". With the broken pack: 200, plain site, no "Test Garden".
  - `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - Between Stage 2 and Stage 3, a pack theme is listed but its stylesheet isn't served yet (Stage 3 copies and links it). The branch isn't released until Stage 7.
  - Tools does not show the pack yet (Stage 5).
- Estimate details: original scope as Step 3 Stage 2; revised once (above, changed scope with approval). **Retrospective stage-work assessment: 0.20.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 3 - Pack themes everywhere

**Original estimate: 0.20**

**Revised estimate (2026-12-12): 0.15** — the theme-list part moved to Stage 2 (see there); this stage kept stylesheet paths, counterparts and the file copy. Same rater; reason: changed scope, approved with Stage 2.

- Changes:
  - `ThemeRegistry::stylesheetPaths()` points a pack theme at `/assets/pack-<file>.css`; pack themes carry their `stylesheet` (their own file or their counterpart's). `counterpart()` adds the pack's pairs after the built-in ones.
  - `SitePack::publishedName()` (`themes/garden.css` → `pack-garden.css`, `favicon.png` → `pack-favicon.png`).
  - `ActiveSitePack::publishAssets()` copies the pack's listed stylesheets and icon into `public/assets/` (atomic rename; a file is rewritten only when its content changed), called each time the pack loads; `assetError()` keeps a copy failure, and `./v3 status` prints it as `WARN  Site pack files not served. …`.
  - `.gitignore`: `public/assets/pack-*`.
- Verification:
  - `SitePackTest::testPackThemesAreServedPairedAndOnBakedPages`: files copied byte for byte; paths and the shared Garden Night file; counterparts, built-in pairs unchanged; a rendered thread page carries the fingerprinted `/assets/pack-garden.<hash>.css` and the Garden Night theme.
  - `./v3 build-static` on a temp copy of the minimal fixture with `FORUM_SITE_PACK=tests/fixtures/site_pack`: the release's `assets/` holds `pack-garden.2954a0961842.css`, baked pages reference it, and `scripts/check_static_artifacts.php` on the release reports every fingerprinted reference resolved. (The fixture's threads aren't baked as thread pages; the baked pages checked are Activity, About and Instance, which carry the same theme map.)
  - `./v3 test --smoke SitePackTest ThemeRegistryTest SiteProfileRegistryTest StatusCommandTest`: 546 run, 546 passed. `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - Plan deviation, recorded as planned for: Step 3 put the copy in the static build under `public/assets/pack/`. Fingerprinting a subfolder works, but `AssetFingerprint::copyAssets()` skips any path with a folder in it, so baked releases would miss the files; the stage's named fallback (flat `pack-<file>` names) was taken. The copy also runs on load rather than only in the static build, so `./v3 start` and a deploy without `build-static` serve the files too.
  - Discovery: because the pack is read on each load, a `git pull` in the pack shows on the next request for live pages; baked pages still change at the next build. Step 2 said "at the next deploy"; this is sooner, not later. To be stated in the Stage 6 docs.
- Estimate details: original 0.20, revised 0.15 (scope moved to Stage 2). **Retrospective stage-work assessment: 0.15.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 4 - About, favicon and copy

**Original estimate: 0.15**

- Changes:
  - `PresentationSlotRegistry`: `pack` added to the `editorial` and `favicon` choices.
  - `ProfilePresentationContent`: the `pack` editorial entry is plain's with the pack's `Site-Description`, `Busy-Title`/`Busy-Text` and About (`about.txt` paragraphs and links) over it; pack text is kept literal (`%` escaped), not used as a template.
  - `FaviconRegistry`: `pack` resolves to `/assets/pack-<Favicon>`; the manifest's first icon gets `image/png` when the icon is a PNG.
  - `SitePack::profile()`: slots `editorial` `pack`, `about` `short`, and `favicon` `pack` when the pack names an icon, over plain's layout.
  - Concept page `presentation_slots.md`: the `pack` choices.
- Verification:
  - `SitePackTest::testPackAboutIconAndCopyShowOnTheSite`: slot choice, favicon path and manifest type, site description, busy copy, About paragraphs and links; the rendered `/about/` shows "About Test Garden", the pack's paragraph and link, and `<link rel="icon" href="/assets/pack-favicon.png">`.
  - `./v3 test --smoke SitePackTest PlainSiteTest`: 532 run, 532 passed; `PresentationSlotRegistryTest ProfilePresentationContentTest`: 8 passed. `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - Plan deviation: Step 3 listed `brandedStylesheet` among the slots to get a `pack` choice. A pack has no branded stylesheet in its format (its themes carry its look), so the slot keeps plain's `site`; recorded in the concept page.
  - Icons aren't fingerprinted, like the built-in favicons; a changed pack icon may stay cached in browsers.
  - The fixture's busy copy is checked through `busy()`; the busy page itself (shown during rebuilds) wasn't rendered.
- Estimate details: original scope as Step 3 Stage 4, less the branded stylesheet; uncertainty low; no revisions. **Retrospective stage-work assessment: 0.15.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 5 - Tools status

**Original estimate: 0.10**

- Changes:
  - Tools → System status (`/tools/codebase/`), Instance card: `Site pack: Test Garden (testgarden) at <commit>`, with "`FORUM_SITE_ID` is ignored while it is set" when both are set. When the pack doesn't load: "didn't load, so the site shows plain. Run `./v3 pack check` on the server, fix what it names, and deploy again", then a closed, copyable Details block (`step: site pack load`, one `problem:` line per mistake with file and line, `check: ./v3 pack check`). A separate message and Details for files that couldn't be copied (`step: site pack files`).
  - `CodebaseStateController::sitePackState()`; `ActiveSitePack::problems()` keeps the list for one-per-line Details.
  - The Details text writes line breaks as `&#10;`: the layout indents page content, and that indentation was leaking into the `<pre>` (seen in the first screenshot).
- Verification:
  - `SitePackTest::testToolsSaysWhichPackIsLiveOrWhyItIsNot`: the live line with the `FORUM_SITE_ID` note and no Details; the broken pack's message, Details opening `step: site pack load&#10;problem: pack.txt line 12:`, an escaped problem line, and the pack folder path absent from the page.
  - Screenshot at 390px of the Instance card with the broken fixture, Details open: one problem per line, Copy button below (default look only).
  - `./v3 test --smoke` with `SitePackTest SiteProfileRegistryTest`: passed (8 + 17). `php -l`, `git diff --check`. Full suite not run.
- Notes:
  - Plan deviation: Step 3 put this in `OperatorStatusCollector`/`HealthIndicators`, which only `./v3 status` uses (Stage 2 already added the pack there). The Tools page that shows instance facts is System status, so the lines went to its Instance card.
  - Privacy choice: the pack's folder path is left off the web page, because a folder name can name a private site (the first pack is a fan site whose permission is not to be stated); `./v3 status` shows the path to the operator.
- Estimate details: original scope as Step 3 Stage 5; uncertainty low; no revisions. **Retrospective stage-work assessment: 0.10.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 6 - Docs

**Original estimate: 0.05**

- Changes:
  - New `docs/reference/site_pack.md`: the folder layout, every `pack.txt` key in a table with an example, theme stylesheets, `about.txt`, `./v3 pack check`, using a pack on a server, changing it later, what happens when it doesn't load, privacy, and this version's limits.
  - New concept page `docs/concepts/site_pack.md`.
  - Pointers: a "Check a site pack" section in `docs/reference/v3_cli.md`; a note at the top of the theme guide's architecture section; `FORUM_SITE_PACK` in `docs/runbooks/production_deploy.md`'s deployment settings.
  - The reference states the Stage 3 discovery: live pages show a pulled pack on the next request; baked pages at the next deploy or build.
- Verification:
  - Built a second pack (`study-hall`, two themes sharing one file, a built-in theme, an About) outside the repository from the reference page alone; `./v3 pack check` on it: `Status: ok`, exit 0.
  - Every relative link in the touched docs resolves (scripted check); `git diff --check`.
  - Runtime checks inapplicable to this documentation-only stage.
- Notes: none.
- Estimate details: original scope as Step 3 Stage 6; no revisions. **Retrospective stage-work assessment: 0.05.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Stage 7 - End-to-end check

**Original estimate: 0.10**

- Changes:
  - Fix found by the check: the test pack's stylesheet and the reference page's example used colour variables v3 doesn't read (`--bg`, `--text`), so a dark device still saw a light page. Both now set the variables the built-in themes set (`--page-bg`, `--ink`, `--panel`, … as in `theme-dark.css`) plus the theme menu's own selector; the reference explains them.
- Verification (Completion Contract, replayed on a local server, `FORUM_SITE_PACK=tests/fixtures/site_pack ./v3 start`):
  - Normal entry and end-to-end: board, thread and About at 1280px and 390px, with a light and a dark device: every page had `data-theme` `garden` (light) or `gardennight` (dark) at first load, loaded `pack-garden.2954a0961842.css`, titled "Test Garden" on the board, linked `/assets/pack-favicon.png`, and no request failed. Screenshots checked: green Garden by day, dark green Garden Night by night, About with the pack's paragraphs and Find us link. The theme menu offers Garden and Garden Night. `/assets/pack-garden.css` and `/assets/pack-favicon.png` answer 200.
  - Baked pages: Stage 3's `./v3 build-static` run (release assets and references resolved).
  - `./v3 pack check` passes on the fixture (Stage 1) and on a pack written from the docs alone (Stage 6).
  - Recovery: with the broken pack the board is "Plain" (200, no Garden options); `./v3 status` shows the reason (Stage 2 test), and Tools shows the message and Details (Stage 5 test and screenshot). Unsetting the key: "Plain" with no pack; `FORUM_SITE_ID=zenmemes` gives `zenmemes` again.
  - Tests: `./v3 test --smoke` plus `SitePackTest SiteProfileRegistryTest StatusCommandTest ThemeRegistryTest PresentationSlotRegistryTest ProfilePresentationContentTest PlainSiteTest DeploymentSettingsTest PrivateConfigSchemaTest PrivateConfigCommandTest LlmsTxtRendererTest BackupFeatureFlagTest AboutFileTest LocalAppSmokeTest`: 612 run, 612 passed. Full suite not run.
  - Not verified: the known environment (the first real server, not chosen yet) and a real pack in its own repository; other themes than the pack's own in screenshots; the busy page itself.
- Estimate details: original scope as Step 3 Stage 7; no revisions. **Retrospective stage-work assessment: 0.10.**

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

## Closeout

- Stages 1–7 each have a stage-scoped commit with its summary update. History: Step 1 `4267226` (plus the ledger in `fd8551d`), Step 2 `12fd95b`, Step 3 `e30db8a`; a work-in-progress commit `a8503d6` before Stage 1's (disclosed above); stages `f738866`, `54ae897`, `85833aa`, `fbedadb`, `edca71f`, `abb97a8`, and Stage 7's commit with this closeout.
- Completion Contract: normal entry, end-to-end and recovery passed locally; deployment/external: none in this cycle; the first real server is unverified. Release: open PR, merged by the maintainer.
- Touched concept entries (`site_pack`, `site_profile`, `deployment_configuration`, `presentation_slots`) match the delivered behavior; their source links resolve.
- Final diff review: no read-model, dependency or deployment-script change; only listed pack files reach `public/assets/` (`pack-*`, gitignored).
- Deviations from Step 3, each recorded in its stage: theme registration moved into Stage 2 (approved); flat `pack-<file>` names and copying on load (Stage 3's named fallback); no `brandedStylesheet` choice (Stage 4); Tools lines on System status rather than `HealthIndicators` (Stage 5).
- Cycle retrospective scope assessment: **0.95**, as projected (Stage 2's growth offset by Stage 3's shrinkage). Measured time unknown. Maintainer comfortable-fit judgment: pending.
- Next: the Study Hall pack in its own repository, then the first real server; Step 1's Option C (every built-in site as a pack) remains a later round.

*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*
