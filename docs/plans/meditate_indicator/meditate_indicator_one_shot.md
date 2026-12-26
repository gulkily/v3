# "Meditate…" loading indicator

Cycle: `v3/meditate_indicator`; Mode: one-shot with approval; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes verified); [cycle ledger](../effort_ledger/meditate_indicator.md)

Extended estimates: disabled

**Cycle estimate: 0.30** (Option B with theme colors)

Status: plan written 2026-12-25; revision 1 the same day (Option B, theme colors); approved 2026-12-25 ("approve"); built and verified on `feat/meditate-indicator`; next: the maintainer merges, turns the flag on and tries it on the iPhone.

Storage changes: none

## Original request

2026-12-25: "can you please review pollyanna's meditate loading indicator and make a plan to copy it on v3", then "with a feature flag".

Revision request, 2026-12-25: "B: leaving and arriving. on the windows classic themes, it should be colored like a tooltip (standard tooltip pale yellow of that era/aesthetic) on other themes, it should follow a similar vibe of being more noticeable than other page elements, since it only appears for a short moment. did you also notice the Ready marker once it's done and how it fades away?"

Feedback items: no match found in `docs/feedback/items/` (searched for loading, slow and tap wording). Nearest: PF-20261111-B04, the "Searching…" button, already built.

## Authorization

2026-12-25: planning only at first. The same day the maintainer replied "approve" to revision 1, which authorizes the build on a branch and an open PR. Merge and deploy stay with him.

## What Pollyanna does

Source: `gulkily/pollyanna` at `7a5666d`. Its own scripts were also run in Chrome on a small test page with Chicago's colors.

A small bold label, fixed to the top left corner, above everything. It has two halves:

