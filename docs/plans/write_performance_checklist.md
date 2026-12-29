# Faster posts, votes and replies

## Resume here

Next: **1. `write_baseline`**, one-shot, ready for intake. Ilya authorized starting the baseline on 2026-12-29 UTC. Proposed branch `perf/write-baseline` from freshly fetched `origin/main`. No child branch yet.

Last session: 2026-12-29 UTC. Ilya requested this [checklist](write_performance_epic/write_performance_epic_one_shot.md). Approver: Ilya, no delegation. Items 2–6 remain unapproved. The existing permission covers read-only access to ZenMemes logs and aggregate reporting. No live submissions, configuration changes or deployment.

Goal: On ZenMemes, tap Post, Reply or Vote, get a timely answer and see the saved result exactly once after reload. Keep the draft or pending action recoverable if confirmation fails.

## Items

- [ ] **1. `write_baseline` (one-shot)** — Find where each action waits. Run the comparison below before changing behavior. Reuse [page timing](page_timing/page_timing_one_shot.md) and the [action timing work](production_slow_actions_slice1_instrumentation_plan_v1.md). Record gaps and agree on per-action targets with Ilya.
  - [ ] Separate time opening the composer, preparing identity, signing, preparing the post, saving it and fetching the final view. Record first visible feedback separately.
  - [ ] Capture available Server-Timing values for **each** request, including lock wait, lock hold, Git, read model, invalidation and thread refresh. Some steps overlap. Leave missing values unknown.
  - [ ] Compare busy and quiet periods. Report worker failures per request, lock timeouts, HTTP errors and successful writes. Keep only aggregate results.
