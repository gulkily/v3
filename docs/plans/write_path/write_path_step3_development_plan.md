> **Feature plan:** [Step 1](./write_path_step1_solution_assessment.md) · [Step 2](./write_path_step2_feature_description.md) · [Step 3](./write_path_step3_development_plan.md) · [Step 4](./write_path_step4_implementation_summary.md)

# Step 3: Development Plan — Write path (accept now, index later)

Cycle: `v3/write_path`; Mode: staged, run as an experiment above 1.0.
Debug mode: enabled — [debug log](./write_path_debug_log.md)
Effort study: `railspike-effort` / `v3/write_path`; host ledger [write_path.md](../effort_ledger/write_path.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 3.00**
Storage changes: none in the read model. New private files outside the records tree and every export: a spool folder and a host-check result file. The rebuild log already exists (see the correction below), so no new log file.
Feedback: PF-20261111-B07, PF-20261021-B04, PF-20261226-B01, PF-20261229-B05
Epic record: [Write path checklist](../write_path_checklist.md)
Status: approved 2026-12-30 UTC ("approved step 3"). Open questions 1, 2 and 5 approved as written; 3 pinned, not decided; 4 agreed.

Approved scope: [Step 2](./write_path_step2_feature_description.md) (maintainer, 2026-12-30: "approved step 2"; approval commit `5b24dee`).

## Completion Contract

- **Normal entry:** a member taps Like or sends a post on zenmemes.com; an agent posts with `quill.py`; the operator opens Tools → System status or runs `./v3 host check`.
- **End-to-end outcome:** with the flag on, the answer does not wait for Git or the read model; others see the write within a minute; no write starts a full rebuild; System status shows rebuilds by reason and what the host allows.
- **Recovery:** a refused write is in Staged with its reason; a stopped drain is picked up by the next cron run; flag off returns to today's path once the spool is empty.
- **External check:** after each PR is deployed, the maintainer tries it on zenmemes.com from his iPhone. A pass on the local server does not count.
- **Release condition:** five PRs, each merged and tried before the next is opened. PRs 4 and 5 need a fresh cron run shown by the host check on zenmemes.com.
- **Stop rule:** a PR that takes more than twice its estimate ends the cycle; the remaining stages become their own cycles in the checklist.

## PRs and stages

| PR | Stages | Estimate | Branch |
| --- | --- | --- | --- |
| 1 | 1, 2 | 0.40 | `feat/write-path-1-host-check` |
| 2 | 3 | 0.60 | `feat/write-path-2-no-rebuild` |
| 3 | 4 | 0.70 | `feat/write-path-3-targeted` |
| 4 | 5, 6 | 0.80 | `feat/write-path-4-like-spool` |
| 5 | 7, 8 | 1.30 | `feat/write-path-5-post-spool` |

## Checked before planning

- **Correction to Steps 1 and 2: a rebuild log exists.** `ReadModel/RebuildLog` writes `read_model_rebuilds.txt` for every full build, and `Cockpit/RebuildCheck` lights caution for 24 hours after one that daily use caused (`write_refresh`). What is missing is which write fell back and why (that goes to `error_log` only), and a count by reason. Stage 2 is smaller than Step 1 said.
- **202 is already in use.** `/api/` answers 202 with `status: staged` for a signed post that broke a rule. "Accepted" needs its own status word.
- **Many paths rebuild.** Eighteen functions in `LocalWriteService` can reach a full rebuild, including retraction, tagsets, feature flags, the attribution cutoff, invitations and key updates.
- **Catch-up has known gaps.** `ReadModelCatchUp` builds again for a removed like or label, an identity or public key change, an approval receipt, and a post moved onto an account.
- **Cron runs one task a minute** (`--limit=1`). A drain behind a long task would miss the minute.
- **Tests were not run.** Stage 1 starts with the smoke set on `main`.

## Key Risks

- **High risk: a retraction that waits.** Impact: a retracted post stays visible until the worker runs. Early validation: Stage 3 reads `docs/plans/retraction_simplification_handoff.md` first. Mitigation: a retraction whose targeted update fails keeps its in-write rebuild until Stage 4 gives it a targeted path; this is the one named exception, and it is counted.
- **High risk: accepted, then lost.** Impact: a write the member believes was sent disappears. Early validation: Stage 5 crash tests at each step of the drain. Mitigation: a spool item is deleted only after its commit is in `HEAD`; recovery reuses `SignedPostTransaction::recover()`.
- **High risk: cron is off on production.** Impact: accepted writes wait. Early validation: Stage 1 on zenmemes.com. Mitigation: the flag stays off until the check passes; with the flag on and no worker seen for two minutes, accept falls back to today's path.
- **Old clients read "accepted" as an error or as "staged".** Early validation: Stage 7 runs the released `quill.py` against the new answer. Mitigation: keep every field the old answer had except the commit.

## Stage 1

**Estimate: 0.25**

- Goal: one check says what this host allows.
- Dependencies: Approved Step 3; smoke set passes on `main`.
- Expected changes:
  - New `Host/HostCheck::run(string $url): HostCheckResult`. It asks `<url>/api/host_check`, which answers at once and then writes a marker a few seconds later. It reports: work after the response (yes or no, and by which method), cron last run, detached worker (yes or no).
  - The result is saved as a private `Key: value` file with a time.
  - `./v3 host check --url=<site>` prints it. System status shows it, with a button to run it again.
- Verification approach: `HostCheckTest` with a stand-in finish function for each outcome; the local server by hand. On zenmemes.com after deploy: the maintainer's check.
- Estimate details: driver: the request has to go through the real web server; uncertainty: what DreamHost allows.
- Risks or open questions:
  - Impact: the check itself hangs on a host that blocks loopback requests.
  - Early warning / validation: a timeout that names the step.
  - Mitigation: the button runs the check from the browser's request instead.
- Canonical components/API contracts touched: `Push/PushAfterResponse` (its finish logic moves to a shared helper), `Cockpit/WorkerCheck`, `Support/OperatorStatusCollector`, the System status page; new `/api/host_check`.

## Stage 2

**Estimate: 0.15**

- Goal: every full rebuild a write causes says which write and why, and System status counts them.
- Dependencies: Stage 1 (same PR).
- Expected changes:
  - `LocalWriteService::logRebuildFallback()` writes to `RebuildLog` (update kind, reason) instead of `error_log` only.
  - `RebuildLog::countsByReason(int $since): array`.
  - System status lists counts by reason for 7 days under the existing rebuild module.
- Verification approach: `RebuildLogTest` for the new entry and counts; a forced fallback in `LocalWriteServiceTest` shows in the log.
- Estimate details: driver: small; uncertainty: low.
- Risks or open questions: none material.
- Canonical components/API contracts touched: `ReadModel/RebuildLog`, `Cockpit/RebuildCheck`, extended.

## Stage 3

**Estimate: 0.60**

- Goal: a write never runs a full rebuild.
- Dependencies: PR 1 merged; one day of counts from zenmemes.com if available.
- Expected changes:
  - In the `synchronize*DerivedState` functions, "read model not current" and "updater threw" no longer call `refreshDerivedStateAfterCommit()`. The write returns with `read_model_update: pending`, sets the stale marker with the reason, and hands the work to `AutomaticReadModelRebuild`.
  - The worker tries `ReadModelCatchUp` first and builds again only when catch-up cannot map the change.
  - Settings writes (tagsets, feature flags, attribution cutoff) use the same hand-off.
  - Named exception: a retraction (see Key Risks).
- Verification approach: `LocalWriteServiceTest`: for each fallback cause, the write returns with no `read_model_rebuild*` timing and a queued task; pages keep serving the readable read model. Browser smoke: reply while the read model is behind.
- Estimate details: driver: eighteen call sites with different recovery text; uncertainty: tests that expect the rebuild.
- Risks or open questions:
  - Impact: the author does not see the new post on the thread page until the worker runs.
  - Early warning / validation: the browser smoke above.
  - Mitigation: the device already shows its own post from the Outbox; the page says nothing new.
- Canonical components/API contracts touched: `TaskQueue/AutomaticReadModelRebuild`, `ReadModel/ReadModelCatchUp`, `ReadModel/StaleMarker`; the write API gains `read_model_update: pending`.

## Stage 4

**Estimate: 0.70**

- Goal: the paths that always rebuild update only what they changed.
- Dependencies: PR 2 merged; Stage 2 counts decide the order.
- Expected changes: a targeted update for each of these, most frequent first:
  - a replayed signed post and a replayed compose attempt;
  - reaction recovery and expansion recovery;
  - a removed like or label (also closes that catch-up gap);
  - a private access confirmation (PF-20261226-B01);
  - a retraction's fallback, which ends the Stage 3 exception;
  - key retirement and public key update, if the counts show them.
- Each one goes through `IncrementalReadModelUpdater`; no second copy of a rule.
- Verification approach: for each path, a test builds the read model both ways (targeted, full) and compares them with `tests/Support/ReadModelSnapshot`.
- Estimate details: driver: number of paths; uncertainty: retraction rules.
- Risks or open questions:
  - Impact: a targeted update that differs from a rebuild.
  - Early warning / validation: the comparison tests.
  - Mitigation: a path that cannot match stays on the Stage 3 hand-off and is listed in the summary.
- Canonical components/API contracts touched: `ReadModel/IncrementalReadModelUpdater`, `ReadModel/ReadModelCatchUp`, extended.

## Stage 5

**Estimate: 0.50**

- Goal: a signed like is answered when it is on disk; cron commits it.
- Dependencies: PR 3 merged; host check on zenmemes.com shows a fresh cron run.
- Expected changes:
  - Feature flag `write_spool`, off by default.
  - New `Write/WriteSpool`: `accept(array $files, string $kind): string`, `waiting(): array`, `done(string $id): void`. One folder per item, same layout as the signed-post journal (`manifest.txt` plus the exact files).
  - `applySignedReaction()` with the flag on: check the signature and that the target exists, write the item, answer `status: accepted`. No site-wide lock.
  - New task `DRAIN_WRITES`: under the write lock, apply all waiting items, one Git commit, one read-model pass, one invalidation pass. The worker runs it before other tasks. At most one is queued.
  - Where the host check passed, the accept request also drains after its response.
- Verification approach: `WriteSpoolTest`; `LocalWriteServiceTest` for accept and drain; a kill at each drain step, then recovery; ten likes become one commit. Timings show no `commit` phase in the accept answer.
- Estimate details: driver: crash recovery; uncertainty: worker ordering.
- Risks or open questions:
  - Impact: two drains at once.
  - Early warning / validation: a test with two workers.
  - Mitigation: the drain holds the existing write lock.
- Canonical components/API contracts touched: `Write/SignedPostTransaction` (format reused), `TaskQueue/TaskQueueWorker`, `SqliteTaskQueueStore`, `FeatureFlagRegistry`; the reaction API gains `status: accepted`.

## Stage 6

**Estimate: 0.30**

- Goal: the member sees an accepted like at once and is told if it was refused later.
- Dependencies: Stage 5 (same PR); the refusal text settled (open question 3).
- Expected changes:
  - `public/assets/outbox_sender.js` treats `accepted` as sent.
  - A like refused at drain time (target removed, author's key retired) moves to `StagedSubmissionStore` with its reason, and `PushNotices` tells the author.
  - The like is taken back on the author's device at its next sync.
  - Text: pinned, to refine before this stage starts (open question 3). Working text: "Not posted: [reason]. Copy saved."
- Verification approach: browser test: like, see it at once, see it in a second browser after a drain. Forced refusal: notice, Staged item, no public trace.
- Estimate details: driver: client state; uncertainty: how the device learns of a refusal without a push subscription.
- Risks or open questions:
  - Impact: the device keeps showing a refused like.
  - Early warning / validation: the forced-refusal browser test without push.
  - Mitigation: the device's next list sync is the source of truth.
- Canonical components/API contracts touched: `Write/StagedSubmissionStore` (holds reactions too), `Http/StagedPageController`, `Push/PushNotices`, Outbox.

## Stage 7

**Estimate: 0.80**

- Goal: a signed post or reply goes through the spool.
- Dependencies: PR 4 merged and tried for likes.
- Expected changes:
  - `createSignedPost()` with the flag on: rule and signature checks as now (a rule failure is still `staged` at once), then spool and answer `status: accepted` with every field of today's answer except the commit.
  - The drain runs the state checks (reply target, post ID, removal) and commits.
  - Push notices, Fastmod, agent replies, the high-traffic refresh and the offline snapshot run from the drain.
  - `quill.py` prints "accepted" and can ask for the result; `llms.txt` documents the status.
  - Posts with an image or audio stay on today's path.
- Verification approach: `LocalWriteServiceTest` and API tests; the released `quill.py` against the new answer; browser: post, see it on the device, see it elsewhere after a drain; a forced late refusal.
- Estimate details: driver: side effects that assumed a commit; uncertainty: old clients.
- Risks or open questions:
  - Impact: an agent reads `accepted` as failure and sends again.
  - Early warning / validation: the old-client test.
  - Mitigation: a resend of the same bytes is answered `accepted` again, never a second post.
- Canonical components/API contracts touched: `Http/WritePostAndIdentityApiController`, `Host/HighTrafficSafety`, `Push/PushAfterResponse`, `public/quill.py`, `LlmsTxtRenderer`.

## Stage 8

**Estimate: 0.50**

- Goal: guest posts, the browser's prepare-and-finalize posts, and unsigned likes use the same spool.
- Dependencies: Stage 7 (same PR).
- Expected changes:
  - The server builds the record (ID, time) at accept and spools the same files it writes today.
  - Compose-attempt IDs keep a resend from making a second post.
  - `docs/reference/` gets a page on the write path: accept, drain, late refusal, the flag, the host check.
  - Feedback items are updated; the checklist is closed.
- Verification approach: tests as in Stage 7 for each route; browser: a guest post with JavaScript off still gets a page that says it was accepted.
- Estimate details: driver: three routes; uncertainty: the no-JavaScript answer page.
- Risks or open questions:
  - Impact: a guest has no device copy and no notice for a late refusal.
  - Early warning / validation: the forced-refusal test as a guest.
  - Mitigation: the accepted page links to a status address for that post.
- Canonical components/API contracts touched: `Write/LocalWriteService` (`createReply`, `createThread`, `createPreparedPost`, `applyPostTag`, `applyThreadTag`), compose pages.

## Open questions

1. "A retraction whose targeted update fails may still rebuild inside the write until Stage 4."
2. "With the flag on and no worker seen for two minutes, a write uses today's path."
3. "A refused like says: Not posted: [reason]. Copy saved." — **Pinned** by the maintainer, 2026-12-30: "we need to refine it". Not decided. Stage 6 does not start until this text is settled.
4. "Posts with an image or audio stay on today's path in this cycle." — Agreed by the maintainer, 2026-12-30: "this is fine, pin it for later". Moving them to the spool is pinned in the checklist as later work, outside this cycle.
5. "You turn the flag on for zenmemes.com yourself after PR 4."

## Effort snapshot

`v3/write_path` · Step 3 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **3.00** reaffirmed, scope v2. Stage work: S1 0.25, S2 0.15, S3 0.60, S4 0.70, S5 0.50, S6 0.30, S7 0.80, S8 0.50; independent annotations, not summed into the cycle estimate. Stage 2 is below Step 1's share because the rebuild log exists. Eight stages, each above the one-hour guide: accepted as part of the experiment. Reference R1 (hashes not re-verified this session). Measured time unknown.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
*— Revised by Claude · 2026-12-30 UTC · Model: claude-fable-5-2 (open question 3 pinned at the maintainer's request; no scope or estimate change)*
*— Revised by Claude · 2026-12-30 UTC · Model: claude-fable-5-2 (open question 4 agreed and pinned for later; no scope or estimate change)*
