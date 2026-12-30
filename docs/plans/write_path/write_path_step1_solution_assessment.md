> **Feature plan:** [Step 1](./write_path_step1_solution_assessment.md) · [Step 2](./write_path_step2_feature_description.md) · [Step 3](./write_path_step3_development_plan.md) · [Step 4](./write_path_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/write_path` ([ledger](../effort_ledger/write_path.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 3.00** (Option A as revised; first 0.40 for Option B item 1)
Status: approved 2026-12-30 UTC ("approved step 1"), Option A as revised
Feedback items: PF-20261111-B07 (Like is slow), PF-20261021-B04 (Slow reply feedback), PF-20261226-B01 (private access confirmation sets off full rebuilds), PF-20261229-B05 (Posting fails with "temporarily unavailable")

# Step 1: Solution Assessment — Write path (accept now, index later)

## Original Query

So in Pollyanna, because of similar database issues, we log everything as a text file "transaction" to a file and then optimistically OK to the user, even though it may not get indexed for a good minute. Do you think a similar pattern could work in v3? Especially for writes, which still seem problematic?

Answers given in the same conversation (2026-12-30):

- Full rebuilds during a write: "we need to aggressively reduce the frequency of this happening". "Never rebuild inside a write would be amazing."
- Batching: "this would be cool, but we don't want to delay the commits too long. We're mainly optimizing and modularizing ETL right now."
- Late refusals: "we should tell the user 'OK' in such a way that it's ok to show a refusal later. Other platforms have mechanisms for this, so we can look at that. (Your post couldn't be posted as is because of xyz, but we saved a copy.)"
- The drain needs a runner: "let us not forget this". "Can we add a test for this to the general code that we can call anytime on DreamHost and also future hosts? I would count on the cron though."
- Side effects move to the drain: "this is ok".
- Unsigned writes: "why their own spool format? Why not use existing? Are they also not just text files?"
- Not yet visible to others: "up to a minute is fine for now".
- Likes first, then signed posts; approvals, key retirement and invitations stay as they are: "this is fine".
- A targeted update for each path that always rebuilds: "this would be amazing".
- Narrowing the updater's catch: "this may be a separate Railspike, please?"
- Counting rebuilds by reason on the cockpit: "this would be amazing".

## Understood Intent

A write is answered as soon as it is safely on disk. Git, the read model and the pages follow within a minute. A write never starts a full rebuild.

## What the code does now (`e791ffe`)

- Every write runs inside one site-wide lock (`LocalWriteService::withTimedWriteLock`) until Git has committed, the read model is updated and pages are invalidated.
- A signed post already writes a text journal first (`SignedPostTransaction`: `manifest.txt` plus the exact files). A guest post is the same kind of record file without the `.asc`. One spool format covers both.
- A write runs a full rebuild in three cases: the read model is not current, the incremental updater throws, or the path always rebuilds (replay refresh, reaction recovery, expansion recovery, key retirement, some name saves).
- The reason goes to `error_log` only (`logRebuildFallback`). Nothing counts it.
- Page requests already hand a rebuild to the task queue (`AutomaticReadModelRebuild`), and `ReadModelCatchUp` can bring a read model up to HEAD without building again. Writes use neither.
- `./v3 cron` installs a one-minute worker. `PushAfterResponse` already does work after the response where `fastcgi_finish_request()` exists; DreamHost's FastCGI may not have it. No command reports what a host allows.

## Problem Statement

A like or a post waits for Git, SQLite and sometimes a full rebuild before the browser gets an answer.

## Concepts touched

- Write path (`Write/LocalWriteService`, `Write/SignedPostTransaction`, `Write/StagedSubmissionStore`).
- Read-model upkeep (`ReadModel/ReadModelCatchUp`, `TaskQueue/AutomaticReadModelRebuild`).
- Task worker and cron (`TaskQueue/TaskQueueCron`, `Push/PushAfterResponse`).
- System status (`Support/OperatorStatusCollector`).

## Option A — Everything in one cycle, as an experiment

**Estimate: 3.00**

Storage changes: none in the read model. New private files: a spool folder and a rebuild log (`Key: value` lines).

Requested by the maintainer on 2026-12-30 as an experiment: can one cycle carry 3.00? One Step 2 and one Step 3. Step 3 keeps Option B's order as its stages:

1. Host check and rebuild count (stage work 0.40).
2. No rebuild inside a write (0.60).
3. Targeted updates for the paths that always rebuild (0.70).
4. Spool for likes (0.80).
5. Spool for signed posts, then guest posts (0.80, 0.50).

Stage estimates are the Option B item estimates, not summed into the 3.00.

Rules for the experiment:

- Each stage is one commit that works alone and gets its own PR, so stages are merged and tried one at a time.
- The spool is behind a feature flag, off by default. The rebuild changes have no flag; they only remove work.
- Stop rule: if a stage takes more than twice its estimate, stop, split the remaining stages into their own cycles, and record it in the ledger.
- The work will span several chats. [`write_path_checklist.md`](../write_path_checklist.md) holds "Resume here".
- Narrowing the updater's catch stays a separate cycle.

- Pro: the five parts share one file (`LocalWriteService`) and one idea; one plan avoids reading the write path five times.
- Pro: the first outcome above 1.0 for the effort study.
- Pro: stopping after any stage leaves the finished stages in production.
- Con: stage 1's counts arrive while later stages are already planned, not before.
- Con: a bad handoff between chats leaves a half-built branch; the per-stage PRs limit this to one stage.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
*— Revised by Claude · 2026-12-30 UTC · Model: claude-fable-5-2 (reshaped as a staged experiment at the maintainer's request; estimate unchanged)*

## Option B — Epic; measure and stop rebuilds first, then the spool

**Estimate: 0.40** (this cycle: item 1)

Storage changes: none in the read model. Item 1 adds one private text log of full rebuilds (`Key: value` lines).

An epic checklist (`docs/plans/write_path_checklist.md`) holds the order. Each item is its own cycle.

1. **Host check and rebuild count** (this cycle, 0.40). `./v3 host check --url=<site>` and a button on System status. It asks the site to answer and then write a marker a few seconds later, and reports: work after the response (yes or no), cron heartbeat age, detached worker (yes or no). Every full rebuild adds a line with its reason and caller; System status shows the count by reason.
2. **No rebuild inside a write** (0.60). If the read model is behind or the updater fails, the write commits, returns, and hands the catch-up to cron.
3. **Targeted updates for the paths that always rebuild** (0.70).
4. **Spool for likes** (0.80). Accept: check the signature, write the journal, answer "accepted". Drain: cron takes all waiting items, one commit, one read-model update. A like refused at drain time goes to Staged with its reason, and the author gets a notice.
5. **Spool for signed posts** (0.80), then **guest posts** (0.50), same format.

Separate cycle, outside the epic order: **narrow the updater's catch** (retry one record, mark only that record stale).

- Pro: item 1 shows which rebuilds happen on zenmemes.com before any are fixed.
- Pro: items 2 and 3 help every write now, and the drain needs them to stay inside one minute.
- Pro: the host check exists before anything depends on after-response work.
- Con: likes get the spool in the fourth cycle.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — Epic; spool for likes first

**Estimate: 0.90** (this cycle: spool for likes, with the host check)

Storage changes: none in the read model. New private spool folder.

Same items as Option B, with item 4 first.

- Pro: PF-20261111-B07 is answered first.
- Con: the drain can still start a full rebuild, hold the lock and miss the minute.
- Con: the largest item goes first, with no counts to check it against.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option A as revised, run as an experiment. It is Option B's work in Option B's order under one plan, with a stop rule that turns it back into Option B if a stage overruns. Cron is the runner the plan counts on. After-response drain is an extra, used only where the host check passes.

First recommendation, kept for the record: Option B.

*— Revised by Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Open questions

1. "Rebuild work first; likes get the spool in the fourth stage."
2. "The host check is a command and a button on System status."
3. "Cron may drain all waiting items in one run, not one task per minute."
4. "An accepted like shows at once on the author's device only."
5. "A late refusal reaches the author as a push notice and an item in Staged."
6. "Refusal text: Not posted: [reason]. Copy saved."
7. "One PR for each stage."
8. "Stop and split when a stage takes more than twice its estimate."

## Effort snapshot

`v3/write_path` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.40** for Option B item 1 (A 3.00, C 0.90; alternatives, not summed; later epic items listed with their own first estimates) · scope v1 from `e791ffe` · reference R1 (hashes not re-verified this session) · measured time unknown.

Revision · 2026-12-30 UTC · rater: Claude (single, exposed) · **3.00** for Option A as revised (scope v2: all five parts in one staged cycle, at the maintainer's request). Changed scope, not new understanding. Original 0.40 for Option B item 1 kept above. Above 1.0 by design; the stop rule is the split discussion. Not yet approved.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
