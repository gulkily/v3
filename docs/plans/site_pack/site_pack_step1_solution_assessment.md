> **Feature plan:** [Step 1](./site_pack_step1_solution_assessment.md) · [Step 2](./site_pack_step2_feature_description.md) · [Step 3](./site_pack_step3_development_plan.md) · [Step 4](./site_pack_step4_implementation_summary.md)

# Site pack: v3 loads one site from a folder outside the checkout

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/site_pack`; standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.90**

## Original Query

From chat, 2026-12-11, after Step 1 for `studyhall_site` (now withdrawn in favour of this cycle): "it sounds like we should start a private repo that is like a v3 content pack?" Then: "yes, please", with the first pack's private repository created.

## Understood Intent

A v3 server can take its whole site identity from a folder that is not part of v3: profile, About, themes, favicon and editorial copy. The folder is a Git repository of its own, public or private, cloned next to the v3 checkout. Private config names it; v3 loads it as if the profile were built in.

The first pack is Study Hall, a fan-run study club whose style plan is ready (paper, navy ink, ivy tabs, highlighter). Its pack is kept private so the site's About can say what the club is about without that text entering the public v3 repository. Building the Study Hall theme itself happens in that pack, after this cycle, not in v3.

This is the narrow form of the "site pack" that [`plain_default_site`](../plain_default_site/plain_default_site_step1_solution_assessment.md) Option B described and saved for later: one external pack, with the built-in profiles (plain, zenmemes, chouse, qdb, mitrapclub, jetlag) staying where they are.

## Problem Statement

Today a site's identity can only live in v3's own source: `SiteProfileRegistry`, `ThemeRegistry`, `PresentationSlotRegistry`, `FaviconRegistry`, `ProfilePresentationContent` and `resources/about/`. A site that can't or shouldn't be in the public repository has no way to exist.

## Concepts touched

- All options: [deployment configuration](../../concepts/deployment_configuration.md) (changed: a private config key naming the pack); [presentation slots](../../concepts/presentation_slots.md) (changed: slot choices come from the pack as well as the code); [page theme](../../concepts/page_theme.md) (used unchanged); site pack (candidate new concept).

## What a pack holds

Same in every option; the options differ in how v3 reads it.

| Part | Today, for a built-in site | In a pack |
| --- | --- | --- |
| Profile (name, app name, default theme, Auto pair, permitted themes, nav, calendar zone) | entry in `SiteProfileRegistry` | the pack's profile |
| About | `resources/about/<site>.txt` (`about-v1`) | `about.txt`, same format |
| Themes | registry entries plus `public/assets/theme-<name>.css` | the pack's theme list plus its stylesheets |
| Favicon and app icons | `FaviconRegistry` plus files in `public/assets/` | files in the pack |
| Editorial copy (busy page and the like) | `ProfilePresentationContent` | the pack's copy |

Assets: the asset build (`scripts/build_static_artifacts.php`, which already writes the gitignored fingerprinted copies under `public/assets/`) copies the pack's stylesheets and icons into a gitignored `public/assets/pack/` folder, so they get fingerprints and are served by the web server like any other asset. No PHP route serves files from outside `public/`.

## Solution Options

### Option A: Plain-text pack, loaded at startup
**Estimate: 0.90**
Driver: a small `Key: value` reader for the profile and theme list (the format `about-v1` and private config already use), plus merging the result into the five registries. Uncertainty: medium, from how many places assume the registries are constants (tests call `all()` statically; the anti-FOUC allow-list is baked into static pages).

`FORUM_SITE_PACK=/path/to/pack` in private config. The pack holds `pack.txt` (`Schema: site-pack-v1`, the profile fields, one `Theme:` line per theme with label, mode, counterpart and palettes), `about.txt`, `themes/<name>.css`, `icons/`. When the key is set, the pack's profile becomes the active site and `FORUM_SITE_ID` is ignored (Tools says so). A pack theme must use a name no built-in theme uses, so it can't hide one. `./v3 pack check [path]` parses the pack, lists what it found, and fails with the line number of anything it can't read. Tools shows the pack's path, its Git commit and any load error. A broken pack falls back to `plain` with that error shown, never a blank site.

- Pros: inspectable and diffable like the rest of v3; the pack's format is v3's to keep stable, so an internal refactor of the registries doesn't break packs; `pack check` lets an operator test a pack without starting the server.
- Cons: a new file format to document and keep compatible; nav and slot options that the format doesn't cover need adding to it as sites ask for them.

### Option B: PHP pack that returns the registry arrays
**Estimate: 0.65**
Driver: merging arrays the pack returns from `pack.php`; no parser. Uncertainty: low.

The pack's `pack.php` returns `['profile' => [...], 'themes' => [...], 'favicon' => [...], 'editorial' => [...]]`, the same shapes the registries hold today, and v3 merges them in. Same assets step, `pack check` and fallback as A.

- Pros: smallest change; anything a built-in profile can set, a pack can set.
- Cons: the pack is code that runs on every request, and it's coupled to v3's internal array shapes: renaming a registry field breaks every pack, and v3's tests can't see that. Less inspectable than text.

### Option C: The full site-pack epic
**Estimate: 1.60**
Driver: moving every built-in profile into `sites/<id>/` folders too. Uncertainty: high.

`plain_default_site` Option B as written: every site, built-in or not, is a pack, and v3 ships only `plain`.

- Pros: one way to define a site; a default install carries no other site's material.
- Cons: above 1.0, so an epic; the visible gain for Study Hall is the same as A.

## Recommendation

**Option A**, as cycle `site_pack`. It's the text-file shape v3 already uses for About and private config, it keeps packs stable while v3 changes underneath, and A's loader is the first piece Option C would need anyway. Study Hall's pack (profile, About, the Study Hall and Study Hall Night themes, favicon) is then built in its own repository as the cycle's first real user and the vertical slice.

**Decisions for you:**
1. `FORUM_SITE_PACK` replaces `FORUM_SITE_ID` when both are set (my suggestion), or a pack must also be named by `FORUM_SITE_ID` to be active?
2. Can a pack permit built-in themes (Light, Dark, Gloss…) alongside its own, or only its own? My suggestion: both, listed by name in `pack.txt`, as profiles do today.
3. When the pack's files change on the server (after a `git pull` in the pack), does the change show at the next deploy, as the Rap Club's About does, or does Tools get a "Reload pack" button? My suggestion: next deploy for this cycle.
4. Should the Deploy page also pull the pack repository, or does the operator pull it by hand? My suggestion: by hand for now, with Tools showing the pack's commit so a stale pack is visible.

**Vertical-slice viability:** with `FORUM_SITE_PACK` pointing at a minimal test pack in `tests/fixtures/`, `./v3 start` shows that pack's site name, default theme (at first paint, on baked pages too), About and favicon; `./v3 pack check` passes on it and fails with a line number on a broken copy; unsetting the key brings back the built-in profile unchanged.

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

## Revised Direction

From Ilya, 2026-12-11: approved Step 1 (Option A, plain-text pack). The four decisions got no separate answers, so the suggestions stand and Step 2 states them as requirements, open to change there: `FORUM_SITE_PACK` wins over `FORUM_SITE_ID`; a pack may permit built-in themes alongside its own; pack changes show at the next deploy; the operator pulls the pack repository by hand, with Tools showing its commit.

*— Revised by Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

## Enhancement Requests

None yet. Related: `plain_default_site` Option B (saved for a later round), which this cycle starts.

## Study Checkpoint

2026-12-11; scope v1; starting revision `228f1b756`; R1 (hashes not re-verified); P2 standing enrollment. Claude, single exposed rater. Intake written after inspecting the five registries, `PrivateConfigSchema`, the asset build and `jetlag_site`, so not pristine.

- Intake and Step 1 handoff: **0.90 projected total**, Option A (Option B 0.65, Option C 1.60; not additive). Not hours or measured labor; no approval to advance.
- Ledger update pending, with the planning commit.
