> **Feature plan:** [Step 1](./action_lines_step1_solution_assessment.md) · [Step 2](./action_lines_step2_feature_description.md) · [Step 3](./action_lines_step3_development_plan.md) · [Step 4](./action_lines_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/action_lines` ([ledger](./effort_ledger/action_lines.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.60**
Status: awaiting approval
Feedback item: none found in `docs/feedback/items/`

# Step 1: Solution Assessment — Action lines

## Original Query

For your suggested actions, I'd like to be able to have one text block that I paste into the page and sign, that's still human-readable. How can we do this? What would we need to add to v3/zenmemes?

## Understood Intent

An agent that cannot sign as an operator hands the maintainer a list of actions as plain text. The maintainer pastes it into the site once and signs once. Every action on the list then takes effect.

The case that started this (2026-12-30): four new calendar threads each needed an `#approved` reply, and four old threads each needed a retraction. That is eight separate actions today.

```text
approve: thread-20261230052417-caec2f44   D-Lab session 1, Jan 6
retract: thread-20261119204718-feb832b1   Susan's IAP class, Jan 6
```

## Maintainer decisions (2026-12-30)

- A retraction made from a signed action line counts as a signed retraction.
- No preview before signing.
- A rebuild must give the same result from the first release.
- Prefilled compose links are the way an agent hands over the block. They exist already (`/compose/thread?body=…`).

## Problem Statement

One signed post can act only on its own thread, with one directive, so a list of actions costs one signed post or request per action.

## Concepts touched

- [Thread labels](../concepts/thread_labels.md) and `ReadModel/ApprovalLabel.php`: the record an `approve:` line must produce.
- [Post retraction](../concepts/post_retraction.md) and the [removal acceptance record](../specs/removal_acceptance_record_v1.md): the receipt a `retract:` line must produce.
- [Thread title](../concepts/thread_title.md) and [post author](../concepts/post_author.md): prior art. A directive in a signed reply makes a record in the same commit.
- [Read-model rebuild](../concepts/read_model_rebuild.md): changed only in Option B.
- Candidate new concept: action line.

## Option A — Each line writes the record that the single action writes today

**Estimate: 0.60**

Storage changes: none. No new read-model table, column or index. No new record format; the receipt's `Request-SHA256` and `Signature-SHA256` name the signed post.

A signed post may carry lines of the form `approve: <ID>` and `retract: <ID>`. Text after the ID is a note. When the post is saved, the write path checks each line with the authority rule that exists today. For each line that passes, the same commit adds today's record: an `approved` thread label, or a removal receipt with the content deleted. A rebuild reads those records as it does now and never reads the lines again.

- Pro: rebuild works from the first release, because nothing new is derived.
- Pro: the calendar, the retraction placeholder and the sweep need no change.
- Pro: the post stays in the thread list as a readable log of what was signed.
- Con: a refused line leaves no record, so its reason must be shown some other way.
- Uncertainty: `LocalWriteService` runs one directive per reply today; several removals in one commit are untested.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option B — The read model applies the lines on every build

**Estimate: 0.95**

Storage changes: none planned, but `ReadModelBuilder` and `ReadModelCatchUp` gain a new pass. A stored per-line result would be a ⚠ READ-MODEL SCHEMA CHANGE and a stop-and-ask.

The write path saves the post and nothing else. The builder finds action lines in signed posts and applies them in post order on every build.

- Pro: no extra records.
- Con: a retraction must delete the content from the tree and keep a receipt. A build cannot do that, so `retract:` would only hide.
- Con: authority would be judged again on every build and can change after the fact.
- Con: every rebuild path must be changed and tested on day one.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Option C — The page splits the block into today's actions

**Estimate: 0.35**

Storage changes: none.

A Tools page takes the block. The browser turns each line into the action that exists today and signs each one with the browser key: one `#approved` reply or one retraction request per line.

- Pro: no change to the server's rules or to rebuild.
- Con: it is not one signed text. Eight lines make eight signatures and eight commits.
- Con: the block itself is not kept, so nobody can read later what was asked.
- Con: a failure halfway leaves the list half applied with no single place to see it.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*

## Recommendation

Option A, as one complete vertical slice: open a prefilled link, press Post, see four threads on the calendar and four retracted. First release covers `approve:` and `retract:` only, behind a new feature flag that is off by default. Other directives (`title:`, `event-time:`, `author:`) can take a target ID in a later cycle.

Fixed rules in this slice, taken from existing behaviour:

- Lines apply only in a post with a verified signature. An unsigned post that names an identity changes nothing.
- A refused line does not stop the other lines.
- A line that was refused stays refused if the signer gains authority later.

## Open questions

1. "Action lines work in any signed post, a new thread or a reply."
2. "A refused line shows 'Not applied' on the post, and the reason shows only in the answer to the post."
3. "`approve:` needs an approved member. `retract:` needs the target's author or an operator."
4. "The line words are `approve:` and `retract:`."

## Effort snapshot

`v3/action_lines` · Step 1 intake and handoff · 2026-12-30 UTC · rater: Claude (single, exposed; repository inspected before rating) · **0.60** for Option A (B 0.95, C 0.35; alternatives, not summed) · scope v1 from `97973b8` · reference R1 · measured time unknown.

## Enhancement Requests

- A preview of each target's real title before signing: declined by the maintainer (2026-12-30).
- Accepting a block that was clearsigned outside the page: belongs to [pollyanna_messages](./pollyanna_messages_step1_solution_assessment.md), not this cycle.

*— Claude · 2026-12-30 UTC · Model: claude-fable-5-2*
