# No Tools buttons in the beside pane — one-shot

Cycle: `v3/beside_tools_footer`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](beside_tools_footer_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/beside_tools_footer`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/beside_tools_footer.md))

**Cycle estimate: 0.02** (retrospective 0.02)

Storage changes: none.

Status: technically complete on its branch. Next action: maintainer merges, deploys and tries it.

## Request and authorization

Original request, 2026-12-24 local (maintainer, Claude chat): "urgent demo request, please make the tools pages in beside stop showing the tools buttons footer, it looks really bad"

Authorized as a one-shot. Feedback item: PF-20261224-F03.

## Outcome

A tools page shown in the beside pane has no Tools buttons card at its end, from the first frame. The same page opened normally keeps it.

Excluded: the buttons on the Tools page itself; tools pages outside the pane.

## Approach and reuse

`templates/layout.php` already hides the header, ruler and status bar of a page framed in the pane, before paint. Add `.tools-nav-card` to that rule. Every tools page renders the buttons through `templates/partials/tools_nav_card.php`, so one selector covers them all. No new component, script or copy.

Risk: hiding it outside the pane. The rule needs `data-open-beside-framed`, which only the pane's own frame gets.

Concepts touched: [open beside](../../concepts/open_beside.md), used unchanged.

## Verification plan

- `tests/browser/open_beside.mjs`: the card is hidden in the pane and visible at top level.
- Smoke set. The full suite is left to the maintainer.

Starting revision and branch: `eb9d1d2`, `fix/beside_tools_footer`.

## Study history

- 2026-12-25T03:21Z intake: projection **0.02**, scope v1, R1, P2, single Claude rater; not pristine (code read before scoring).
- 2026-12-25T03:22Z closeout: retrospective **0.02**, scope unchanged. Maintainer fit and acceptance pending.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*

## Result

Planning commit: `10b068a`. Implementation commit: the one that contains this section. Delivered as planned.

- `node tests/browser/open_beside.mjs` in Chromium: passed, with the new checks (Preferences in the pane has no Tools buttons; opened alone it has them). Firefox: not run.
- `./v3 test --smoke PreferencesPageTest`: 530 run, 530 passed.
- Not run: the full suite, production, and the other tools pages one by one (they share the partial).

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
