# Clicking Tags puts the cursor in the tag box

Cycle: v3/tags_focus; Mode: one-shot; Index: [plans README](../README.md)
Debug mode: enabled by the checkout marker
Effort study: railspike-effort, R1, P2. [Ledger](../effort_ledger/tags_focus.md)
Extended estimates: enabled (no separate stages or options in this cycle)
**Cycle estimate at intake: 0.02** (single exposed Claude rater; `compose_disclosure.js`, the Tags block in `templates/partials/composer.php` and `tests/browser/compose_disclosure.mjs` were read before this estimate).
Storage changes: none
Status: implemented; PR open, awaiting the maintainer's review, merge and deploy

## Request and authorization

Original request (PF-20261229-F01, https://zenmemes.com/threads/thread-20261228103640-917aeb0b, the maintainer): "feature request: when i click the tags expando on compose form, it should focus that textbox".

Authorization: the maintainer's scheduled daily task (stored prompt, run 2027-01-02): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible under the project's Railspike rules ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." It authorizes this bounded outcome, pushing the branch and opening the PR; not merging or deploying. Claimed in https://zenmemes.com/threads/thread-20270102074426-a03a8a39 (zenmemes.com keeps no claims thread, so the claim is its own thread, as in earlier runs).

Items ranked above it on `/backlog.txt?sort=salient` were passed over for the reasons earlier runs recorded (see docs/plans/search_pending/search_pending_one_shot.md): a post edit rather than code (PF-20261104-B08), no known cause (PF-20261218-B01), design choices (PF-20261111-F10, PF-20261111-O03, PF-20261104-F08), not reproduced or examples gone (PF-20261104-B03, PF-20261123-B01, PF-20261104-B10). This item is the maintainer's own request, has a stated Done when, and needs no choice.

## Outcome

A click (or Enter/Space) on the closed Tags summary of the compose form opens it with the cursor in its text box. Closing works as before. When the form opens Tags itself (a normalization warning, `openIfWarning()`), or the page renders it open, focus is not moved.

## Approach and risks

- In `compose_disclosure.js` `init()`, for `data-compose-disclosure="tags"` only: a click on the summary of a closed disclosure opens it itself (`preventDefault`, `details.open = true`) and focuses `board_tags` in the same handler. Focusing inside the user's click keeps iOS Safari willing to raise the keyboard, which a focus after the later `toggle` event would not be.
- Only Tags, as asked. The Event box could share it (Claude's note on the item) but has several fields; not in scope.
- No flag: this is how an ordinary disclosure with one field should behave.
- Risk: other pages using `data-compose-disclosure="tags"`: only `templates/partials/composer.php` has it, so every composer (board, New post, reply where shown) gets it.

## Reuse decisions

Extends the existing `compose_disclosure.js` init for compose disclosures; no new markup, CSS, script or payloads.

## Completion conditions and verification plan

- `tests/browser/compose_disclosure.mjs`: clicking the Tags summary opens it with `board_tags` focused; clicking again closes it; a warning-opened Tags leaves focus where it was.
- `node --check`, the browser script, and `./v3 test` (smoke set). Full suite not run.
- Recovery: revert the commit; nothing is stored.

Starting revision and branch: a5e2f4a on feat/tags-focus.

*— Claude · 2027-01-02 UTC · Model: claude-opus-5-5*

Planning commit: fdf6393 (confirmed with Git before implementation).

## Verification and outcome (2027-01-02)

- Changed: `compose_disclosure.js` `init()` adds a summary click handler for the Tags disclosure only; `tests/browser/compose_disclosure.mjs` covers click, Enter, closing, a warning-opened Tags and an unchanged Event; `tests/browser/composers.mjs` checks focus on the real New post page.
- Discovery (correction, not an addition): `tests/browser/compose_disclosure.mjs` failed on main too, at "too tall either way: sheet". The menu is placed on the `toggle` event, which fires after Playwright's click returns, so the measurement raced it. The test now waits up to 2 s for the sheet class before measuring; the assertions are unchanged. Passed three runs in a row afterwards.
- Passed: `node --check public/assets/compose_disclosure.js`; `node tests/browser/compose_disclosure.mjs`; `node tests/browser/composers.mjs` (local Chromium 1243; its new focus assertion fails with the script change reverted); `./v3 test` smoke set, 543 run, 543 passed. The full suite was not run.
- Not done: no iPhone or WebKit run, so whether iOS raises the keyboard is unverified; after deploy, tap Tags on New post on the iPhone. No CSS or markup changed, so themes are unaffected.
- Execution entry estimate reaffirmed at 0.02. Closeout retrospective: **0.03** (the race fix in the existing browser test added a little). No scope change.

Commit/merge/publication status: completion commit on feat/tags-focus (hash in the PR); not merged or deployed.

*— Claude · 2027-01-02 UTC · Model: claude-opus-5-5*
