> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 1: Solution Assessment — Three Taps

Cycle: `v3/three_taps`. New cycle, planned by voice. Revised four times. Approved 2026-12-09. Epic: [Three Taps checklist](../three_taps_checklist.md).

## Original Query

[Condensed from a voice conversation; Ilya's words, grammar fixed.] The current user experience is missing this experience. There's a lot of steps, and unless I walk them through it and explain it, and they're technical and have all these prerequisites, the user doesn't really see the value of it. They see no reason to come back to it. They don't get the dopamine hit that would bring them back. They're just like, okay, that's cool, I'm gonna say something nice about it because I like Ilya, and then they move on and they don't come back. This is what we need to fix.

I want it to be as easy as possible for a user to put something out onto the board, and I want them to see a response to it right away. Immediately. An agent reply is still too slow.

Here's what I'm using for inspiration: those "meet singles in your area" pages. Not deceitful in that way, but engaging in that way. It asks me for something right away, but only things that are one tap, like a survey. Those pages also show they're doing some work, "searching the database." We should consider that, except it shouldn't be completely fake. If we need to create some internal activity that corresponds to it, we can do that.

Questions agreed: "What is your relationship to AI?" (love it, curious, avoid it). "What brings you here?" (build, talk, look around). "What lights you up?" (music, code, ideas). Cluster the 27 combinations into about 10, each with a different welcome message and its own call to action. The feature is called Three Taps. Posting before having an account: whatever the server is set up for.

## Revised Direction

[From a second voice conversation.] Let's not be set on a particular number, but work out archetypes from the 27 combinations, with main ones and sub-archetypes. Agreed: nine main archetypes (AI relationship × why you're here), with the interest answer as the sub-archetype.

Once they select these three choices, it drops them into a thread. The top of the thread is the description of the archetype, and under it is a top-level thread about what being that archetype is like: an immediate forum for the archetype.

We want to be as consensual as possible. If they're not expecting to make a new comment, we shouldn't make one for them. Instead, offer the appropriate choice for the archetype: connect with your agent, introduce yourself, lurk in the thread, and probably more ideas. If they are technical, we can tell them about the repo, making PRs, key pairs and all that.

[Third voice conversation.] This is going to be an app or feature, and we'll need to package the starter posts with it: not too generic, not site-specific, but still engaging. Architect it so we can replace them in the future; a content package, I guess. They should become real posts, so by the time a person posts, the thread is ready to navigate to instantly. If we had subthread functionality, where a reply could become a top-level thread like on peekaboo.ru, it would be great if all of these were under one, which would make them easier to manage. Put that into an epic checklist. The top-level post will probably be very durable, so we need to think carefully and not put too much of anything into it: just call it whatever this thing is called, a short intro paragraph and a blessing.

[Typed, after the mockups.] It looks like most of our choices are not mutually exclusive. What do we do about that? On the thread pages, we should avoid making starter posts on threads for people not into AI. I think mixed feelings can overlap with both into it and not for me; let's allow that. Make it multiple choice for what brings you here. Lights you up: also multiple choice. [After Claude re-clustered all 245 answer sets into 12 or 9 rooms:] 12 sounds great.

## Understood Intent

A newcomer should feel the site work within a minute, the way a buyer wants to snap a photo with a used camera and see it develop on the spot. Here the instant response is not a reply to a post. It is landing in a live room of people who answered the same way.

## Problem Statement

New visitors must clear several technical steps before anything they do shows up, so most never see the site's value.

## Concepts touched

- Welcome / first visit page: changed in every option.
- Archetype threads (twelve standing threads, one per archetype): new in Option A.
- Starter content package (starter posts shipped as files with the feature, seeded as real posts, replaceable per site): new in Options A and C.
- Subthreads (a reply that becomes a top-level thread): not changed here; a later epic item.
- Compose and posting identity: used unchanged; any post goes through what the server already allows.
- Connect your agent: used unchanged as one archetype's action.
- Thread search and topics: used unchanged for the "finding your people" step.

## Option A — Land in an archetype thread, then one tailored action (recommended)

