# JetLAG HQ nav and theme picker trim

Cycle: `v3/jetlag_nav_trim`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Follows: [JetLAG HQ board trim](../jetlag_board_trim/jetlag_board_trim_step4_implementation_summary.md) (unmerged; this branch stacks on it).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_nav_trim_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/jetlag_nav_trim.md)

Extended estimates: disabled

**Cycle estimate: 0.25 (intake)**

Status: planned; next permitted action: implementation.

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

Planning commit: pending.

## Dated execution history

- 2026-12-03: record written.

## Study history

- 2026-12-03 UTC, intake: **0.25**. Claude, single exposed rater (intake after reading the nav and theme code).

Attribution: Claude · 2026-12-03 UTC · Model: claude-opus-5-5
