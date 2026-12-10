Cycle: `v3/cockpit_plain_cards`; Mode: one-shot; Record/index: this file, [plans index](../README.md); predecessors [cockpit_prod_feedback](../cockpit_prod_feedback/cockpit_prod_feedback_one_shot.md) (PR #510) and [cockpit_header_refresh](../cockpit_header_refresh/cockpit_header_refresh_one_shot.md), both merged; epic [operator cockpit checklist](../operator_cockpit_checklist.md)
Debug mode: enabled (`.railspike_debug_on`)
Effort study: `railspike-effort` / `v3/cockpit_plain_cards`; host ledger [cockpit_plain_cards.md](../effort_ledger/cockpit_plain_cards.md). Standing P2 enrollment; parent `v3/operator_cockpit`.
Extended estimates: enabled
**Cycle estimate: 0.20**
Storage changes: none
Feedback: PF-20261208-F06
Status: implemented and committed; next permitted action: push and PR, then the maintainer's review in production.

Original request (2026-12-08, the maintainer, on a screenshot of the Tools cockpit, [thread](https://zenmemes.com/threads/thread-20261208040259-e18e9f49)): "this is hard to read and inconsistent across the modules. can we please talk about improving it?" Discussed across two Claude chats on 2026-12-08 and 2026-12-09, merged on 2026-12-09 into six items. Claude proposed items 1–3 (wording and layout) as a one-shot and items 4–6 (how checks report) as a staged cycle. The maintainer replied "please begin epic".

Authorization: "please begin epic", answering Claude's question "Should I go ahead with both, the 1–3 PR and the Step 1 for 4–6?". This record covers items 1–3 only. Items 4–6 start at Step 1 of a separate staged cycle and are not authorized for implementation here.

Outcome and work type: application change to the annunciator's wording and layout. Boundary: `src/ForumRewrite/Cockpit/StatusModules.php`, `src/ForumRewrite/Cockpit/DeployCheck.php` (one value word), `templates/partials/annunciator.php`, `public/assets/tools.css`, `tests/OperatorCockpitTest.php`, the `status_check` concept entry, feedback item PF-20261208-F06, the epic checklist and this record.

The three items:
1. Each module reads as its name, a plain question, and a plain answer. The `watches` caption (mixed metric names and fragments) becomes a `question`, shown above the value. Deploy's quiet value "current" becomes "up to date", so it answers "Is the live site up to date?" and no longer sits above "code waiting to go live".
2. The source line (SQL, URLs, git commands) moves into the π layer: the annunciator becomes a π scope with its own `dialog_pi` box, and `.annunciator-source` gets `layer-advanced`. With the π off, every module is name, question, answer (plus a reason while lit), so modules in a row line up.
3. Every module's name links where an operator acts. All do already except Tests, which has nowhere to go: no page shows test results. That page belongs with item 4's "Run tests" next step, so Tests stays unlinked here and the gap is handed to the staged cycle.

Approach and risks:
- Questions are written for an operator who doesn't know v3's internals. Values other than Deploy's "current" keep their words; the questions carry the meaning.
- Changing Deploy's value writes one extra block to `state/logs/status_history.txt` on the first view after deploy (the history logs value changes). Harmless.
- If the layered interface is off (`LayerSetting::active()` false), no π renders and sources stay visible, as today. Same rule as every other π dialog.
- The π sits in the card's top-right corner; the first row's last module must not sit under it.
- The "check failed" Details drawer stays visible: a failure's detail is a recovery aid, not an advanced control.

Reuse decisions: `templates/partials/dialog_pi.php` and its `[data-pi-scope]` / `.layer-advanced` CSS (dialog_pi cycle), as on Gallery, Users and Calendar; the existing annunciator classes. No new component.

Completion conditions: with the π off, no module shows a source line and each shows question then answer; with the π on, sources show; with layering off, sources show and no π renders; Deploy reads "up to date" when quiet; Keys still links to User Access; Tests unlinked. Recovery: revert the PR; no stored state changes.

Verification planned: `./v3 test --smoke OperatorCockpitTest` plus any test touching `dialog_pi`; screenshots of `/tools/` at 1280 and 375 wide with the π off and on in Gloss. Full suite not run (maintainer runs it).

Concepts touched: [status check](../../concepts/status_check.md) (changed: question replaces watches; sources in the π layer).

Starting revision and branch: `bafb0b6` on `fix/cockpit_plain_cards`.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5*

Dated execution history:
- 2026-12-09: Plan written.
- 2026-12-09: Planning commit `b2703b3`. Implemented the three items.
- 2026-12-09: Item 3 found nothing to change: every module name already links except Tests, and no page shows test results. Handed to `cockpit_readable_status` with item 4's "Run tests" step.
- 2026-12-09: The π test first rendered both cases from one `Application`; the layered interface is decided once per application, so each case now gets a fresh install (as `GalleryPageTest` does).

Outcome: modules read as name, question and answer; sources behind the card's π (still shown when the layered interface is off); Deploy reads "up to date"; Tests unlinked, handed on.
Verification:
- `./v3 test --smoke OperatorCockpitTest`: 521 run, 519 passed on the first run; the 2 failures were this change's own expectations (Deploy's old word "current", the shared-application π test), fixed. Then `./v3 test OperatorCockpitTest`: 14 run, 14 passed. New: questions render in their modules and `annunciator-watches` is gone; the π scope, box and `layer-advanced` sources with the layered interface on, and none of it with it off.
- Browser (Chromium, Gloss, fixture with one failing test, layered interface on), `/tools/` at 1280×900 and 375×667: π off, 0 of 8 sources visible and both rows' modules one height at 1280 (166 px and 125 px); π on, all 8 visible; the π overlaps no module; no sideways scroll; no page errors. Screenshots checked by eye.
- Not replayed: other themes (only `tools.css` rules the existing classes already used changed), an iPhone in Safari.
- Full suite not run.
Final review: diff within the boundary; reuses `dialog_pi`; no new component, no storage change.
Commit/merge/publication status: completion commit on `fix/cockpit_plain_cards`; push and PR next.
Debug: [debug log](cockpit_plain_cards_debug_log.md).

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5*
