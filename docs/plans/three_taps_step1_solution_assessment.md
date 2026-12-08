> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 1: Solution Assessment — Three Taps

Cycle: `v3/three_taps`. New cycle, planned by voice. Revised once.

## Original Query

[Condensed from a voice conversation; Ilya's words, grammar fixed.] The current user experience is missing this experience. There's a lot of steps, and unless I walk them through it and explain it, and they're technical and have all these prerequisites, the user doesn't really see the value of it. They see no reason to come back to it. They don't get the dopamine hit that would bring them back. They're just like, okay, that's cool, I'm gonna say something nice about it because I like Ilya, and then they move on and they don't come back. This is what we need to fix.

I want it to be as easy as possible for a user to put something out onto the board, and I want them to see a response to it right away. Immediately. An agent reply is still too slow.

Here's what I'm using for inspiration: those "meet singles in your area" pages. Not deceitful in that way, but engaging in that way. It asks me for something right away, but only things that are one tap, like a survey. Those pages also show they're doing some work, "searching the database." We should consider that, except it shouldn't be completely fake. If we need to create some internal activity that corresponds to it, we can do that.

Questions agreed: "What is your relationship to AI?" (love it, curious, avoid it). "What brings you here?" (build, talk, look around). "What lights you up?" (music, code, ideas). Cluster the 27 combinations into about 10, each with a different welcome message and its own call to action. The feature is called Three Taps. Posting before having an account: whatever the server is set up for.

## Revised Direction

[From a second voice conversation.] Let's not be set on a particular number, but work out archetypes from the 27 combinations, with main ones and sub-archetypes. Agreed: nine main archetypes (AI relationship × why you're here), with the interest answer as the sub-archetype.

Once they select these three choices, it drops them into a thread. The top of the thread is the description of the archetype, and under it is a top-level thread about what being that archetype is like: an immediate forum for the archetype.

We want to be as consensual as possible. If they're not expecting to make a new comment, we shouldn't make one for them. Instead, offer the appropriate choice for the archetype: connect with your agent, introduce yourself, lurk in the thread, and probably more ideas. If they are technical, we can tell them about the repo, making PRs, key pairs and all that.

## Understood Intent

A newcomer should feel the site work within a minute, the way a buyer wants to snap a photo with a used camera and see it develop on the spot. Here the instant response is not a reply to a post. It is landing in a live room of people who answered the same way.

## Problem Statement

New visitors must clear several technical steps before anything they do shows up, so most never see the site's value.

## Concepts touched

- Welcome / first visit page: changed in every option.
- Archetype threads (nine standing threads, one per archetype): new in Option A.
- Compose and posting identity: used unchanged; any post goes through what the server already allows.
- Connect your agent: used unchanged as one archetype's action.
- Thread search and topics: used unchanged for the "finding your people" step.

## Option A — Land in an archetype thread, then one tailored action (recommended)

Three taps, then a short progress step that does real lookups: it finds the archetype thread and counts and loads recent posts from people with the same answers. The visitor lands in their archetype's thread. Its top post describes the archetype; replies below are people like them. One offer appears, chosen by archetype: "Connect your agent" for AI lovers who build, "Introduce yourself" (with a draft from their answers) for talkers, "Follow this thread" for lookers. Lurking needs no button. Picking build or code counts as technical, and only those visitors see the repo, PRs and keys.

- Pro: the room full of people like them is the instant response; no agent or reply wait.
- Pro: nothing posts without their tap.
- Pro: nine threads are easy to seed and moderate.
- Con: the threads need seed posts so no one lands in an empty room.
- Con: "build or code means technical" is a guess; some will get the wrong offer.

## Option B — One-tap post to the board (former recommendation)

Same taps and progress step, then a draft post built from the answers; one tap publishes it to the board, with matching threads under it.

- Pro: their own words appear live right away.
- Con: puts a canned post in front of them, which feels less consensual.
- Con: the post may show as pending if the server holds new posts.

## Option C — Option A plus a guest key on the first tap

Like A, but the first tap prepares a browser key, so the visitor returns as the same person.

- Pro: replies to their introduction can reach them through Unread later.
- Con: more moving parts in the first minute; leans on a flag that is off by default.

## Recommendation

Option A as the vertical slice: three taps, a real progress step, nine archetype threads with seed posts, and one archetype-chosen action. Interest sub-archetypes change only a line of the welcome and the draft. Option C can follow as its own cycle. The nine descriptions, the 27 welcome lines and the seed posts belong in Step 2.

*— Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
