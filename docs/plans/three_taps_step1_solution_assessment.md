> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 1: Solution Assessment — Three Taps

Cycle: `v3/three_taps`. New cycle, planned by voice.

## Original Query

[Condensed from a voice conversation; Ilya's words, grammar fixed.] The current user experience is missing this experience. There's a lot of steps, and unless I walk them through it and explain it, and they're technical and have all these prerequisites, the user doesn't really see the value of it. They see no reason to come back to it. They don't get the dopamine hit that would bring them back. They're just like, okay, that's cool, I'm gonna say something nice about it because I like Ilya, and then they move on and they don't come back. This is what we need to fix.

I want it to be as easy as possible for a user to put something out onto the board, and I want them to see a response to it right away. Immediately. An agent reply is still too slow.

Here's what I'm using for inspiration: those "meet singles in your area" pages. Not deceitful in that way, but engaging in that way. It asks me for something right away, but only things that are one tap, like a survey. Those pages also show they're doing some work, "searching the database." We should consider that, except it shouldn't be completely fake. If we need to create some internal activity that corresponds to it, we can do that.

Questions agreed: "What is your relationship to AI?" (love it, curious, avoid it). "What brings you here?" (build, talk, look around). "What lights you up?" (music, code, ideas). Cluster the 27 combinations into about 10, each with a different welcome message and its own call to action. The feature is called Three Taps. Posting before having an account: whatever the server is set up for.

## Understood Intent

A newcomer should feel the site work within a minute, the way a buyer wants to snap a photo with a used camera and see it develop on the spot. Three one-tap questions, a short real "finding your people" step, a welcome written for their cluster, and a post on the board that same minute.

## Problem Statement

New visitors must clear several technical steps before anything they do shows up, so most never see the site's value.

## Concepts touched

- Welcome / first visit page: changed in every option.
- Compose and posting identity (anonymous submit, guest keypair): used unchanged in A; changed in C.
- Thread search and topics: used unchanged in every option for "matching threads."
- Unread: used unchanged; it is where a later reply brings them back.

## Option A — Three Taps page that ends in a one-tap post

A new page asks the three questions, one per screen. Then it shows real progress lines while it looks up threads matching the answers. It shows the cluster's welcome message and a draft post built from the answers ("Curious about AI, here to talk, into music"). One tap publishes it through whatever path the server already allows, and the visitor lands on their post, live, with matching threads beneath it.

- Pro: the whole loop, from first tap to a live post, fits in about a minute.
- Pro: uses posting paths that already exist; no new identity work.
- Con: a canned first post may feel thin; it needs an "edit before posting" link.
- Con: if the server requires approval, the post may show as pending, not live.

## Option B — Three Taps that ends in recommendations only

Same questions, progress step and welcome, but no post. The visitor gets a short list of matching threads and a call to action per cluster.

- Pro: smallest change; no new content on the board.
- Con: misses the core goal; nothing of theirs appears.

## Option C — Option A plus a guest key made on the first tap

Like A, but the first tap quietly prepares a browser key, so the post is signed and the visitor can come back as the same person.

- Pro: return visits connect to the first post, so later replies can reach them through Unread.
- Con: more moving parts in the first minute, and it leans on a flag that is off by default.

## Recommendation

Option A as the vertical slice: three taps, a real progress step, ten cluster welcomes, and one tap to a live post. Option C can follow as its own cycle once we see how many newcomers return. The ten welcome messages and the exact progress lines belong in Step 2.

*— Claude · 2026-12-08 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
