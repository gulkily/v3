> **Feature plan:** [Step 1](./toy_discuss_step1_solution_assessment.md) · [Step 2](./toy_discuss_step2_feature_description.md) · [Step 3](./toy_discuss_step3_development_plan.md) · [Step 4](./toy_discuss_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `v3/toy_discuss` (standing P2 enrollment) · [ledger](../effort_ledger/toy_discuss.md)
Extended estimates: enabled

Status: Step 1 approved 2026-12-28 (Option B)

Feedback item: PF-20261226-F02

**Cycle estimate: 0.45**

# Step 1: Solution Assessment: write about a toy, into its thread

## Original request

Ilya, 2026-12-28:

> when it is hosted on v3, it would be nice if there was a way to write about the train set, what you want more of, and it all goes into a thread about the train set

Earlier, 2026-12-26 (PF-20261226-F02, "A discussion page for each toy"):

> please add discussion pages for each toy, discuss design before implementing

> ideally mockups

Also from 2026-12-26: a toy's row on the Toys page should have "update" and "discuss" buttons. Update is done.

## Understood intent

Someone playing with the trains has a wish. They write it down on the spot, and it lands in one thread with everyone else's. This should work for any toy, not only the trains.

Problem: a toy fills the window and has no link to a conversation about it.

## The same in every option

- **One ordinary thread per toy.** It has replies, likes and tags like any other thread, and agents can already read it.
- **An operator chooses the thread by tagging it**, `#toy-trains` for the toy `trains`. The support wall and agent reports already work this way (`SiteChosenThread`).
- **Starting it:** while a toy has no thread, an operator sees "Start its thread" on the Toys page. It opens New post with the title and tag filled in. Nobody else sees anything.
- **The toy itself never gets the text**, a name or a key. The button and the form belong to the site, outside the toy's sandboxed frame.
- Storage changes: none.

Mockups: [toy_discuss_mockups.png](./toy_discuss_mockups.png).

## Option A: a link on the Toys page

**Estimate: 0.20**

Storage changes: none.

Each toy's row gets "Discuss (12)", which opens its thread.

- Pros: smallest; works without JavaScript.
- Cons: you have to leave the trains to write. By then the wish may be gone, and nothing in the toy says you can.

## Option B: A, plus writing without leaving the toy

**Estimate: 0.45**

Storage changes: none.

A second round button sits under the back button. It opens a small panel: a text box, Post, and "Read the thread (12)". The trains keep running. After posting, the panel says "Posted" and stays out of the way.

- Pros: you write while looking at what you want more of. It uses the site's own reply form, so guests, names, drafts and signing work as they do elsewhere.
- Cons: one more button on top of every toy. The corner that toys must keep clear grows from 80 by 60 px to 80 by 110. The train set already leaves it free.
- Driver: the shared reply form on a page that hides the rest of the site. Uncertainty: whether a post written offline goes through the Outbox from this page (range 0.35 to 0.60).

## Option C: B, plus a postbox in the town

**Estimate: 0.60**

Storage changes: none.

A red postbox stands near the East End Store. Tapping it opens B's panel. The toy sends the site one message, "open the panel", and can't fill in or post anything. Other toys could do the same with something of their own.

- Pros: fits the town, and people will find it by playing.
- Cons: changes two repositories. The postbox is easy to miss, so B's button is still needed.

## Recommendation

**Option B.** It is the one that does what was asked. The postbox can follow as a small change in the train set's repository.

## Questions

1. "The button shows on every toy that has a thread." Or only where the toy asks for it?
2. "The empty box says: What would you like more of?" Or leave it blank?
3. "The postbox comes later." Or in the same cycle?

## Concepts touched

Toy pack (the clear corner, the new button), site-chosen thread (used for toys), shared composer (a new placement).

## Study checkpoint

Step 1 handoff, 2026-12-28 UTC, single exposed Claude rater. Scope v1, recommended Option B. Starting revision `fb80410`; reference R1, protocol P2. Pristine intake missing: the toy pages and the chosen-thread code were read before rating. Options A 0.20, B 0.45, C 0.60, non-additive.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

## Approval

2026-12-28: Ilya replied "i agree with option b, approved step 1, please continue to step 2." He didn't change the three assumptions under Questions; Step 2 carries them forward.
