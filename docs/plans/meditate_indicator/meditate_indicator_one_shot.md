# "Meditate…" loading indicator

Cycle: `v3/meditate_indicator`; Mode: one-shot with approval; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); report due at closeout

Effort study: `railspike-effort`, protocol P2, reference R1 (hashes verified); [cycle ledger](../effort_ledger/meditate_indicator.md)

Extended estimates: disabled

**Cycle estimate: 0.15** (Option A; Option B would be 0.25)

Status: plan written 2026-12-25; awaiting approval; next permitted action: the maintainer picks A or B and approves.

Storage changes: none

## Original request

2026-12-25: "can you please review pollyanna's meditate loading indicator and make a plan to copy it on v3", then "with a feature flag".

Feedback items: no match found in `docs/feedback/items/` (searched for loading, slow and tap wording). Nearest: PF-20261111-B04, the "Searching…" button, already built.

## Authorization

Planning only. Implementation, the PR and closeout wait for an explicit approval.

## What Pollyanna does

Source: `gulkily/pollyanna` at `7a5666d`. Its own scripts were also run in Chrome on a small test page with Chicago's colors.

A small bold label, fixed to the top left corner, above everything. It has two halves:

1. **Leaving.** Clicking a link shows "Meditate..." at once and adds "..." to the tab title. It stays until the next page replaces this one (`ShowPreNavigateNotification()` in `loading_begin.js`; called from the body's `onclick` and `onbeforeunload`).
2. **Arriving.** Each new page starts with "Meditate..." (cream in Chicago). When it has loaded, the label turns to "Ready." (light green), fades, and goes after 5 seconds (`AddLoadingIndicator()`, `HideLoadingIndicator()`).

Also: submit buttons change to "Meditate..." when pressed; a PHP placeholder page says "Meditate..." beside a spinner while a page is built; the word can be changed in `string/en/meditate`; one setting, `admin/js/loading`, turns the label on (on by default).

**Not to copy.** In the test, a file download and a link opened in a new tab both left "Meditate..." and the changed title up for good, because the page never went away.

## What v3 has now

- Navbar links highlight as soon as they are tapped (`fast_navigation.js`). Links in the page, such as a thread title, show nothing until the next page arrives. This is the gap the label fills.
- Search says "Searching…" (`search_pending.js`); other buttons have their own words. They stay.
- Slow server work has the wait page (`docs/concepts/busy_page.md`), which covers Pollyanna's placeholder page.
- `nav_quick_wins` dropped a progress bar for navbar taps in November as extra UI. This request reopens that, behind a flag.

## Decision needed: A or B

**Option A: leaving only (recommended).** Tap a link, "Meditate…" shows until the next page arrives. Nothing appears on a page that has already arrived.

**Option B: leaving and arriving.** Pollyanna's full behavior, "Ready." included. Every page load would then show a label for about 5 seconds, over part of the site name on a phone. That needs an exception to `CONTRIBUTING.md` ("Pages must look final on first paint"). It also adds an inline script to every page, since a deferred script runs too late.

A fills the gap and keeps the rule. B can be added later under the same flag.

## Outcome (Option A)

New flag **Meditate while loading** (`FORUM_LOADING_INDICATOR_ENABLED`): Forum experience, after "Next page ahead", site-changeable, **off by default**. With it on:

- An ordinary click on a link that leaves the page shows "Meditate…" at once, top left. So does sending a plain form.
- It shows for navbar links too, alongside the highlight.
- It takes the theme's own colors (`--active-bg`, `--active-ink`, `--ui-font`). It can't be tapped, moves nothing on the page, and doesn't print. Screen readers hear it once (`role="status"`).
- It does not show for: new-tab and modified clicks, `download` links, links within the same page, `mailto:` and the like, or clicks a script handles itself (the beside pane, inline reply, a list switched in place).
- It goes away when Back restores the page, and after 20 seconds regardless. The time limit covers downloads the link doesn't declare, a stopped load, and a cancelled one.

With the flag off, no script loads and pages behave as today. Without JavaScript, nothing changes.

Differences from Pollyanna: the tab title is left alone, because visit history (`visit_history.js`) saves it; the word is fixed rather than a setting; v3's "…" replaces "...".

Out of scope: button wording, the wait page, a spinner image, navigations started by scripts other than the board switch below.

## Approach and reuse

| File | Change |
| --- | --- |
| `src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php` | The flag, its place in `PRESENTATION_ORDER`, `releasedOn` |
| `src/ForumRewrite/View/TemplateRenderer.php`, `templates/layout.php` | Script path while the flag is on, the same way as `fastNavigationScriptPath`; `data-loading-indicator-state` on the body |
| `src/ForumRewrite/Host/FrontController.php` | Re-render a saved static page whose state disagrees with the flag, like the image and audio states. A page with no state counts as off |
| `public/assets/loading_indicator.js` (new) | Click and submit listeners on `window`, so page scripts go first and `defaultPrevented` is respected (the `open_beside.js` pattern); `pageshow` reset (the `search_pending.js` pattern); the time limit |
| `public/assets/board_view_switch.js` | Ask for the label when a view or sort link has no kept copy and loads from the server |
| `public/assets/site.css` | One rule for the label |

A new script is needed because `fast_navigation.js` handles navbar links only and has its own flag. `.offline-mode-bar` is the closest existing style, but it is a bar with links at the top right, so the label gets its own rule.

## Risks

- **It gets stuck,** as in Pollyanna. Covered by the skip list, the Back reset and the time limit; each has a check below.
- **It flickers** when a kept copy answers in about 0.1 s. Accepted for now, since Pollyanna also shows it at once. If it bothers you on the phone, a short delay is a one-line change.
- **iPhone Safari may not draw it** once a page load has begun. Chromium can't settle this, so it needs a try on the iPhone.
- **First visits after switching the flag** re-render saved static pages one by one, as the image and audio flags do.

## Verification plan

- `LoadingIndicatorLayoutTest` (new): script and body state with the flag on and off; a saved page with the wrong state is re-rendered. Plus the existing feature flag tests.
- `tests/browser/loading_indicator.mjs` (new), against a slow server: the label shows on a thread link and a plain form; it does not show for each case in the skip list; it clears after Back and after the time limit; nothing on the page moves.
- Screenshots in every permitted ZenMemes theme at 375 and 1280 px, for contrast and overlap. A mock-up in Gloss, Chicago and Word97 on 2026-12-25 was readable in all three; on a phone the label just touches the site name.
- `./v3 test --smoke` with the tests above. The full suite is not run.
- Pending after deploy: the iPhone, in Safari and the installed app.

Recovery: turn the flag off.

Concepts touched: new `docs/concepts/loading_indicator.md`; `docs/concepts/feature_flags.md` (its list of cached-page states).

## Study history

2026-12-25: intake and plan handoff **0.15**, scope v1 (Option A), starting revision `e0df774`, R1/P2. Single exposed Claude rater: the source was read before rating, so a pristine intake is missing.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
