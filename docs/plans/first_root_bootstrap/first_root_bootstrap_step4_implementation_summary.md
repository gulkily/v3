> **Feature plan:** [Step 1](./first_root_bootstrap_step1_solution_assessment.md) · [Step 2](./first_root_bootstrap_step2_feature_description.md) · [Step 3](./first_root_bootstrap_step3_development_plan.md) · [Step 4](./first_root_bootstrap_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./first_root_bootstrap_debug_log.md)

Effort study: `railspike-effort` / `v3/first_root_bootstrap`; host ledger [first_root_bootstrap.md](../effort_ledger/first_root_bootstrap.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.7**
**Cycle retrospective scope assessment: 0.8** (0.7 before Stage 6)

Status: Step 4 complete 2026-12-26 (Stage 6 added the same day); PR review, Ilya's laptop check and comfortable-fit judgment pending

Branch `feat/first-root-bootstrap`, from `docs/first-root-bootstrap-step1` (`10b79e80c`), with `main` at `8ebb0d664` merged in (`8dd7781f8`). Planning gate passed: Step 1 `26eba538f`, Step 2 `bb1238107`, Step 3 `10b79e80c`. Entry projection 0.7 reaffirms Step 3 unchanged. Stage estimates below are copied from Step 3; copying them is not a new rating.

# Step 4: Implementation Summary — First root bootstrap

## Stage 1 - Fresh rule ignores hidden identity threads

**Original estimate: 0.1**
**Retrospective stage-work assessment: 0.1**

- Changes:
  - `src/ForumRewrite/Support/FreshLocalCopy.php`: `isFresh()` leaves out threads whose `board_tags_json` holds the exact tag `internal`. Those are the anchor a key link bootstraps into, and invitations.
  - `tests/Support/SeedOnlyCopy.php` (new): a copy made from `resources/local_seed` the way `./v3 start` makes it, with `linkNewKey()` through `/api/link_identity`. Shared by this cycle's tests.
  - `tests/FreshLocalCopyTest.php`: rows for a bootstrap anchor, an invitation and a lookalike `internals` tag, plus a real key link on a seed-only copy.
  - `docs/concepts/fresh_install_welcome.md`: the "Fresh" line names the exception.
- Verification:
  - `./v3 test FreshLocalCopyTest LocalDevelopmentImportTest` (with the smoke set): 11 run, 11 passed.
  - With the `FreshLocalCopy` change stashed, the two fresh tests fail ("Failed asserting that value is true"), so they cover the bug.
  - Full suite not run, per AGENTS.md.
- Notes:
  - This also fixes item 1: before, publishing any browser key on a fresh copy ended the welcome.
- Estimate details (extended mode only): original scope as in Step 3; unchanged; retrospective matches.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 2 - First-operator rule and server action

**Original estimate: 0.2**
**Retrospective stage-work assessment: 0.2**

- Changes:
  - `src/ForumRewrite/Support/FirstOperator.php` (new):
    - `isOpen()` / `operators()`: the seeds in `records/approval-seeds/`, minus those in `resources/local_seed`. An unreadable seed counts as an operator.
    - `claim()` re-checks under `flock` on `.git/first-operator.lock`, then calls the seed writer.
  - `src/ForumRewrite/Support/FirstOperatorTaken.php` (new): "This copy already has an operator."
  - `src/ForumRewrite/Http/LocalDevelopmentPageController.php`: `become_operator` on `POST /local/`, JSON only.
    - Order of checks: `LocalDevelopmentImport::authorize`, key id format, a profile for the key in this copy, then `FirstOperator::claim` with `seedApprovedIdentity`.
    - Answers 200 `{status: ok, identity_id, root_url}`, 409 `taken`, or 400/403/409/500 with a short error.
  - `src/ForumRewrite/Application.php`: passes `FirstOperator::forProject(...)` to the controller.
  - `tests/FirstOperatorTest.php` (new): the demo key alone is open; a local-trust seed or a garbled seed closes it; the lock is held while seeding; a second claim is refused. Over a real local server: a wrong token or a cross-site request gets 403, a proxied request finds no route, a bad id gets 400, an unknown key gets 409. A good claim gives 200, with the key an operator and approved in the read model at once, and its root page serving 200. The second claim gets 409 `taken`, and a normal server never seeds.
- Verification:
  - `./v3 test FirstOperatorTest LocalDevelopmentImportTest` (with the smoke set): 11 run, 11 passed. Full suite not run.
- Notes:
  - A proxied request (`X-Forwarded-For`) gets 405 rather than 403, because `LocalDevelopmentImport::enabled` turns the local routes off for it; the test asserts refusal, not the code.
  - The token file is made when `/local/` (or the welcome) is first rendered, so the test reads it from the page.
- Estimate details (extended mode only): original scope as in Step 3; unchanged.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 3 - The welcome's first step

**Original estimate: 0.15**
**Retrospective stage-work assessment: 0.15**

- Changes:
  - `src/ForumRewrite/Application.php`: `firstOperatorStep()` gives the welcome `{open, token, operators}` on the loopback dev server only. `renderGettingStarted` loads `openpgp_loader.js`, `browser_signing.js`, `failure_details.js` and `first_operator.js`.
  - `templates/pages/getting_started.php`: a first `<li>`.
    - While open: a "Become the operator" button, a status line, and `<noscript>` naming `./v3 approval seed openpgp:<fingerprint>`.
    - Afterwards: one hidden `<li data-first-operator-done>` per operator, linked to its root approval page. An inline script right after it shows the item only to the browser holding that key (localStorage fingerprint), before paint.
  - `public/assets/first_operator.js` (new): `ForumBrowserSigning.ensureActionIdentity(null, null, {verifyPublishedIdentity: true})`, then `POST /local/ action=become_operator`.
    - Success replaces the item with "You are the operator".
    - Failure shows the server's short message, a Details disclosure (`ForumFailureDetails.show`, with the terminal command), and a Retry button.
    - `taken` removes the button.
  - `tests/FirstOperatorTest.php`: welcome checks.
    - While open: the token, first position, the `<noscript>` line, and the script.
    - After the claim: still fresh, no button, and the done item for the operator's fingerprint.
- Verification:
  - `./v3 test FirstOperatorTest FreshLocalCopyTest LocalDevelopmentImportTest` (with the smoke set): 14 run, 14 passed. Full suite not run.
  - Playwright, clean Chromium profile, `php -S` over a seed-only copy with `V3_DEV_LOG=1`:
    - The click finished in 0.9 s with no dialog or name prompt.
    - The link went to `/approvals/root/openpgp-…/`, which served 200.
    - After a reload, "You are the operator" showed and the button was gone.
    - A second browser profile saw no step.
  - Failure path: with the page's token replaced, the click showed "Refused. Reload this page from this local address and try again." plus Details (`terminal: ./v3 approval seed openpgp:…`, `step`, `status: 403`, `key`) and Retry. A reload then succeeded.
  - `node --check public/assets/first_operator.js`: passed.
- Notes:
  - The button takes the theme's full-width button style. That's a visual question for Ilya's fit check, not changed here.
  - Hashed assets are served from the public-artifact root, so the manual server needs `FORUM_PUBLIC_ARTIFACT_ROOT` set to the project's `public/`.
  - Console noise during the click (`/api/get_profile` 404 before the key is published, `/api/auth_status` 401 as a guest, `/offline/update.sqlite3` 404) is the existing key and offline flow, not this step.
- Estimate details (extended mode only): original scope as in Step 3; unchanged. The feared name prompt didn't occur.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 4 - End-to-end check and concepts

**Original estimate: 0.15**
**Retrospective stage-work assessment: 0.15**

- Changes:
  - `tests/browser/first_operator.mjs` (new): a seed-only copy served by `php -S public/router.php` with `V3_DEV_LOG=1`.
    - Checks: the welcome, the click, the seed record on disk, and the done link to the root page.
    - After a reload: done still shows, the button is gone, and the root page serves 200.
    - A second browser sees no step, and its claim gets 409.
  - `tests/Support/first_operator_browser_fixture.php` (new): makes the copy through `SeedOnlyCopy` and prints the server environment.
  - Concepts:
    - `fresh_install_welcome.md`: a First operator paragraph, the first step in the Scenario, the hidden-item note in Boundary, and sources.
    - `operator_grant.md`: the first operator comes from the welcome as a plain seed.
    - `local_development_import.md`: the guard covers `become_operator`.
- Verification:
  - `node tests/browser/first_operator.mjs`, three runs after `npm install`: passed each time.
  - `./v3 test --smoke FirstOperatorTest FreshLocalCopyTest LocalDevelopmentImportTest`: 544 run, 544 passed. `./v3 test BoardListTest` (covers `/start/`, which shares the template): 22 run, 22 passed. Full suite not run.
  - The local links in `fresh_install_welcome.md` resolve.
  - Final diff review: 13 product, test and concept files against `8dd7781f8`. No new writer, guard or key path; one seed-only fixture shared by the three new tests. No read-model change.
- Notes:
  - Like the other `tests/browser/` scripts, this one isn't run by `./v3 test` (CONTRIBUTING, Browser tests).
- Estimate details (extended mode only): original scope as in Step 3; unchanged.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*

## Stage 5 - Laptop check replay

**Original estimate: 0.05**
**Retrospective stage-work assessment: 0.05**

- Changes: none to code.
- Verification (cloud workspace, not Ilya's laptop):
  - Ran `git clone -b feat/first-root-bootstrap` into a new folder, then `./v3 start 127.0.0.1:8800`. It printed "listening on http://127.0.0.1:8800/ (fresh)", and `/` served the welcome with "Become the operator" first.
  - In clean Chromium: click, then "You are the operator" after a reload. The root approval page shows "Recorded reason: First operator, from the welcome on this machine", seed commit `ef57d6f`.
  - The local repository's own history: `Link signed identity …` → `Seed approval openpgp:de34fc…` → `Create signed thread …`, the last from a thread posted through `/compose/thread` with that key.
  - After that thread, `/` is the board, as on an existing clone.
  - Screenshots (welcome, operator, root page, board, failure) were sent with the handoff, not committed.
- Notes:
  - **Pending:** Ilya's own check of `/` on a fresh clone and on his existing clone, and his comfortable-fit judgment. This replay doesn't replace either. An existing clone isn't fresh, so its `/` should be unchanged; that holds by construction and by the board check above, not by a run on his copy.
  - The new key's account reads "guest" until it is named. Key making's temporary name works as planned.
- Estimate details (extended mode only): original scope as in Step 3; unchanged.

## Stage 6 - Tidied list welcome

**Original estimate: 0.1**
**Retrospective stage-work assessment: 0.15**

- Changes:
  - `public/assets/getting-started.css` (new), loaded for `getting_started.php` through `TemplateRenderer::PAGE_STYLESHEET_PATHS`:
    - Numbered circles from a CSS counter, with a hanging indent so wrapped lines align.
    - The first-operator step filled; a check mark when done.
    - A solid, normal-width button, plus a footer row.
    - Theme variables only.
  - `templates/pages/getting_started.php`:
    - `<ol class="getting-started-steps">`; the status reads "Start here" until clicked.
    - "Go to the board" and the shared "try" links move into a footer in the same card; the "More to try" card goes.
    - "First steps:" is dropped.
  - `public/assets/first_operator.js`: after success, the item becomes `data-first-operator-done`, so it gets the check mark at once.
  - `tests/BoardListTest.php`: the new intro, list class, footer, stylesheet, and no "More to try" card.
  - `docs/concepts/fresh_install_welcome.md`: markup and styles line. `docs/plans/ui_copy_audit_checklist.md`: an over-verbalization data point.
- Verification:
  - `./v3 test --smoke BoardListTest FirstOperatorTest FreshLocalCopyTest LocalDevelopmentImportTest`: 544 run, 544 passed.
  - `node tests/browser/first_operator.mjs`: passed twice.
  - Screenshots over seed-only copies: Plain at 1280 and 390 px, both before and after the click, and after a reload; dark mode; Console; Word 97.
  - The first pass had a wide gap after "Import public content" (flex treated the trailing text as an item). On the phone, wrapped lines slid under the number and "Start here" split across lines. All three are fixed: inline layout, a hanging indent, and an inline-block status.
  - Word 97 keeps its own button style, by design.
- Notes:
  - The "Start here" text is new copy from the chosen mockup. Failure messages replace it, as before.
  - Without the stylesheet the welcome is still a plain ordered list.
- Estimate details (extended mode only): estimate 0.1. Retrospective 0.15: the three layout fixes took an extra screenshot round.

## Enhancement requests

- **Request:** restyle the welcome as the "Tidied list" mockup (design canvas, artboards A and "A — after the click"). / **Disposition and reason:** changed scope; the restyle covers the whole welcome, past Stage 3's first step. Step 3 got a dated Stage 6. / **Approval status:** approved by Ilya, 2026-12-26 ("go ahead and update it", choosing to add it to PR #767). / **Outcome:** Stage 6 below.

## Final verification

- All five stages done, each with its own stage commit (`2dc89aeda`, `15a7d5d7b`, `76da6dad9`, `ee4ab74c0`, and this one). Planning approvals: `26eba538f`, `bb1238107`, `10b79e80c`. Step 2's draft was also committed before approval (`1dd493c64`); disclosed in the debug log.
- Completion Contract:
  - Normal entry, outcome and recovery: passed (Stages 3–5).
  - Second claim refused: passed (Stages 2 and 4).
  - Deployed servers unaffected: passed (Stage 2's normal-server check).
  - Release condition: pending (PR merge, Ilya's laptop check, comfortable-fit judgment).
- Tests:
  - Focused: `./v3 test --smoke FirstOperatorTest FreshLocalCopyTest LocalDevelopmentImportTest` (544 passed) and `BoardListTest` (22 passed).
  - Browser: `node tests/browser/first_operator.mjs`, three passes.
  - Full suite not run, per AGENTS.md. No baseline failures were met.
- Dependencies: `npm install` (`playwright-core`, from `package.json`) only for the browser script. No new runtime dependency.
- Storage: no read-model change, as planned.
- Retrospective cycle scope assessment: 0.7, matching the projection. Stage 1's fix was the only addition beyond Step 2, and it was planned in Step 3. Measured time: unknown. Maintainer comfortable-fit judgment: pending.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
