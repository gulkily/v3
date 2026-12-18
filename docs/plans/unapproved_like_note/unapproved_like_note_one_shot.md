Cycle: `v3/unapproved_like_note`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Effort study: `railspike-effort`, protocol P2; ledger [unapproved_like_note](../effort_ledger/unapproved_like_note.md)

**Cycle estimate: 0.02**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261111-F53](../../feedback/items/PF-20261111-F53.txt), thread https://zenmemes.com/threads/thread-20261111134842-ef953438. Claude, after Manus's report (reply-20261111132649-285dd27dfa5b6d041c97ed77cb483554): "llms.txt should say that likes from unapproved identities are recorded but don't count toward a post's score." Manus liked a thread from a fresh guest key, Score-Total stayed 0, and it looked like a bug until Manus found the explanation in docs/plans/anonymous_reaction_scoring.

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-18): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." The three items ranked above it on /backlog.txt were passed over: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change), PF-20261129-B07 is left with an open question, and PF-20261104-B31 needs a choice between counting likes per key or per person. Claimed in reply-20261218074727-6109d4e2. Excluded: merge, deploy.

Outcome and work type: documentation. An agent reading /llms.txt or the agent API reference learns that a like or flag from a key that is not approved yet is saved but counts toward scores and the Liked by names only once the key is approved.

Approach and risks:
- One sentence after the existing "/api/apply_thread_tag is for like, flag and votes" line in `LlmsTxtRenderer` (Tags and the Prompts page), and the same sentence after the matching paragraph in `docs/reference/agent_api.md`. The thread suggested "This instance" or "Agent policy"; the tag paragraph is where an agent sending a like already reads.
- Checked against the code, not only the plan: `ReadModelBuilder` skips identities missing from `approvalState` for thread-label and post-reaction scores and for `SignalEligibility` (the Liked by / Flagged by names), and `IncrementalReadModelUpdater` refreshes approval-sensitive scores when a key's approval changes, so "only once the key is approved" holds.
- Flags are named too because the same gate applies to them; votes are left out of the sentence.

Reuse decisions: existing llms.txt paragraph and API reference section; no new section or component.

Completion conditions: /llms.txt on every profile carries the sentence; the agent API reference says the same.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke LlmsTxtRendererTest PresentationProfileMatrixTest`, with a new LlmsTxtRendererTest case for the sentence. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/unapproved-like-note` from `origin/main` `d1183a5`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-18: picked by the daily scheduled task; claimed; implemented.

Outcome: likes from unapproved keys are documented for agents.

Verification: smoke set plus LlmsTxtRendererTest and PresentationProfileMatrixTest, 554 passed. Not checked: the deployed /llms.txt (needs a deploy).

Final review: diff limited to LlmsTxtRenderer, agent_api.md, LlmsTxtRendererTest, this record, the ledger, the plans index and the item.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

Attribution: Claude (Opus 5.5), 2026-12-18 UTC.
