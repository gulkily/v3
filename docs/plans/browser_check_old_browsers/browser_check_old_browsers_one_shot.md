# Browser check in IE6 and Netscape 3

Cycle: `v3/browser_check_old_browsers`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [browser_check_old_browsers](../effort_ledger/browser_check_old_browsers.md)

**Cycle estimate: 0.15**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, chat, 2026-12-28): "for the diagnostics page, will it work in older browsers like ie6 and nn3? please review the pollyanna jstest1.html for ideas". Then, on the proposal below: "s/too old/incompatible, one-shot to pr please".

Authorization: that reply, for proposal items 1 to 3 and the wording change, carried to an open PR. Excluded: merge, deploy, a Send button and comment field (its own cycle), a consent box, a Run button.

Outcome and work type: application. In a browser whose JavaScript cannot run `diagnostics.js` (Netscape 3 and 4), `/diagnostics/` still reports what it can, without an error popup. IE6 and modern browsers keep every line they have.

Findings (code read, not run in either browser):
- IE6: `diagnostics.js` parses as ECMAScript 3 and tests for newer features before use. No fault found.
- Netscape 3: `try`, `===`, `in` and function expressions are syntax errors, so no line of the script runs, and the page says "javascript: off". It draws form fields only inside a `<form>` (general knowledge), so the report box does not show.

Approach and risks:
1. Put the report box in a named `<form>`, as jstest1 does. The form has no submit button.
2. Add `diagnostics_basic.js`, inlined before `diagnostics.js`, in jstest1's syntax: named functions, `==`, no `try`, `in`, regular expressions or literals. It writes `javascript: on`, the language, screen and time when the browser has them, and `full check: failed`. `diagnostics.js` drops that last line when it runs. A `window.onerror` handler adds the error to that line and returns true, so the full script's syntax error shows no popup; `diagnostics.js` removes the handler when it finishes.
3. Add one `basic features` line naming which of getElementById, createElement, innerHTML, XMLHttpRequest, document.all and document.layers the browser has. One line, not six, so reports stay short.
4. The timer check changes the box after paint, so it reports only where the full check did not run. MSIE 3.0 skips it, as in jstest1.
5. The server's value becomes "off or incompatible".
- Risk: the basic script breaks a modern browser's report. Mitigation: `diagnostics.js` does not depend on it; test both together and each alone.

Reuse decisions: extends the existing page, script and test. A second script file is needed because one syntax error stops a whole script, so the basic lines cannot live in `diagnostics.js`.

Completion conditions: with the full script unable to parse, the box holds the server lines and the basic lines and no error shows; in Chromium the table, report and Copy work as before; without scripts the page says "off or incompatible".

Concepts touched: [browser check](../../concepts/browser_check.md).

Verification and recovery plan: `./v3 test --smoke DiagnosticsPageTest`; headless Chromium with scripts on, scripts off, and the full script made unparseable. Real IE6 and Netscape 3 are not available here and stay unverified. Recovery: revert the commit.

Predecessor: [browser_check_plain](../browser_check_plain/browser_check_plain_one_shot.md).

Feedback items: no open item covers this; follows PF-20261210-F01 and PF-20261214-F01 (done).

Starting revision and branch: `fix/browser-check-old-browsers` from `origin/main` `e008f16`.

Planning commit: `d217a11`.

Dated execution history:
- 2026-12-29: implemented as planned. Correction: the handler first hid the error, which breaks the project's rule against swallowing errors. It now adds the error to the `full check` line, and lets any later error show.
- 2026-12-29: the test's fake browser throws on `screen`. That stops the basic script, which has no `try`; the full script still reports everything.
- 2026-12-28: found while answering the question, outside this change: zenmemes.com refuses plain IE6 on Windows XP SP2/SP3. Recorded under item 9 of the [basic-first checklist](../basic_first_checklist.md).
- 2026-12-29: correction: the finding above is wrong as stated. The maintainer browses the site in IE6 with no trouble beyond layout bugs. It came from scripted requests with one IE6 browser string, not from IE6. The checklist line is [removed](../ie6_refusal_note/ie6_refusal_note_one_shot.md).

Follow-up, not planned: a Send button and a comment field, as in jstest1, for browsers with no working Copy.

Outcome: `/diagnostics/` reports basic lines where `diagnostics.js` cannot run, the report box is in a form, and the no-script value is "off or incompatible". Modern reports gain one line, `basic features`.

Verification: smoke set plus DiagnosticsPageTest: 537 of 538 passed, the one failure being the test's fake browser running both scripts as one; fixed, then DiagnosticsPageTest passed (4 of 4). Full suite not run. `diagnostics_basic.js` parses as ECMAScript 3, and the test rejects syntax newer than Netscape 3. Headless Chromium: scripts on at 375 px (all lines, no sideways scrolling, Copy takes the whole report, one request), scripts off, and the full script made unparseable (basic lines, the error in the report, no uncaught page error). Not checked: real IE6, Netscape 3 or Netscape 4.

Final review: diff limited to the page, its two scripts, test and docs. Themes and roles inapplicable: the page uses neither.

Commit/merge/publication status: PR follows; not merged or deployed.

*— Claude · 2026-12-29 UTC · Model: Claude Opus 5.6*
