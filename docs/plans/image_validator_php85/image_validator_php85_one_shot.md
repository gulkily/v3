# Image validator stops calling imagedestroy

Cycle: `v3/image_validator_php85`; Mode: one-shot; Record: this file · [plans index](../README.md) · sibling cycles in the [full suite baseline](../full_suite_baseline_20261202.md) run
Debug mode: enabled (project marker `.railspike_debug_on` present; no explicit request)
Effort study: `railspike-effort` / `v3/image_validator_php85`; [cycle ledger](../effort_ledger/image_validator_php85.md). Standing P2 enrollment.
Extended estimates: disabled

**Cycle estimate: 0.03**

Status: complete on `fix/full_suite_baseline`; not pushed or merged. Next permitted action: maintainer review.

## Original request

"please clone the v3 repo, run all the tests, identify tests which fail, use one railspike one-shot process per test to fix broken tests, one commit per test" (Ilya, 2026-12-02)

This cycle covers one root cause from that run. The failing tests it fixes:

- `ImageUploadValidatorTest::testDecodedContentsAndLimits`
- `QuillClientTest::testImageAttachmentNeedsApprovalThenPublishesTheSignedBytes`
- `WriteApiSmokeTest::testImageSignedPublicationRejectsTamperingAndRetriesSafely`

## Authorization

The request authorizes one bounded one-shot per broken test, committed. In scope: the change that makes these tests pass for the right reason, this record, its debug log, ledger file, index entry and a note on `PF-20261104-O08`. Excluded: push, PR, merge, and failures caused only by the agent's sandbox (listed in the [run summary](../full_suite_baseline_20261202.md)).

Commit count: the user asked for one commit per test. That explicit instruction replaces one-shot's separate planning commit, so plan and fix land in one commit. Where one change fixes several tests, they share the cycle and the commit; splitting a single change into per-test commits would invent stages.

## Diagnosis

`ImageUploadValidator` decodes the upload inside a `set_error_handler()` that turns any warning into "Image is damaged or cannot be decoded." PHP 8.5 deprecates `imagedestroy()` ("has no effect since PHP 8.0"), so the deprecation notice from the cleanup call after a successful decode was reported as a damaged image and every valid upload was rejected.

## Outcome and work type

`imagedestroy($decoded)` is removed from the validator; the GD object is freed when it goes out of scope, as it has been since PHP 8.0 (README requires 8.1+). The four `imagedestroy()` calls in test fixtures (ImageUploadValidatorTest, ImageContentTest, WriteApiSmokeTest) are removed too, so the tests emit no deprecation notices.

## Approach and risks

- None for PHP 8.1+: `imagedestroy()` has been a no-op since 8.0.

## Reuse decisions

No new code; only removes no-op calls.

## Completion conditions

The listed tests pass under `./v3 test`, the smoke set still passes, and the change matches the project's current, intended behavior rather than weakening the assertion. Feedback: `PF-20261104-O08` (clean test baseline) gets a dated note; it stays open until the whole suite is clean. Concepts touched: none.

Verification and recovery plan: run the listed tests and the smoke set (`./v3 test --smoke ...`). The full suite was run once before this work to find the failures; it is not rerun per cycle. Recovery: revert this commit.

Starting revision and branch: `ac0b76e7c` (`main`), `fix/full_suite_baseline`. Planning commit: none, by the user's one-commit-per-test instruction (see Authorization).

## Files changed

- `src/ForumRewrite/Images/ImageUploadValidator.php`
- `tests/ImageUploadValidatorTest.php`
- `tests/ImageContentTest.php`
- `tests/WriteApiSmokeTest.php`

## Verification

- Before: the three tests fail on PHP 8.5.4 with "Image is damaged or cannot be decoded." **Reproduced baseline failure.**
- After: `./v3 test --smoke ImageUploadValidatorTest ImageContentTest QuillClientTest WriteApiSmokeTest`: 751 run, 751 passed. **Passed.**
- Full suite not rerun.

## Study history

- 2026-12-02 UTC, intake and entry: **0.03**, written after diagnosing the failure (not prospective). Single exposed rater, Perplexity Computer (Claude Opus 5.5). R1 not reverified this session.
- 2026-12-02 UTC, closeout: retrospective **0.03**. Maintainer judgment pending.

## Outcome

Valid image uploads are accepted on PHP 8.5.

Commit/merge/publication status: committed on `fix/full_suite_baseline` together with this record (a record cannot name the hash of the commit that first contains it; see `git log -- docs/plans/image_validator_php85`); not pushed.

*— Perplexity Computer · 2026-12-02 UTC · Model: Claude Opus 5.5*