- [ ] **2. `docs_traffic_relief` (staged)** — Keep capacity available for writes under heavy reading traffic. Use item 1 and the [high-traffic coverage checklist](high_traffic_coverage/high_traffic_coverage_checklist.md).
  - [ ] Trace a cold Docs visit and a repeat visit. Count scripts, bytes, Apache hits and PHP requests. Compare Forte and board traffic before attributing load to Docs.
  - [ ] Check [asset serving](asset_bypass/asset_bypass_step4_implementation_summary.md) first. If assets reach PHP unnecessarily, restore direct serving where safe. If pages request unused signing or upload scripts, narrow those loads. Choose the measured cause.
  - [ ] Replay comparable load in isolation. Verify fewer PHP requests or worker failures, successful submissions, working deep links and intact access controls. Restore prior routing if cache coverage or permissions regress.
  - Optional alternative: [Auth CAPTCHA Step 1](https://github.com/gulkily/v3/blob/31a42f24d23e00a1b99ffbf76b577f9e7e00db2e/docs/plans/auth_captcha_step1_solution_assessment.md) awaits approval separately. Check that Basic Auth preserves Apache hits before considering it. Item 2 can proceed without it.
- [ ] **3. `scoped_thread_votes` (one-shot)** — Keep unrelated threads out of the vote lock. Can proceed alongside item 2 after the baseline. Follow the [post reaction precedent](scoped_post_reaction_update/scoped_post_reaction_update_one_shot.md).
  - [ ] Check duplicate detection, label ownership, viewer tags, signature rows and activity attribution. Check existing [thread_label_files](../../src/ForumRewrite/ReadModel/ThreadLabelFileIndex.php) plus newly written paths before proposing storage. Preserve legacy records and verified scores.
  - [ ] Repeat the 0/250/1,000 unrelated-label comparison. Show that read counts no longer grow with unrelated labels. Compare scores, counts, signatures and activity with a full rebuild on equivalent fixtures.
  - [ ] Overlap a vote with a reply, then replay a duplicate vote. Confirm one of each, no lost draft and no busy timeout under the matched workload. Cover thread Likes, reply Likes and QDB votes.
- [ ] **4. `post_confirmation_time` (staged)** — Recheck new posts and replies after items 2 and 3. Improve the largest remaining measured delay. Start with [slow reply feedback](../feedback/items/PF-20261021-B04.txt) and [single-request posting](single_request_posting/single_request_posting_step4_implementation_summary.md).
  - [ ] Compare plain text, a post that adds thread labels and [a post with an image](../feedback/items/PF-20261111-B32.txt). Separate preparation from finalization, lock time from work after release, and server acceptance from the browser fetching the updated thread.
  - [ ] Check the existing signed endpoint’s compatibility before considering fewer round trips. Preserve signature checks, attachments, exact retries and visibility after reload. Record whether [Forte’s pause](../feedback/items/PF-20261212-B08.txt) persists independently.

**First usable release (MVP) — items 1–4.** Accept when the measured write targets and recovery checks pass on the affected site. If an earlier change resolves a later symptom, record the evidence and ask Ilya to retire that item.

- [ ] **5. `immediate_vote_feedback` (staged candidate)** — Revisit [instant score changes](../feedback/items/PF-20261226-F15.txt) and [slow Likes](../feedback/items/PF-20261111-B07.txt). Check first tap, pending state, refusal, correction and Outbox retry on threads and replies.
- [ ] **6. `optimistic_post_feedback` (staged candidate)** — Revisit [optimistic posting](../feedback/items/PF-20261104-F71.txt). Keep a pending post distinguishable from a confirmed one. Verify draft recovery, navigation away and back, and one final card after retry.

## Comparison and recovery

Use the board’s New post, a thread’s Reply and the vote controls on a thread and a reply. Check desktop and Ilya’s phone with a fresh and a returning browser. Separate established identities from first use. Include keyless flows where supported.

Record revision, device, role, cache mode, load, sample count, median, slowest result and failures per action. Report p95 when the sample supports it. Match before and after conditions. Compare both tap-to-confirmation and tap-to-visible-result. Log no credentials or post bodies.

In isolation, hold the lock through timeout, then release it. Also lose a response after the server accepts a write. Confirm the saved state before retrying. Reload from the server and verify one durable result. Keep unverified phone or production checks open.

## Evidence from December 28, 2026 (Pacific time)

- ZenMemes HTTPS logs through about 22:30 showed 3.24 million requests, including 2.47 million asset requests referring to Docs. Referrers alone cannot identify bots or show whether PHP served a file.
- The error log showed 3,681 worker allocation failures and 48 lock timeouts. Seven of 31 prepared-post finalizations returned 5xx. These counts do not identify the cause of each failure or the number of posts lost.
- Isolated tests at `e008f16dd` measured median thread lock holds of **262, 350 and 1,077 ms** with 0, 250 and 1,000 added labels on another thread. Four actions per size used Like, Flag, Upvote and Downvote.
- A deliberately blocked signed reply returned 503 in 5.1 seconds. The same submission succeeded in 464 ms after release. The live logs lacked per-write durations. Production recovery remains unverified.

## Reuse inventory

Recheck these paths at each cycle’s start. Inventory reviewed at `3544e2350`.

- Traffic and timing: [page serving](page_serving_checklist.md), [Apache rules](../../public/.htaccess), [high-traffic runbook](../runbooks/high_traffic_mode.md), [RequestTiming](../../src/ForumRewrite/Support/RequestTiming.php). The slow HTML log omits endpoints that supply their own timings.
- Writes: [LocalWriteService](../../src/ForumRewrite/Write/LocalWriteService.php), [incremental updater](../../src/ForumRewrite/ReadModel/IncrementalReadModelUpdater.php), [signature index](../../src/ForumRewrite/ReadModel/ReactionSignatureIndex.php), [scoped update test](../../tests/ScopedPostReactionUpdateTest.php).
- Browser: [signing](../../public/assets/browser_signing.js), [reactions](../../public/assets/thread_reactions.js), [reply continuation](../../public/assets/reply_continuation.js), [Outbox](../concepts/outbox.md), [slow reaction checks](../../tests/browser/slow_reaction.mjs) and [reply checks](../../tests/browser/reply_continuation.mjs).

## Release status

A dash means no milestone recorded for this cycle. Link each new record here and link back from its first artifact. Nest review follow-ups under their parent. Update Resume here after each session.

| ID | Cycle record | Built | PR | Merged | Deployed | Ilya checked | Accepted |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Pending | — | — | — | — | — | — |
| 2 | Pending | — | — | — | — | — | — |
| 3 | Pending | — | — | — | — | — | — |
| 4 | Pending | — | — | — | — | — | — |
| 5 | Deferred | — | — | — | — | — | — |
| 6 | Deferred | — | — | — | — | — | — |

## Decisions

2026-12-29 UTC: “ok, let us begin. handoff for /new please”. Start item 1 in the next session. Read this checklist on `docs/write-performance-checklist` before creating the measurement branch. If the checklist has yet to merge, refer to this branch for context and keep its history separate from the measurement work.

2026-12-29 UTC: Ilya said “the frontend is not very optimistic, but that's a task for later”. Items 5 and 6 remain candidates. Keep stable IDs. Strike through cuts with date and reason. Link replacements and quote the request when changing direction.

*— Codex · 2026-12-29 UTC*
