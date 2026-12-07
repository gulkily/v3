# Rebuild resume review handoff

Cycle: v3/rebuild_resume_review · Mode: one-shot · [Plans index](../README.md)
Debug mode: enabled (project marker)
Planning commit: `acc6c7bdf`
Effort study: railspike-effort · R1 · P2 · [Cycle ledger](../effort_ledger/rebuild_resume_review.md)
Extended estimates: enabled

**Cycle estimate: 0.05**

Status: Review handoff complete. All three findings are open for the coding agent.
Storage changes: none

Request: “can you please describe these on the branch for the coding agent to look over, push it onto the branch”
Authorization: Document the three findings from the preceding review and push the documentation to the existing feature branch.
Branch: Reuse `feat/rebuild-resume` at `8f9204b6b`. PR #576 is open.
Predecessor: [Rebuild resume Step 4](../rebuild_resume/rebuild_resume_step4_implementation_summary.md)
Scope: This handoff, its index entry, its study ledger, and its debug log. Application fixes require separate authorization.
Reuse: Keep the completed Step 4 record intact. Index this follow-up beside it and reuse the review's local probes, test results, and source references.
Concepts touched: Read-model rebuild and task queue, documented as review context. The concept inventory requires no changes.
Feedback: No matching item for these three findings.
Completion: A coding agent can find the handoff on the open branch, reproduce the observed behavior, and see what each regression check should assert.
Verification: Check links and line references, review scope and whitespace, and verify the pushed commit matches the remote branch. Runtime evidence comes from the completed review.
Recovery: Recheck PR and remote state before retrying a rejected push. Preserve concurrent commits.

## Study checkpoints

2026-12-06 UTC, intake and execution entry. Scope v1. R1 projection 0.05 reaffirmed at entry. Codex had already performed the technical review before this documentation request. The projection covers this handoff and push.

*— Codex · 2026-12-06 UTC*

## Findings for the coding agent

### 1. A candidate can go live with the wrong Git HEAD

Priority: High. Reproduced on `feat/rebuild-resume` and on its base. The race also affects candidates resumed from a checkpoint.

Reproduction: In a `RebuildHistoryFixture`, begin a resumable candidate and stop at the first checkpoint. Invoke `ReadModelRebuildTaskHandler` to resume it. In its progress callback, on `Read model: write metadata...`, add and commit a thread-label record. Compare `metadata.repository_head` in the promoted database with Git HEAD and check the new SHA in `commits.sha`. The database reports the new SHA as current and has zero commit rows for it.

Cause: The candidate file name uses the starting HEAD, but the builder reads HEAD again when stamping the completed database. If HEAD moved after indexing, candidate validation and promotion both see the late SHA and accept the earlier data. The existing mid-build write test injects its commit during validation, after the stamp.

Regression check: Inject the commit before the metadata write. Assert that the candidate for the earlier HEAD is rejected and the published result includes the new commit and matches a clean rebuild. Carry the starting HEAD through the build to the existing validation and promotion checks, including the resumed path.

Code: [Candidate naming](../../../src/ForumRewrite/ReadModel/ReadModelCandidateBuilder.php#L71) · [Metadata stamp](../../../src/ForumRewrite/ReadModel/ReadModelBuilder.php#L1626) · [Existing test hook](../../../tests/ReadModelRebuildTaskHandlerTest.php#L144)

### 2. Losing the scratch file strands retries for the same HEAD

Priority: High. Reproduced on `feat/rebuild-resume`.

Reproduction: Interrupt a resumable build at `Read model: index profiles...` so that `index_posts` is committed. Delete the candidate's `.resume` sidecar and retry for the same HEAD. The builder skips `index_posts`, warns that the `posts` key is missing, and throws a `TypeError` from `deriveApprovalState()`. The same candidate remains eligible on subsequent retries.

Cause: The SQLite markers and the scratch entries are stored separately. The restore path accepts a partial set of entries for committed phases. A short `fwrite()` can also be accepted because the append path checks for `false` and does not compare the returned byte count with the entry length.

Regression check: Cover a missing sidecar and a truncated entry for a committed phase. Check that the builder detects the mismatch and starts a fresh candidate under its lock, then compare its result with a clean build. Preserve the existing case where only an uncommitted tail was torn.

Code: [Restore path](../../../src/ForumRewrite/ReadModel/ReadModelBuilder.php#L439) · [Scratch load and append](../../../src/ForumRewrite/ReadModel/ReadModelResumeScratch.php#L29) · [Existing torn-tail test](../../../tests/ReadModelResumeTest.php#L185)

### 3. A late slice can requeue a newer claim

Priority: Medium. Reproduced at the queue-store boundary.

Reproduction: Claim a schema recovery task, let `releaseStalledTask()` release the claim using an advanced clock, then claim the same task again. Call `requeueClaimed()` as the first slice would when it returns `more` or `busy`. The replacement's running task becomes queued and its attempt is deducted.

Cause: The page request passes its claim timestamp when completing or failing the task. The requeue path receives only the task ID and updates any running claim at that ID.

Regression check: Give the original and replacement claims distinct timestamps, then exercise a late requeue from the original slice. Assert the replacement stays running with its claim and attempt count intact and can finish. Enforce the claim match in the requeue update itself.

Code: [Page-slice outcome](../../../src/ForumRewrite/TaskQueue/AutomaticReadModelRebuild.php#L250) · [Requeue update](../../../src/ForumRewrite/TaskQueue/SqliteTaskQueueStore.php#L722)

## Verification and status

Review evidence: All three local probes reproduced. The smoke set plus focused rebuild, queue, Deploy, activity, and schema tests ran 605 tests, with 601 passing. The four signed-post failures reproduced at base `f320c87c7` in `AgentPostingApiTest`, `SingleRequestHttpTest`, and `SignedPostBundleValidatorTest`. The standalone FrontController fallback case passed.
Handoff checks: Relative links and source line references checked. The staged diff and `git diff --check` cover the handoff, index, debug log, and ledger.
Limits: DreamHost/FastCGI recovery and the full suite remain unverified. This documentation update required no runtime rerun. The coding agent still needs to review and fix the three findings.
Publication: Documentation commit prepared on `feat/rebuild-resume` for the open PR #576. Push authorized by the user.

## Study closeout

2026-12-06 UTC. Retrospective assessment 0.05 for the documentation handoff. No scope revision. All three application issues remain open. Maintainer fit judgment pending.

*— Codex · 2026-12-06 UTC*