1. **Leaving.** Clicking a link shows "Meditate..." at once and adds "..." to the tab title. It stays until the next page replaces this one (`ShowPreNavigateNotification()` in `loading_begin.js`; called from the body's `onclick` and `onbeforeunload`).
2. **Arriving.** Each new page starts with "Meditate..." (cream in Chicago). When it has loaded, the label turns light green and says "Ready.". It then dims in steps: 90% at 0.5 s, 70% at 2 s, 60% at 3 s, 50% at 4 s, gone at 5 s (`AddLoadingIndicator()`, `HideLoadingIndicator()`).

Also: submit buttons change to "Meditate..." when pressed; a PHP placeholder page says "Meditate..." beside a spinner while a page is built; the word can be changed in `string/en/meditate`; one setting, `admin/js/loading`, turns the label on (on by default).

**Not to copy.** In the test, a file download and a link opened in a new tab both left "Meditate..." and the changed title up for good, because the page never went away.

## What v3 has now

- Navbar links highlight as soon as they are tapped (`fast_navigation.js`). Links in the page, such as a thread title, show nothing until the next page arrives. This is the gap the label fills.
- Search says "Searching…" (`search_pending.js`); other buttons have their own words. They stay.
- Slow server work has the wait page (`docs/concepts/busy_page.md`), which covers Pollyanna's placeholder page.
- `nav_quick_wins` dropped a progress bar for navbar taps in November as extra UI. This request reopens that, behind a flag.

## Decision

The maintainer chose **Option B, leaving and arriving**, on 2026-12-25. The other choice was Option A, leaving only (0.15), which showed nothing on a page that had arrived.

Option B needs an exception to `CONTRIBUTING.md`, "Pages must look final on first paint". This cycle adds it there and in `AGENTS.md`, for this label only: it is fixed over the page and moves nothing.

## Outcome

New flag **Meditate while loading** (`FORUM_LOADING_INDICATOR_ENABLED`): Forum experience, after "Next page ahead", site-changeable, **off by default**. With it on:

- **Leaving.** An ordinary click on a link that leaves the page shows "Meditate…" at once, top left. So does sending a plain form. Navbar links show it too, alongside their highlight.
- **Arriving.** Each page has "Meditate…" from its first paint. When the page has loaded, the label turns to "Ready.", dims in Pollyanna's steps (above) and goes after 5 seconds. A tap during "Ready." turns it back to "Meditate…" at full strength.
- It can't be tapped, moves nothing on the page, and doesn't print. Screen readers hear "Meditate…" on a tap, but nothing on arrival, so they aren't interrupted on every page.
- It does not show for: new-tab and modified clicks, `download` links, links within the same page, `mailto:` and the like, clicks a script handles itself (the beside pane, inline reply, a list switched in place), or pages inside the beside pane.
- "Meditate…" goes when Back restores a page, and after 20 seconds regardless. The time limit covers downloads the link doesn't declare, a stopped load, and a page with a picture or video that never finishes.

With the flag off, no script loads and pages behave as today. Without JavaScript, nothing changes.

Differences from Pollyanna: the tab title is left alone, because visit history (`visit_history.js`) saves it; the word is fixed rather than a setting; v3's "…" replaces "...".

Out of scope: button wording, the wait page, a spinner image, navigations started by scripts other than the board switch below.

## Colors

Bold text in the theme's own font, with a 1 px border in the text color.

| Themes | "Meditate…" | "Ready." |
| --- | --- | --- |
| Chicago, Word97, Midnight | Windows tooltip: `#ffffe1`, black text and border, Tahoma | Pollyanna's light green `#e0ffa0`, black |
| Most others (the default) | bright yellow `#ffe14d` on near-black `#141414` text | light green `#c4f58a` |
| Sticker, whose site name is already yellow | black, yellow `#ffe600` text | the default |
| Console, LCD | the theme's text and page colors swapped, so each palette follows | the same swap; Console a shade brighter |
| Arena | white, black text | the same |
| Vapor, Vaporgeist | pink `#ff71ce` | cyan `#7afcff` |
| Forge | ember orange `#ff8c2e` | its green `#7ecf8e` |
| Thermal / Whitehot | amber `#ffb000` / orange `#ff9a1f` | `#7de8b0` / the default |
| Zalgo | red `#ff4d4d` | `#8ff7ff` |

Midnight is the dark version of the same Windows look, so it gets the tooltip too.

Mocked up on real pages in all 23 ZenMemes themes at 375 px on 2026-12-25. Text contrast at full strength is at least 6.2 to 1 everywhere (Zalgo is the lowest). Site-specific themes (Chouse, QDB, Mitrapclub, JetLAG) were not mocked up; they start with the default and get checked during the build.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php` | The flag, its place in `PRESENTATION_ORDER`, `releasedOn` |
| `src/ForumRewrite/View/TemplateRenderer.php`, `templates/layout.php` | Script path while the flag is on, the same way as `fastNavigationScriptPath`; `data-loading-indicator-state` on the body; a short inline script at the top of the body that draws the arriving label, since a deferred script runs too late |
| `src/ForumRewrite/Host/FrontController.php` | Re-render a saved static page whose state disagrees with the flag, like the image and audio states. A page with no state counts as off |
| `public/assets/loading_indicator.js` (new) | Click and submit listeners on `window`, so page scripts go first and `defaultPrevented` is respected (the `open_beside.js` pattern); `pageshow` reset (the `search_pending.js` pattern); "Ready." and its steps on `load`; the time limit |
| `public/assets/board_view_switch.js` | Ask for the label when a view or sort link has no kept copy and loads from the server |
| `public/assets/site.css` | The label's rule and default colors, as variables, in the critical part that is inlined, so the first paint has them |
| `public/assets/theme-*.css` | The variables for the themes in the table that differ |
| `CONTRIBUTING.md`, `AGENTS.md` | The first-paint exception |

A new script is needed because `fast_navigation.js` handles navbar links only and has its own flag. `.offline-mode-bar` is the closest existing style, but it is a bar with links at the top right, so the label gets its own rule.

## Risks

- **It covers the site name.** On a phone the label sits over the top of the site name for 5 seconds on every page. That is Pollyanna's behavior and the point of the flag; taps pass through it.
- **It gets stuck,** as in Pollyanna. Covered by the skip list, the Back reset and the time limit; each has a check below.
- **It flickers** when a kept copy answers in about 0.1 s. Accepted for now, since Pollyanna also shows it at once. If it bothers you on the phone, a short delay is a one-line change.
- **iPhone Safari may not draw it** once a page load has begun. Chromium can't settle this, so it needs a try on the iPhone.
- **First visits after switching the flag** re-render saved static pages one by one, as the image and audio flags do.

## Verification plan

- `LoadingIndicatorLayoutTest` (new): script and body state with the flag on and off; a saved page with the wrong state is re-rendered. Plus the existing feature flag tests.
- `tests/browser/loading_indicator.mjs` (new), against a slow server: the label shows on a thread link and a plain form; a new page has it at first paint, then "Ready.", each dimming step, and removal at 5 s; a tap during "Ready." goes back to "Meditate…"; it does not show for each case in the skip list; it clears after Back and after the time limit; nothing on the page moves.
- Screenshots in every permitted ZenMemes theme at 375 and 1280 px, for contrast and overlap.
- `./v3 test --smoke` with the tests above. The full suite is not run.
- Pending after deploy: the iPhone, in Safari and the installed app.

Recovery: turn the flag off.

Concepts touched: new `docs/concepts/loading_indicator.md`; `docs/concepts/feature_flags.md` (its list of cached-page states).

## Execution history

Planning commit: `a838c498e`, after the unapproved drafts `703fcf9` and `a73e254`.

- **Reuse found during the build.** `background_request.js` already decides when a click or form leaves the page. It now shares that as `ForumRequest.leavesPage`, and also knows that a dialog form, or a button that opens a new tab, does not leave.
- **Correction: a `div`, not a paragraph.** On real pages Zalgo stretched the label across the page and pushed the content down, because it restyles every `p`. The mock-up missed it. The browser test now checks the position in every theme.
- **Correction: the first label has its own time limit,** so it goes even if the script never loads.
- **Test fix outside the feature.** `tests/browser/instant_taps.mjs` failed now and then on `main` too: on a busy machine Chromium requested the previous address again and cancelled the next navigation. No site script was involved. Each offline address now opens in a fresh tab.

## Verification

- Smoke set plus the related tests, on the merged branch: result in the PR.
- `tests/browser/loading_indicator.mjs`: passed. Covers the arriving label, each dimming step, removal at 5 s, a tap during "Ready.", a form, every case in the skip list, the beside pane, the time limit, a missing script, and all 23 ZenMemes themes for contrast (4.5 to 1 or better) and position.
- One-off checks: with a page held for 2.5 s, the label was there 7 ms after the tap and stayed until the next page. A real Back from Chrome's page cache cleared it.
- Screenshots looked at: 23 ZenMemes themes at 375 px and four at 1280 px; Chouse, QDB, MIT Rap Club (both themes), JetLAG (both) and plain at 375 px. The default yellow works in all of the site-specific ones.
- `fast_navigation`, `nav_cached_copy`, `open_beside` and `private_message_leaving` browser tests: passed. `instant_taps`: 8 of 8 under CPU load after the fix.
- Pending: iPhone Safari and the installed app, after deploy. The full suite was not run.

Limitation: published Docs pages take on the flag at the next docs publication, not at once.

## Outcome

Option B delivered behind the flag, off by default. Final review: the diff stays within the planned files plus `background_request.js`, its test, and the `instant_taps` fix.

## Study history

2026-12-25: intake and plan handoff **0.15**, scope v1 (Option A), starting revision `e0df774`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

2026-12-25: revision 1, **0.15 → 0.30**, scope v2 (Option B, colors for each theme, first-paint exception): changed scope. Same rater and references.

2026-12-26: closeout **0.30**, scope v2, unchanged. Maintainer acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

*— Revised by Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
