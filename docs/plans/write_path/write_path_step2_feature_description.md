> **Feature plan:** [Step 1](./write_path_step1_solution_assessment.md) · [Step 2](./write_path_step2_feature_description.md) · [Step 3](./write_path_step3_development_plan.md) · [Step 4](./write_path_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./write_path_debug_log.md))

Status: Step 2 written 2026-12-30 UTC; awaiting approval

Epic record: [Write path checklist](../write_path_checklist.md).

Effort study: `railspike-effort` / `v3/write_path`; [host ledger](../effort_ledger/write_path.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 3.00**

Storage changes: none in the read model. New private files outside the records tree and every export: a spool folder, a rebuild log, and a host-check marker.

Approved direction: Step 1 Option A as revised, a staged experiment (approval commit `e5591fa`).

Feedback items: PF-20261111-B07, PF-20261021-B04, PF-20261226-B01, PF-20261229-B05.

# Step 2: Feature Description — Write path (accept now, index later)

## Problem

A like or a post waits for Git, the read model and sometimes a full rebuild before the browser gets an answer. On zenmemes.com this shows as slow likes, slow replies and "temporarily unavailable".

## User stories

- As a member, I want a like or a post answered at once so that I can keep reading.
- As a member, I want to be told when something I sent was not posted, with the reason and my text kept, so that I can fix it.
- As a reader, I want new posts to appear within a minute.
- As the operator, I want to see how often full rebuilds happen and why, so that I know what to fix next.
- As the operator, I want one check that says what a host allows (work after the response, cron, detached worker), on DreamHost and on any later host.
- As an agent posting through the API, I want "accepted" to be a clear answer that is different from "published".

## Core requirements

- **Nothing accepted is lost.** An accepted write is on disk as exact text files before the answer goes out. A crash at any later point finishes or reports it.
- **A write never starts a full rebuild.** When the read model is behind or an update fails, the write still completes and the catch-up runs apart from it.
- **One minute.** With cron running, an accepted write is committed, indexed and visible to others within a minute.
- **A late refusal is honest.** The author is told "Not posted: [reason]. Copy saved.", the copy is in Staged, and nobody else ever saw the post.
- **Cron is enough.** Everything works with cron alone. A host that fails the check loses speed only.
- **Same records.** The files that reach Git are the same bytes as today. Old clients and the existing API answers keep working.

## Delivery scope

Work type: application change, in five stages (see the checklist). Each stage has its own PR and works alone. The spool is behind a feature flag, off by default. Approvals, key retirement and invitations stay synchronous. Narrowing the updater's catch is a separate cycle.

## Completion boundary

- Normal entry: a member taps Like or sends a post on zenmemes.com; an agent posts with `quill.py`.
- Outcome: the answer arrives without waiting for Git or the read model; others see the write within a minute; System status shows rebuild counts by reason and the host check result.
- Recovery: a refused write appears in Staged with its reason; a stopped drain is picked up by the next cron run; turning the flag off returns likes and posts to today's path with nothing left in the spool.
- Release: each stage is merged and tried on zenmemes.com before the next PR is opened. The stop rule ends the cycle early if a stage takes more than twice its estimate.

## Known user and environment

Ilya on zenmemes.com: DreamHost, PHP as FastCGI, deploys by "Deploy now", iPhone as the main device.

- Ordinary entry: Tools → System status on the phone, and `./v3 host check` over SSH.
- Condition to handle: the host may not allow work after the response, and cron may not be installed or may have stopped.
- Next action unaided: System status names what is missing and links to the cron line on the Deploy page.
- Evidence: the host check result and a like timed on zenmemes.com itself. A pass on the local server does not count.

## Risks

- **Cron is not running on production.** Impact: accepted writes wait. Earliest validation: stage 1's host check on zenmemes.com. Mitigation: stage 4 does not ship until the check shows a fresh cron run; the flag stays off otherwise.
- **A late refusal after "accepted".** Impact: a member believes a post is public when it is not. Earliest validation: stage 4 with likes, where refusals are rare and cheap. Mitigation: the author's device shows the item as pending until the drain confirms it.
- **The catch-up cannot map a change and builds again.** Impact: the minute is missed. Earliest validation: stage 1's count by reason. Mitigation: stages 2 and 3 are ordered by those counts.
- **One cycle at 3.00 across several chats.** Impact: a half-built stage. Mitigation: one PR per stage, the checklist's "Resume here", and the stop rule.

## Shared component inventory

Read at `c5913f1`. Reuse unless noted.

- `Write/SignedPostTransaction` — the text journal (`manifest.txt` plus files). Extend into the spool format; no second format.
- `Write/StagedSubmissionStore` and `Http/StagedPageController` — where a refused write goes and where the author sees it. Reuse.
- `ReadModel/ReadModelCatchUp` and `TaskQueue/AutomaticReadModelRebuild` — catch-up without a write waiting. Reuse from the write path.
- `TaskQueue/TaskQueueWorker`, `TaskQueueCron`, `DetachedTaskQueueLauncher` — the runner. Add a drain task; no second worker.
- `Push/PushAfterResponse` — the existing after-response pattern. Generalize for the drain.
- `Push/PushNotices` — tells the author about a late refusal. Reuse.
- `Support/OperatorStatusCollector` and the System status page — show the count and the host check. Extend.
- `Support/FeatureFlags/FeatureFlagRegistry` — the spool flag.
- Outbox and the "Sending…" state in the browser — the pending display. Reuse.
- New: `./v3 host check`. No existing command reports what a host allows; the parked `php83_host_verification` plan covers PHP versions only.

## Simple user flow

1. A member taps Like.
2. The server checks the signature, saves the like as text files and answers "accepted".
3. The member's device shows the like at once.
4. Within a minute cron commits all waiting items, updates the read model and refreshes the pages.
5. If the like cannot be applied, the member gets a notice and finds the copy in Staged.

## Success criteria

- On zenmemes.com with the flag on, a like is answered without a Git or read-model step in its timings.
- Another browser sees the like within a minute.
- Over a week of normal use, System status shows zero full rebuilds started by a write.
- A forced refusal produces the notice and a Staged item, and no public trace.
- `./v3 host check` gives a clear result on zenmemes.com and on the local server.

## Carried from Step 1

Step 1's open questions were approved as written: rebuild work before the spool; the host check is a command and a button; cron drains all waiting items in one run; an accepted like shows at once on the author's device only; a late refusal is a push notice and a Staged item; one PR per stage; the stop rule at twice the estimate.

## Effort snapshot

`v3/write_path` · Step 2 handoff · 2026-12-30 UTC · rater: Claude (single, exposed) · **3.00** reaffirmed · scope v2 from `e791ffe` · reference R1 (hashes not re-verified this session) · measured time unknown.

## Enhancement Requests

None.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
