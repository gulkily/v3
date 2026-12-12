> **Feature plan:** [Step 1](./site_pack_step1_solution_assessment.md) · [Step 2](./site_pack_step2_feature_description.md) · [Step 3](./site_pack_step3_development_plan.md) · [Step 4](./site_pack_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./site_pack_debug_log.md)

Effort study: `railspike-effort` / `v3/site_pack`; [cycle ledger](../effort_ledger/site_pack.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.95**

Step 2 approved and committed in `12fd95b9a`.

Storage changes: none. No read-model table, column or index changes. The pack is read from files; its assets are copied into a gitignored folder.

## Concepts touched

- [Site profile](../../concepts/site_profile.md): a profile can come from a pack (changed; Stage 2 updates the page).
- [Deployment configuration](../../concepts/deployment_configuration.md): `FORUM_SITE_PACK` (changed; Stage 2).
- [Presentation slots](../../concepts/presentation_slots.md): a `pack` choice for the editorial, favicon and stylesheet slots (changed; Stage 4).
- Site pack: new concept page `docs/concepts/site_pack.md` (Stage 6).

## Completion Contract

- **Normal entry:** `./v3 private-config edit` sets `FORUM_SITE_PACK=<path>`; `./v3 start` locally, Deploy now on a server.
- **End-to-end:** with the fixture pack, the board, a baked thread page and About show the pack's name and default theme at first paint; its Night counterpart is in the menu; its favicon and About are served; `./v3 pack check` passes.
- **Recovery:** a broken pack makes the site `plain` and Tools shows the problem with a closed Details; `./v3 pack check` names file and line; fixing and redeploying restores it. Unsetting the key restores the built-in profile.
- **Deployment/external:** none in this cycle; the first real server isn't chosen, so that environment is reported unverified.
- **Release:** open PR on `feat/site-pack`, merged by the maintainer.

## Key Risks

- **High risk:** **Fallback hides a broken pack.** Impact: an operator sees `plain` and doesn't know why. Validation: Stage 2's broken-pack test. Mitigation: the error is kept and shown in `./v3 status` (Stage 2) and Tools (Stage 5), never swallowed.
- **Registries read as constants.** Impact: some caller misses pack themes. Validation: Stage 3 lists callers of `ThemeRegistry::all()`, `stylesheetPaths()`, `permitted()` and `counterpart()`. Mitigation: the pack merges in inside those methods, so the ~60 calling files need no change.
- **Baked pages.** Impact: a pack theme falls back on thread pages. Validation: Stage 3 renders a baked thread with the fixture pack. Mitigation: the static build already reads the allow-list from `ThemeRegistry`.
- **Files copied into the web root.** Impact: a pack places unexpected files. Mitigation: only listed `.css` and `.ico`/`.png` files, names checked, copied into `public/assets/pack/`.

## Stage 1

**Estimate: 0.15**

- Goal: read a pack and check it from the CLI, with nothing else wired.
- Dependencies: none.
- Expected changes: new `SitePack` value class (`SitePack::fromDirectory(string $path): SitePack`, `problems(): list<string>`, `profile(): array`, `themes(): list<array>`, `assets(): list<string>`); `pack.txt` format `site-pack-v1` (`Site-ID`, `Display-Name`, `App-Name`, `Default-Theme`, `Auto-Light`, `Auto-Dark`, `Permitted-Theme`, `Theme: <name> | <label> | <mode> | <counterpart>`, `Favicon`, `Calendar-Time-Zone`, `Site-Description`, `Busy-Title`, `Busy-Text`), `about.txt` read with `AboutFile`; `./v3 pack check [path]` (`scripts/pack_check.php`); fixtures `tests/fixtures/site_pack/` and `tests/fixtures/site_pack_broken/`.
- Verification approach: `SitePackTest` (good pack parses; each broken line reported with file and line; unknown key is a warning; built-in theme name or site ID rejected); run `pack check` on both fixtures.
- Estimate details: driver: new parser and its error messages; uncertainty: low, `AboutFile` and private config give the pattern.
- Risks or open questions: none beyond the key risks.
- Canonical components/API contracts touched: `AboutFile` (reused), `Key: value` format per `AGENTS.md` (reused), `./v3` dispatcher (extended).

## Stage 2

**Estimate: 0.15**

- Goal: the pack's profile becomes the active site, with fallback and status.
- Dependencies: Stage 1.
- Expected changes: `FORUM_SITE_PACK` in `PrivateConfigSchema`; `SiteProfileRegistry::all()` adds the pack's profile when the key is set and the pack loads; `active()` prefers it over `FORUM_SITE_ID`; on failure, `plain` plus a recorded load error (`SiteProfileRegistry::packError(): ?string`); `scripts/status.php` prints the pack path, commit and error; concept pages `site_profile.md` and `deployment_configuration.md` updated.
- Verification approach: `SiteProfileRegistryTest` cases for pack active, pack beats site ID, broken pack falls back with error, key unset unchanged.
- Estimate details: driver: precedence and caching the load once per request; uncertainty: low.
- Risks or open questions: the existing throw for an unknown `FORUM_SITE_ID` in a private file is skipped while a pack is active.
- Canonical components/API contracts touched: `SiteProfileRegistry` (extended), `PrivateConfigSchema`, `DeploymentSettings` (reused).

## Stage 3

**Estimate: 0.20**

- Goal: pack themes work everywhere a built-in theme does.
- Dependencies: Stage 2.
- Expected changes: `ThemeRegistry::all()`, `counterpart()` and `stylesheetPaths()` include the active pack's themes (paths under `/assets/pack/`); the static build copies listed pack assets into gitignored `public/assets/pack/` before fingerprinting; `.gitignore` entry.
- Verification approach: `ThemeRegistryTest` (pack theme listed, counterpart, path); `LocalAppSmokeTest`-style check that a baked thread page's allow-list contains the pack theme; `check_static_artifacts.php` passes with the fixture pack.
- Estimate details: driver: asset copy and fingerprints; uncertainty: medium, whether fingerprinting covers a subfolder unchanged.
- Risks or open questions:
  - Impact: `/assets/pack/` files not fingerprinted. Early warning: `check_static_artifacts.php`. Mitigation: copy flat as `pack-<name>.css` instead.
- Canonical components/API contracts touched: `ThemeRegistry` (extended), `scripts/build_static_artifacts.php` (extended), `templates/layout.php` theme map (reused unchanged).

## Stage 4

**Estimate: 0.15**

- Goal: the pack's About, favicon and editorial copy show.
- Dependencies: Stage 3 (assets copied).
- Expected changes: `pack` added to the `editorial`, `brandedStylesheet` and `favicon` slot choices; `FaviconRegistry` resolves `pack` to the copied icon; `ProfilePresentationContent` builds the `pack` editorial entry from `pack.txt` and reads About from the pack's `about.txt` (a full path, not `resources/about/`); `presentation_slots.md` updated.
- Verification approach: `ProfilePresentationContentTest` and `PresentationSlotRegistryTest` pack cases; About page renders the fixture's paragraphs and links.
- Estimate details: driver: editorial fields a pack must supply vs. defaults; uncertainty: low.
- Risks or open questions: a pack with no busy copy uses `plain`'s.
- Canonical components/API contracts touched: `PresentationSlotRegistry`, `FaviconRegistry`, `ProfilePresentationContent` (extended), `AboutFile` (reused).

## Stage 5

**Estimate: 0.10**

- Goal: Tools shows which pack is live and why it failed.
- Dependencies: Stage 2.
- Expected changes: status lines for pack path, commit and load error in the operator status collector, error with closed copyable Details per `CONTRIBUTING.md`.
- Verification approach: status test with good and broken fixture; Tools page render check.
- Estimate details: driver: fitting the existing status format; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: `OperatorStatusCollector`, `HealthIndicators` (extended).

## Stage 6

**Estimate: 0.05**

- Goal: an operator can write a pack from the docs alone.
- Dependencies: Stages 1–5.
- Expected changes: `docs/reference/site_pack.md` (format, every key, example, how to deploy), `docs/concepts/site_pack.md`, pointers from the theme guide and `v3_cli.md`.
- Verification approach: build a second scratch pack outside the repo from the doc only and `pack check` it.
- Estimate details: driver: format reference; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: docs only.

## Stage 7

**Estimate: 0.10**

- Goal: replay the Completion Contract end to end.
- Dependencies: Stages 1–6.
- Expected changes: none, beyond fixes found.
- Verification approach: `FORUM_SITE_PACK=tests/fixtures/site_pack ./v3 start`; Chrome screenshots of board, a baked thread and About at 1280px and 390px in both pack themes; swap in the broken fixture and confirm `plain` plus the Tools error; unset the key and confirm the built-in profile; `./v3 test --smoke` plus every test touched. Full suite not run. Known environment (first real server) reported unverified.
- Estimate details: driver: browser checks; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: none new.

## Study Checkpoint

2026-12-11; scope v1; R1 (hashes not re-verified); Claude, single exposed rater.

- Step 3 handoff: **0.95 projected total**, reaffirmed. Stage annotations sum to 0.90; the cycle projection is judged separately. Not hours; no approval to advance.

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*
