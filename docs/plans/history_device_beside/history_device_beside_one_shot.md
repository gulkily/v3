# History page: this device, and visits from Beside

Cycle: `v3/history_device_beside`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [history_device_beside](../effort_ledger/history_device_beside.md)

**Cycle estimate: 0.05**

Storage changes: none

Status: merged (#804); follow-up on branch `fix/history-note-bottom` awaiting maintainer review.

Original request (maintainer, on zenmemes.com, 2026-12-30): "todo: history page should explain that history is only stored on local device" https://zenmemes.com/threads/thread-20261230062556-77f60377 (PF-20261230-F03), and in the same thread, asked as a question: "if history page is shown in beside, we should open its links in the main? is this reasonable right now or awkward? can we target outside of the iframe at all?" https://zenmemes.com/posts/reply-20261230062637-cf638d10 (PF-20261230-F04).

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-31): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Related one-shot items may be bundled only if they clearly belong together. Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Both items come from one thread about one page. Claimed in https://zenmemes.com/threads/thread-20261231074437-68eedd86. Excluded: merge, deploy.

Outcome and work type: application, template copy and page script. Tools → History says in one line, at the bottom of its card, that its list stays in this browser on this device. When the page is open in the Beside pane, a click on a visit loads that page in the main window; the standalone page behaves as before.

Approach and risks:
- `templates/pages/history.php`: a static `<p class="meta">Kept only in this browser, on this device.</p>` under the heading, the same for every viewer and with or without scripts. The noscript line, which also said "in this browser", becomes "History needs JavaScript."
- Same file, the page's own drawing script: when `<html>` carries `data-open-beside-framed` (set before paint by layout.php only inside the pane), each visit link gets `target="_top"`. Both click handlers in `open_beside.js` (the framed-page handler and `takeFramed` for the stack) already leave links with a target other than `_self` to the browser, and the pane's iframe has no sandbox, so the browser loads the visit in the top window. Decided in the client before paint, so the server HTML stays static.
- Risk: a reader who wanted a visit to open in the pane now has to use the main window's History. That is what the maintainer proposed.

Reuse decisions: the existing `meta` paragraph style already used for the empty note; the existing `data-open-beside-framed` marker and open_beside.js's target rule. No new component, CSS, route or flag.

Completion conditions: the line shows on /tools/history/ in every theme without overflow; with History open in the Beside pane a visit opens in the main window; outside the pane, links carry no target; PF-20261230-F03 and PF-20261230-F04 updated.

Verification and recovery plan: `tests/browser/visit_history.mjs` (new checks for both cases), `VisitHistoryPageTest`, the smoke set, a theme sweep of /tools/history/ at 390 and 1280 px. Recovery: revert the commit.

Starting revision and branch: `feat/history-device-beside` from `origin/main` `e6dfcb8`.

Dated execution history:
- 2026-12-31: implemented as planned in one pass. Without the template change, the new browser check fails at "in the pane, History links target the main window".

- 2026-12-31: merged as #804. The maintainer, in this session: "please move the history informational message to the bottom of the history page". Follow-up on `fix/history-note-bottom` from `origin/main`: the line now sits at the end of the History card, under Clear. `visit_history.mjs` passes, the 21-theme sweep at 390 and 1280 px shows no overflow (Gloss 1280 and Word97 390 looked at), smoke set 542 passed. Full suite not run.

Outcome:
History says where it is kept, and visits clicked in the Beside pane open in the main window.

Verification:
`PLAYWRIGHT_MODULE=... CHROMIUM_PATH=... node tests/browser/visit_history.mjs` (headless Chromium): passed, including the new pane check (History opened in the pane, a visit clicked there, main window lands on it) and the standalone check (no target). Theme sweep of /tools/history/ in 21 themes at 390 and 1280 px: the line shows and no page overflows; screenshots of Word97 at 390 px and Gloss and Midnight at 1280 px looked at. `./v3 test --smoke VisitHistoryPageTest`: 542 passed. Full suite not run. Not checked: Firefox, Safari, an iPhone, zenmemes.com.

Final review:
Diff limited to history.php, the browser test, the visit tree concept entry, the two item files, this record, the plans index and the ledger. Themes: no CSS change; all themes checked. Roles: any viewer with the History flag on. No navigation destination added or renamed, so no icon changes.

Commit/merge/publication status: implementation commit in this branch; PR follows; not merged or deployed.

*— Claude · 2026-12-31 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
