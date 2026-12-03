# JetLAG HQ nav and theme picker trim

Cycle: `v3/jetlag_nav_trim`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [JetLAG HQ board trim](../jetlag_board_trim/jetlag_board_trim_step4_implementation_summary.md) (unmerged; this branch stacks on it).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_nav_trim_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_nav_trim.md)

Extended estimates: disabled

**Cycle estimate: 0.25 (intake)**

Status: implemented and verified locally; push/PR blocked (no write access in this session); next permitted action: maintainer review.

## Original request

2026-12-03, in chat: "great job, do you have any suggestions what else we can remove from this site? maybe the theme selector? the about link from the nav? the recent link from the nav? what else?" Claude suggested: theme picker off (Auto only), Recent and Agents off the nav, About moved to the page bottom, Tools hidden; thread-page and composer cuts as a later staged cycle; offered "the nav and theme picker as a one-shot". Reply: "please one-shot".

Feedback items: none match.

## Authorization

One-shot for the nav and theme picker on the `jetlag` profile, through to a commit-ready branch (push/PR blocked in this session; see board trim). Excluded: thread page and composer changes (Liked/Flagged by, #, Labels, Markdown help, Post anonymously, Save to Outbox, Tags field), other profiles, merge and deployment.

## Outcome and work type

Application change. On JetLAG HQ:

- No theme picker in the header. The site follows the device: JetLAG by day, JetLAG Night in dark mode. Only Auto, JetLAG and JetLAG Night are permitted, so a browser that saved another theme returns to the default; Preferences still offers the three.
- Nav without Recent, Agents, About and Tools. `/recent/`, `/agent/`, `/about/` and `/tools/` keep working.
- An About link at the bottom of every page.

Allowed paths: `SiteProfileRegistry`, `TemplateRenderer`, `templates/layout.php`, `templates/partials/app_header.php`, `public/assets/site.css`, their tests, `docs/concepts/site_profile.md`, this folder, the plans index and the ledger.

## Approach and risks

- Profile settings like the board trim: `themeMenu` (bool, default true), `navHidden` (list of nav sections left out), `navFooter` (sections moved to a footer link). Tools reuses the existing `toolsNav => 'hidden'` slot (mitrapclub's), so it is hidden for everyone, operators included; the Deploy now header prompt still reaches the operator. Correction to the chat suggestion: there is no operator-only nav item today, so "only operators see Tools" would be new work; not in this one-shot.
- Default theme: today the `jetlag` branded stylesheet forces the default to JetLAG. A profile whose `defaultTheme` is `auto` keeps Auto as the default instead; only jetlag changes (zenmemes and plain use the `site` stylesheet already). Risk: theme scripts that expect the menu element. Validate in the browser (no page errors, dark-mode emulation shows JetLAG Night).
- Footer styling across themes: reuse `nav-link`; check JetLAG, JetLAG Night.

## Reuse decisions

`toolsNav` slot (existing); nav item list in `TemplateRenderer::navItems()` (filter, no new nav component); theme menu partial (not rendered rather than hidden); auto-theme resolution in `layout.php` (unchanged; a saved non-permitted theme already falls back to the default).

## Completion conditions

With `FORUM_SITE_ID=jetlag`: no `data-role="theme-menu"` in the page; nav shows Board, Users, and member items (Messages, Unread, Invite, Account); footer About link; dark-mode browser renders JetLAG Night, light renders JetLAG; other profiles unchanged. Release condition: commit-ready branch; PR when push access exists.

Concepts touched: site profile (three settings; update `docs/concepts/site_profile.md`).

## Verification and recovery plan

`./v3 test --smoke` plus `SiteProfileRegistryTest`, `AppNavigationPlacementTest`, `PresentationProfileMatrixTest`, `ThemeRegistryTest`, `BoardListTest`; browser screenshots light and dark. Full suite not run. Recovery: remove the settings from the profile.

Starting revisions and branch: `feat/jetlag-board-trim` `8cfc14813` (on `origin/main` `c36ca3690`); branch `feat/jetlag-nav-trim`.

Planning commit: `b2060b96c`.

## Dated execution history

- 2026-12-03: record written; planning commit `b2060b96c`.
- 2026-12-03: `SiteProfileRegistry` gains `themeMenu`, `navHidden`, `navFooter` (validated; `navHidden()` includes footer sections). jetlag: `defaultTheme` `auto`, permitted themes Auto / JetLAG / JetLAG Night, `themeMenu` false, `navHidden` recent + agent, `navFooter` about, `toolsNav` hidden.
- 2026-12-03: `TemplateRenderer::navItems()` filters `navHidden`; `defaultThemeName()` keeps Auto for a branded profile whose default is `auto` (only jetlag); layout gets `themeMenuEnabled` and `footerLinks`. `layout.php` and `app_header.php` skip the theme menu when off; `layout.php` renders `<footer class="site-footer">` with the About link (label uses the app name); `site.css` styles it.
- 2026-12-03, correction: tests that assumed every branded profile shows its theme in the header picker, and every agent-enabled profile shows Agents in the nav, now read `themeMenu` / `navHidden` (`ProfileRegressionContract`, `PresentationProfileMatrixTest`).

## Verification

- New `BoardListTest::testSmallSiteNavFollowsTheDeviceWithoutThemePicker` (jetlag nav without Recent/Agents/About/Tools, footer About link, no theme menu, Auto default with JetLAG / JetLAG Night; /about/ still works; chouse unchanged) and `SiteProfileRegistryTest::testNavAndThemeMenuSettingsDefaultToFullAndAreValidated`.
- `./v3 test --smoke BoardListTest SiteProfileRegistryTest AppNavigationPlacementTest PresentationProfileMatrixTest ThemeRegistryTest NavIconSetsTest`: 528 run, 528 passed. Full suite not run.
- Browser (Chrome via playwright-core, local `php -S` with `FORUM_SITE_ID=jetlag`): light scheme renders JetLAG, dark renders JetLAG Night, at 390 and 1280 px, on / and /about/; no page errors. A browser with Word 97 saved falls back to JetLAG. /tools/preferences/ offers Auto, JetLAG, JetLAG Night. chouse (port 8412) keeps its full nav, picker and chouse default.
- `git diff --check` clean.
- Not verified: the signed-in member nav (Messages, Unread, Invite show for approved members via the existing pre-paint script, unchanged); the app navigation slot's account menu with `themeMenu` off (no profile uses both yet; same gate as the forum header).

## Outcome

Delivered: JetLAG HQ follows the device's light/dark setting with no theme picker; nav shows Board, Users, Account and the member items; About is a footer link on every page; Tools, Recent, Agents and About pages work by URL. Tools is hidden for everyone, operator included (no operator-only nav item exists; would be new work).

## Final review

Diff limited to the allowed paths plus the two test-support files above; no duplicate components (filter in the existing nav builder, existing `toolsNav` slot). Concept entry updated.

Commit/merge/publication status: completion commit pending at writing; branch `feat/jetlag-nav-trim` stacked on `feat/jetlag-board-trim`; neither pushed.

## Study history

- 2026-12-03 UTC, intake: **0.25**. Claude, single exposed rater (intake after reading the nav and theme code).
- 2026-12-03 UTC, closeout: **0.25**.

Attribution: Claude · 2026-12-03 UTC · Model: claude-opus-5-5
