Cycle: `v3/ie6_hidden_fallback`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (repository marker `.railspike_debug_on`); log [ie6_hidden_fallback_debug_log.md](ie6_hidden_fallback_debug_log.md).

Effort study: `railspike-effort` / `v3/ie6_hidden_fallback`; host ledger [ie6_hidden_fallback.md](../effort_ledger/ie6_hidden_fallback.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.10**

Status: abandoned 2026-11-29 UTC (PR #465 closed unmerged); next permitted action: none. Superseded by work on the "ie6 support ideas" ZenMemes thread (thread-20261129001134-bf0dfedf).

Original request: "we have a serious accessibility/compatibility issue in ie6, see screenshot. can you please look for any solution idea on pollyanna. i'd like to fix it in the next 5 minutes, please." Then: "we want to one-shot a quick fix" and "a quick fix that fixes all the issues".

Authorization: the maintainer's messages on 2026-11-28 (EST) ask for a one-shot quick fix covering every issue in the IE6 screenshot of /compose/thread. Exclusions: no change to how modern browsers render or behave; no rework of the templates' use of `hidden` (the lasting, pollyanna-style fix is noted as a follow-up).

Outcome and work type: application change. In IE6 (and IE up to 8), elements that start with the `hidden` attribute stay hidden, and the account menu panel sits in the page flow instead of on top of the nav bar. The page reads as a stack of working controls instead of overlapping text.

Approach and risks:
- Cause 1: IE6 ignores the `hidden` attribute and CSS attribute selectors, so every hidden element shows (theme popovers, Deploy now, normalization status, image preview, attachment recovery). Fix: a script in an `<!--[if lt IE 9]>` conditional comment sets `style.display = 'none'` on every element with `hidden` once the page has loaded. This is how pollyanna hides things (inline `display:none`, e.g. `default/template/html/form/id_current.template`).
- Cause 2: IE6 has no `<details>`, so the account menu panel is always open, and `position: absolute` puts it on top of the main nav. Fix: in the same conditional comment, a style block makes `.account-menu__panel` static and hides the phone-only `.account-menu__more` list (IE6 ignores the media queries that hide it on desktop).
- **Risk:** elements JS later reveals with `el.hidden = false` stay hidden in old IE. Impact: optional extras (Deploy now, inline status lines) are missing in IE6. Acceptable for a fallback. Modern browsers treat the conditional comment as a comment, so they are unaffected.

Reuse decisions: no new component. One partial, `templates/partials/legacy_ie.php`, included before `</body>` in `templates/layout.php` and `templates/standalone_layout.php`, so both layouts share it.

Completion conditions: in IE6, /compose/thread shows the nav once, no theme list, no hidden status text or image preview; modern browsers' HTML differs only by an HTML comment.

Concepts touched: none (account menu and theme menu used unchanged).

Verification and recovery plan: `./v3 test --smoke` plus a new assertion that a rendered page contains the conditional comment. The IE6 replay itself cannot run in this environment; reported unverified, for the maintainer to check in the VM after deploy. Recovery: revert the partial include.

Starting revisions and branch: `ie6-hidden-fallback` from `origin/main` `50b8821`.

Planning commit: `84209bd` (plan only, before any implementation).

Study history:
- 2026-11-29 UTC, intake and execution entry: **0.10**, before implementation, after reading the header, theme menu and composer templates. Claude, single exposed rater. Scope v1. Reference R1, hashes not re-verified.

Dated execution history:
- 2026-11-29 UTC: added `templates/partials/legacy_ie.php` and included it before `</body>` in both layouts.
- 2026-11-29 UTC, correction: the smoke set failed `AppNavigationPlacementTest::testForumSlotKeepsTodaysHeaderForZenmemes`, which passes on base. The fallback CSS names `.account-menu__panel`, and the test checks that the forum header has no `account-menu` markup. Its `markup()` helper already strips the critical CSS for the same reason, so it now strips the old-IE block too.
- 2026-11-29 UTC, new request: the maintainer asked about pollyanna's light mode (server-side stripping of scripts, styles and heavy tags, toggled by `?light=1`/cookie). Disposition: not built here; a larger change with its own toggle. Suggested as a follow-up cycle.

- 2026-11-29 UTC: the maintainer reviewed the result ("it still doesn't look great") and abandoned the quick fix in favour of the thread's proposal: one theme with IE6-level support. PR #465 closed.

Outcome: abandoned after implementation; not merged. Lasting follow-up (not done): render initially hidden elements with inline `display:none` the pollyanna way, or add a light mode.

Verification: `./v3 test --smoke LegacyIeFallbackTest AppNavigationPlacementTest`: 498 run, 498 passed. The full suite was not run. The IE6 replay was not possible here, so the reported failure is unverified until the maintainer reloads /compose/thread in the VM after deploy.

Final review: diff limited to the new partial, two `</body>` includes, one new test, one test helper, and this cycle's plan, ledger, index and debug log. No duplicate components.

Commit/merge/publication status: completion commit `f72d8ca`; branch `ie6-hidden-fallback`; PR #465 closed unmerged; not deployed.

*Claude Opus 5.5, 2026-11-29 UTC*
