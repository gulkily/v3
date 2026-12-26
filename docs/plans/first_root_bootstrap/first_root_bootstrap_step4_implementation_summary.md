> **Feature plan:** [Step 1](./first_root_bootstrap_step1_solution_assessment.md) · [Step 2](./first_root_bootstrap_step2_feature_description.md) · [Step 3](./first_root_bootstrap_step3_development_plan.md) · [Step 4](./first_root_bootstrap_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./first_root_bootstrap_debug_log.md)

Effort study: `railspike-effort` / `v3/first_root_bootstrap`; host ledger [first_root_bootstrap.md](../effort_ledger/first_root_bootstrap.md). Standing P2 enrollment.
Extended estimates: enabled

**Cycle estimate: 0.7**

Status: Step 4 in progress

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
