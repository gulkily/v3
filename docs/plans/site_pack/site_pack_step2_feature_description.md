> **Feature plan:** [Step 1](./site_pack_step1_solution_assessment.md) · [Step 2](./site_pack_step2_feature_description.md) · [Step 3](./site_pack_step3_development_plan.md) · [Step 4](./site_pack_step4_implementation_summary.md)

Debug mode: enabled; [debug log](./site_pack_debug_log.md)

Effort study: `railspike-effort` / `v3/site_pack`; [cycle ledger](../effort_ledger/site_pack.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.95**

Step 1 approved and committed in `4267226ce`.

Storage changes: none. No read-model table, column or index changes; the pack is read from files. (Step 1 omitted this line; it is `none` for every option there.)

## Problem

A site's identity (name, themes, About, icons, copy) can only live in v3's own public source, so a site that shouldn't be in the v3 repository can't exist.

## Concepts touched

- [Deployment configuration](../../concepts/deployment_configuration.md): new private config key `FORUM_SITE_PACK` (changed).
- [Presentation slots](../../concepts/presentation_slots.md): a slot choice can come from the active pack (changed).
- [Page theme](../../concepts/page_theme.md): used unchanged.
- Site pack: new inventory entry. A folder, usually its own Git repository, holding one site's profile, About, themes, icons and copy in plain text, named by `FORUM_SITE_PACK`.

## User stories

- As an operator, I want to give my server its own name, look and About from a folder I keep in my own repository, so that the site needs nothing added to v3.
- As an operator, I want to check a pack before deploying it, so that a typo shows up as a line number, not a broken site.
- As an operator, I want Tools to show which pack and commit are live, so that I can tell when I forgot to pull it.
- As a v3 maintainer, I want packs to use a documented plain-text format, so that refactoring the registries doesn't break other people's sites.

## Core requirements

1. With `FORUM_SITE_PACK` set to a readable pack, that pack is the active site: its name, app name, default theme and Auto pair, permitted themes (its own and any built-in ones it lists), nav choices, calendar zone, About, favicon and editorial copy. `FORUM_SITE_ID` is ignored while the pack is active, and Tools says so.
2. A pack's themes behave like built-in ones: right at first paint on every page including baked ones, in the theme menu and Preferences, as a thread's `theme:` line, with a light/dark counterpart. A pack theme can't reuse a built-in theme's name.
3. `./v3 pack check [path]` reads a pack without a server and reports what it found, or each problem with its file and line. A server whose pack fails to load shows `plain` and names the problem in Tools, with the usual closed Details; it never shows a blank or broken site.
4. A pack change (after the operator's `git pull` in the pack) shows at the next deploy, the same as a change to the Rap Club's About. Tools shows the pack's path and Git commit.
5. With the key unset, every built-in site looks and behaves exactly as it does today.

## Delivery scope

Application change: the pack reader, the registries reading from it, the asset build copying pack files, `./v3 pack check`, Tools status lines, a test pack under `tests/fixtures/`, and docs (a site pack reference page with the format, the private config entry, the theme guide's pointer). Building the Study Hall pack itself is outside this cycle and happens in its own repository afterwards.

## Completion boundary

- **Normal entry:** set `FORUM_SITE_PACK` with `./v3 private-config edit`, then `./v3 start` locally or Deploy now on a server.
- **End-to-end:** the fixture pack's site shows with its name, theme at first paint, About and favicon; `./v3 pack check` passes on it.
- **Recovery:** a broken pack shows `plain` with the problem in Tools; `./v3 pack check` names the line; fixing it and deploying again restores the site. Unsetting the key restores the built-in profile.
- **Release:** open PR, merged by the maintainer.

## Known user or environment

The first real pack is Study Hall, on a server not yet chosen. Its operator (Ilya) clones the pack repository next to the v3 checkout over SSH, sets the key, and presses Deploy now. Failure to handle: a mistyped path or a pack that doesn't parse. Next action: `./v3 pack check <path>` over SSH, fix, deploy again. Evidence: Tools shows the pack's name and commit with no load error, and the home page shows Study Hall. Until that server exists, this is verified on a local clone only and reported as such.

## Risks

1. **Registries are read as constants in many places.** Impact: some page or test keeps the built-in list and misses pack themes. Earliest validation: Step 3 lists every caller of the five registries. Mitigation: one place merges the pack in, and callers keep calling it.
2. **Baked pages carry an old theme allow-list.** Impact: a pack theme falls back to the default on thread pages. Validation: the fixture pack's theme on a baked thread page. Mitigation: the asset build already rebuilds them at deploy.
3. **Pack files served from the web root.** Impact: a pack could place an unexpected file there. Mitigation: only the stylesheets and icons the pack lists are copied, with checked names and types.
4. **Format churn.** Impact: packs break as fields are added. Mitigation: `Schema: site-pack-v1` line; unknown keys are reported by `pack check`, not fatal.

## Shared component inventory

- `SiteProfileRegistry` (`src/ForumRewrite/SiteProfileRegistry.php`): extended to include the pack's profile and choose it when active; validation reused.
- `ThemeRegistry` (`src/ForumRewrite/View/ThemeRegistry.php`): extended with pack themes and counterparts; `stylesheetPaths()` points them at the copied files.
- `PresentationSlotRegistry`, `FaviconRegistry`, `ProfilePresentationContent`: extended so a pack can supply slot choices, icons and editorial copy.
- `AboutFile` (`about-v1`): reused unchanged for the pack's `about.txt`.
- `PrivateConfigSchema` and `DeploymentSettings`: one new key; `scripts/status.php` reports it like `FORUM_SITE_ID`.
- `scripts/build_static_artifacts.php`: extended to copy pack assets into a gitignored folder under `public/assets/`.
- `./v3` CLI: new `pack check` command beside existing ones.
- `OperatorStatusCollector` / Tools status: new lines for the pack.

## User flow

1. Operator creates a pack repository from the documented format and runs `./v3 pack check`.
2. On the server: clone the pack, `./v3 private-config edit` to set `FORUM_SITE_PACK`, Deploy now.
3. Visitors see the pack's site; Tools shows the pack and its commit.
4. Later: `git pull` in the pack, Deploy now; the change shows.

## Success criteria

- With the fixture pack: name, default theme at first paint on the board, a thread page and About; Night counterpart in the menu; favicon served; `pack check` passes.
- A broken fixture copy: `pack check` names file and line; the server shows `plain` with the error in Tools.
- Key unset: smoke set and the registry, theme and profile tests pass unchanged. Full suite not run.

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

## Enhancement Requests

None yet.

## Study Checkpoint

2026-12-11; scope v1; R1 (hashes not re-verified); Claude, single exposed rater.

- Step 2 handoff: **0.95 projected total**, up from 0.90. Reason: new understanding; baked pages and Tools status add work Step 1 didn't count. Not hours; no approval to advance.
