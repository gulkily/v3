# Composer formatting label

Cycle: v3/compose_formatted_text
Mode: one-shot
Record index: [Feature plans](../README.md)
Storage changes: none
Debug mode: enabled by the project marker ([log](compose_formatted_text_debug_log.md))
Effort study: railspike-effort, R1/P2, [cycle ledger](../effort_ledger/compose_formatted_text.md)
Extended estimates: enabled

**Cycle estimate: 0.05**

Status: implemented locally, awaiting review and deployment
Starting revision: f320c87c7
Branch: fix/compose-formatted-text
Planning commit: 6b5cc31d0

Feedback: [PF-20261111-F06](../../feedback/items/PF-20261111-F06.txt)
Original request: Call the Markdown switch “Formatted” or “Formatted text” for people unfamiliar with Markdown.
Authorization: “please go ahead”, following the recommendation to rename both composer labels, 2026-12-06. Scope ends at an open pull request.

Reuse and scope: Rename the switch in the shared composer partial and use the same wording in the existing Options summary script. Preserve the existing help link, native disclosure, form field and values, and formatting behavior. Update current copy assertions, concept descriptions, and the UI copy audit.

Concepts touched: [Shared composer](../../concepts/shared_composer.md) and [post body formatting](../../concepts/post_body_formatting.md). Update the control name where it describes the UI.

Completion and recovery: In New post and inline board/thread composers, open Options and find “Formatted text”. When checked, the collapsed Options summary uses the same name and posting still honors the selected format. Verify unchecked and checked states, the help link, and the unsigned form path. A copy regression can be reverted with the implementation commit.

Risk and checks: The longer wording could crowd the switch or Post action on narrow screens. Check the existing browser disclosure and composer layout harnesses at phone and desktop widths, and the smoke set plus the affected unsigned form test. No dependency or deployment changes.

## Study history

- 2026-12-06 UTC, intake and execution entry, scope v1. Projected whole cycle 0.05, R1/P2, one exposed Codex rater. Intake follows source inspection during backlog selection. Estimate reflects two label changes and the shared UI verification. The backlog rating is independent.

- 2026-12-06 UTC, closeout. Retrospective scope assessment 0.05. One implementation unit delivered as scoped after planning commit 6b5cc31d0. No scope revisions or split. Active work time unknown. Maintainer fit judgment pending.

## Outcome

The switch and collapsed Options summary read “Formatted text”. Formatting help stays beside the switch. The existing plain and Markdown submissions still write their respective body formats.

## Verification

- `./v3 test --smoke WriteApiSmokeTest::testComposersOfferTheMarkdownBoxAndTheUnsignedFormPathHonoursIt`. The focused check passed on the New post, board and thread views, including both unsigned submission formats. Serial result: 502 of 506 passed. The four posting and validation failures also failed on the unchanged starting revision (the two AgentPostingApiTest methods, SingleRequestHttpTest::testUnicodeRoundTripAndSymbolRejection, and SignedPostBundleValidatorTest::testStrictSubsetAndExactBytes). An initial four-worker run also reported nine read-model failures in BoardSearchTest and ActivityProjectionTest that passed on the serial rerun.
- `node tests/browser/compose_layout_stability.mjs --phone-fit-only`. Passed in Chromium across 13 themes and three viewport sizes. Checked the switch label and default state, help link, expanded overflow, checked summary and Post placement.
- `node tests/browser/compose_disclosure.mjs`, PHP and JavaScript syntax checks, `./v3 feedback check`, and `git diff --check` passed. Feedback check reported zero problems. The backlog index was regenerated.
- The full suite was not run. Physical devices and production were not checked.

Final review: changed only the two UI strings, existing assertions, and cycle, concept and feedback records. No migration or dependency changes.

Implementation commit: pending creation. Merge and deployment remain pending.

*Codex, 2026-12-06 UTC.*
