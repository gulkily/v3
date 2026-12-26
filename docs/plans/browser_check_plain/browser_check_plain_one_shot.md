# Plain browser check page

Cycle: `v3/browser_check_plain`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [browser_check_plain](../effort_ledger/browser_check_plain.md)

**Cycle estimate: 0.1**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, chat, 2026-12-25): "in v3/zenmemes, the browser check page looks like its own design, but it should look completely or just about unformatted. please use pollyanna jstest1.html for reference."

Authorization: that request, as a one-shot carried to an open PR. Excluded: merge, deploy, changing which checks run.

Outcome and work type: application. `/diagnostics/` is plain HTML in the browser's own default look, with no stylesheet.

Approach and risks:
- Reference: Pollyanna `default/template/test/jstest1/jstest1.template`: bare elements straight in the body, no site stylesheet, header or card. Its own few inline rules (input shadow, small monospace) and red consent box are not copied; "completely unformatted" is the closer reading.
- Drop the `site.css` link and the shell, header, card and button-row wrappers. Keep the table (PF-20261214-F01 asked for it, to skim) as an unstyled one, and keep off/no values in bold.
- Keys become plain `td` cells: a default `th` is bold and centred, which would drown the bold values.
- The box goes from 60 to 40 columns so it fits a phone without CSS.
- No stylesheet also means one request fewer, in line with basic-first.

Reuse decisions: the existing template, `DiagnosticsPage` and `diagnostics.js`; no new component. The `.diagnostics-checks` rule in site.css loses its only user and is removed.

Completion conditions: `/diagnostics/` opened from Tools shows unstyled HTML, with and without scripts; no stylesheet request; Copy still copies the whole report.

Concepts touched: [browser check](../../concepts/browser_check.md) (its boundary says the page loads site.css).

Verification and recovery plan: `./v3 test --smoke DiagnosticsPageTest`; headless Chromium at desktop and phone width and with scripts off, including Copy. Recovery: revert the commit.

Predecessors: [tester_diagnostics](../tester_diagnostics/tester_diagnostics_one_shot.md), [diagnostics_table](../diagnostics_table/diagnostics_table_one_shot.md).

Starting revision and branch: `fix/browser-check-plain` from `origin/main` `7b77eb1`.

Planning commit: `29d1bf6`.

Dated execution history:
- 2026-12-25: implemented as planned. The first phone check showed the unbroken 40-character version widening the page, so "viewport" reported 399 instead of 375. Added `overflow-wrap: anywhere` on the table (the page's one style) and `nowrap` on the key cells; it then reported the page at 375.

Outcome: the browser check page is unformatted HTML with no stylesheet; same checks, bold values and Copy.

Verification: smoke set plus DiagnosticsPageTest, 533 passed; full suite not run. Headless Chromium against the front controller: 1100 px, 375 px and 375 px with scripts off; the page is the only request, no sideways scrolling at 375 px, Copy put the whole report on the clipboard. Not checked: real phones, old Internet Explorer.

Final review: diff limited to the template, diagnostics.js, the unused site.css rule, the class comment, the test and docs. Themes and roles inapplicable: the page never used them.

Commit/merge/publication status: PR follows; not merged or deployed.

*— Claude · 2026-12-25 UTC · Model: Claude Opus 5.6*
