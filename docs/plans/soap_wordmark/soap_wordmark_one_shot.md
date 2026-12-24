# RAP / CLUB bar of soap in Bubblegum

Cycle v3/soap_wordmark · One-shot with approval · [Plans](../README.md)

Effort study: `railspike-effort` / `v3/soap_wordmark`; host ledger [soap_wordmark.md](../effort_ledger/soap_wordmark.md). Standing P2 enrollment. Extended estimates: disabled.

**Cycle estimate: 0.05**

Status: implemented, PR open; next permitted action: maintainer merge. Approved by Ilya, 2026-12-24, as cycle 3 of [rap_wordmark](../rap_wordmark/rap_wordmark_one_shot.md#cycle-3-soap_wordmark).

Storage changes: none

## Original request

"perhaps for the pink theme it can be the bar of soap" and "it should read RAP / CLUB, fight club style, please" (Ilya, 2026-12-24). "please go ahead, i merged" (same day, after PR #732).

## Outcome

In Bubblegum, the MIT Rap Club's name in the header is a pink bar of soap with RAP / CLUB pressed into it, on every page. Other sites that offer Bubblegum keep their own header.

## Approach

One rule in `theme-bubblegum.css` on `.wordmark`, which only a site with a `wordmark` setting prints, so no new setting or markup. The bar is an SVG data URI like the theme's other art, drawn for this; the letters are shapes, so they look the same without any font. The name stays as text for screen readers and copying.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*

## Verification

- Passed: `./v3 test --smoke ThemeRegistryTest SiteWordmarkTest NavIconSetsTest` (535 run, 535 passed).
- Chrome, local mitrapclub instance in Bubblegum: home at 1000 and 320px, board at 375px. Nothing passes the page edge.
- Not run: the full suite; Safari, Firefox or a real phone. Bubblegum on another site was not opened; the rule matches only `.wordmark`, which `SiteWordmarkTest` checks other sites don't print.

## Study history

- 2026-12-24 UTC, execution entry: **0.05**. Closeout: retrospective **0.05**. Claude, single exposed rater. R1 not reverified this session.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