Storage changes: none. Rooms are ordinary threads, starter posts are ordinary posts, and the answers pick a room in the browser without being stored.

Questions allow more than one answer. AI relationship: "Mixed feelings" can be picked together with "Into it" or "Not for me", but those two exclude each other. Why you're here and what lights you up are fully multiple choice, so each screen gets a Next button. That gives 5 × 7 × 7 = 245 answer sets. Interests only shape the welcome line, the draft and which threads float up, so the room comes from the first two answers (35 combinations), clustered into twelve rooms:

- AI, three groups: Into it (alone or with mixed), Mixed (alone), Not for me (alone or with mixed). "Mixed" beside a firm answer only softens the welcome.
- Purpose, four groups: Builders (build, or build + look), Collaborators (build + talk, or all three), Talkers (talk, or talk + look), Lookers (look only).

| | Builders | Collaborators | Talkers | Lookers |
|---|---|---|---|---|
| Into it | Agent Builders (28) | AI Workshop (28) | AI Talkers (28) | AI Watchers (14) |
| Mixed | Careful Builders (14) | Tinkerers' Table (14) | Curious Talkers (14) | Curious Lookers (7) |
| Not for me | Handmade Builders (28) | Human Workshop (28) | Human-first Talkers (28) | Quiet Readers (14) |

Counts are answer sets per room; they total 245. Names are placeholders. Sub-types: whether "mixed" was added, and the interests picked (one, two, or all three). The room page links the neighboring rooms the visitor also fits.

Then a short progress step that does real lookups: it finds the archetype thread and counts and loads recent posts from people with the same answers. The visitor lands in their archetype's thread. Its top post describes the archetype; replies below are people like them. One offer appears, chosen by column: Builders get "Connect your agent" (Into it), "See what's being built" (Mixed) or building by hand with agent posts hidden (Not for me); Collaborators get "Introduce yourself and what you're working on"; Talkers get "Introduce yourself" (with a draft from their answers); Lookers get "Follow this room". Lurking needs no button. Picking build or code (among any other answers) counts as technical, and only those visitors see the repo, PRs and keys. The four "Not for me" rooms get no starter posts: they open with the human-written top post only, plus real posts as they arrive.

- Pro: the room full of people like them is the instant response; no agent or reply wait.
- Pro: nothing posts without their tap.
- Pro: twelve threads are still few enough to seed and moderate by hand.
- Con: the "Not for me" rooms start with no starter posts, so early visitors there may find them quiet.
- Con: multiple answers make the room a choice by rule, not by the visitor; the "also fits you" links soften that.
- Con: the threads need starter posts so no one lands in an empty room. They ship as a content package with the feature: not site-specific, seeded as real posts before the first visitor, and replaceable by a site later.
- Con: "build or code means technical" is a guess; some will get the wrong offer.

## Option B — One-tap post to the board (former recommendation)

Storage changes: none.

Same taps and progress step, then a draft post built from the answers; one tap publishes it to the board, with matching threads under it.

- Pro: their own words appear live right away.
- Con: puts a canned post in front of them, which feels less consensual.
- Con: the post may show as pending if the server holds new posts.

## Option C — Option A plus a guest key on the first tap

Storage changes: none; it uses the existing guest keypair feature.

Like A, but the first tap prepares a browser key, so the visitor returns as the same person.

- Pro: replies to their introduction can reach them through Unread later.
- Con: more moving parts in the first minute; leans on a flag that is off by default.

## Recommendation

Option A as the vertical slice: three taps, a real progress step, twelve archetype threads seeded from the starter content package, and one archetype-chosen action. Interest sub-archetypes change only a line of the welcome and the draft. The durable top-level post stays small: the feature's name, a short intro paragraph and a blessing.

The whole outcome spans several cycles, so it is tracked in the [Three Taps epic checklist](../three_taps_checklist.md): the content package, subthreads to group the twelve threads under one parent, and Option C. The twelve descriptions, the welcome lines and the starter posts belong in Step 2.

*— Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
*— Revised by Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
