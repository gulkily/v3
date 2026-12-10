> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 2: Feature Description — Three Taps

Cycle: `v3/three_taps`, item 1 of the [Three Taps checklist](../three_taps_checklist.md). Step 1 approved 2026-12-09 (Option A, twelve rooms; commit `c1329f7`). Approved 2026-12-09.

Storage changes: none. Rooms are ordinary threads, introductions are ordinary posts, and the answers pick a room in the browser without being stored.

**Cycle estimate: 0.70**

## Problem

A new visitor must get through technical steps before anything they do shows up, so most leave without seeing what the site is for and never come back.

## User stories

- As a first-time visitor, I want to answer a few quick questions so that I land among people like me without setting anything up.
- As a visitor into AI who builds, I want to connect my agent from where I land so that its first post shows up in my room.
- As a visitor who is not into AI, or has mixed feelings, I want a room that only people write in, so that I'm not greeted by canned posts.
- As a visitor who only wants to look, I want to read without being pushed to post.
- As the operator, I want the rooms to exist the moment the feature is turned on, so a new visitor never lands in a missing thread.

## Core requirements

- Three questions, one per screen, each with a Next button. "Mixed feelings" may go with "Into it" or "Not for me", which exclude each other; the other two questions take any set of answers.
- Every line of the "finding your people" step reports a lookup that actually happened; nothing is staged for show.
- All 245 answer sets map to exactly one of the twelve rooms in the Step 1 table. Each room links the neighboring rooms the visitor also fits.
- One offer per room, chosen by its column. Nothing is posted until the visitor taps; the introduction draft can be edited first.
- Only visitors who picked build or code see the repo, pull requests and keys. Only the four "Into it" rooms get starter posts; the "Mixed" and "Not for me" rooms open with their description alone.

## Delivery scope

Application change. This cycle covers the question flow, the progress step, room assignment, the twelve room threads with their description posts, and the offers. Starter posts, the replaceable content package and the durable hub post are item 2; a guest key is item 4.

## Completion boundary

- Entry: a first visit to the board, where the existing first-visit card offers the flow.
- Outcome: the visitor lands in their room within a minute and, if they choose, their introduction appears there.
- Recovery: a lookup that fails or stalls names the step and offers Retry or the plain board; a failed post keeps the draft and shows the composer's usual error and Details.
- Release: deployed on zenmemes.com and run by Ilya on his iPhone as a new visitor.

## Risks

1. **Posts may not show at once.** If the site holds new or anonymous posts for approval, "Post it" ends in Pending. Validate first against zenmemes.com's posting settings; if so, say so plainly in the offer before Step 3.
2. **Nothing to follow.** The site has no way to follow a thread, so the Lookers' "Follow this room" has no feature behind it. Step 3 picks between an existing surface (Unread, a bookmark hint) and dropping the button.
3. **Slow lookups.** A progress step that waits on the server breaks the one-minute promise and the device-first stance. Time the room lookups on production early; room threads have fixed addresses, so most lines need no search.
4. **Quiet rooms.** Eight of twelve rooms open without starter posts. The neighbor links and the hub (item 2) are the mitigation; watch which rooms stay empty after release.

## Shared component inventory

- `templates/partials/visitor_intro.php` and its pre-paint hide in `templates/layout.php`: the first-visit card. Extended with the entry link; no second welcome card.
- `templates/pages/thread.php` via `ThreadAndPostPageController`: rooms are ordinary threads on the ordinary thread page; no new room page type.
- `templates/partials/reply_form.php` and `composer.php`, including "Reply anonymously": the introduction is a reply through the existing form, prefilled.
- `/agent/start/` (`templates/pages/agent_start.php`): the target of "Connect your agent".
- `resources/local_seed/` and `LocalRepositoryBootstrap`: the record format the room threads ship in.
- `templates/pages/tag.php`: interest-matched threads, if matching tags exist (checked in Step 3).
- New: the question flow itself. The tour (`resources/tour.txt`) is an essay page and the lobby is a sign-in gate; neither asks questions, so a small new page is needed.

## Concepts touched

- First-visit card: changed (entry link).
- Question flow and room assignment: new.
- Room threads: new content, ordinary threads.
- Reply composer, Connect your agent: used unchanged.

## User flow

1. A new visitor opens zenmemes.com; the first-visit card offers "Find your people".
2. They answer the three questions, tapping Next after each.
3. "Finding your people" ticks off each real lookup.
4. They land in their room: the description on top, posts below, links to neighboring rooms.
5. One offer appears. They post the draft, edit it, connect their agent, or just look around.
6. If they posted, their introduction is in the room.

## Success criteria

- From the first tap to landing in the room takes under a minute on a phone.
- A test maps all 245 answer sets to the expected room.
- No post is created without a tap; no starter posts appear outside the "Into it" rooms.
- Ilya runs the flow on zenmemes.com as a new visitor with at least three answer sets (an "Into it" builder, a "Mixed" talker, a "Not for me" looker), and each lands in the right room with the right offer.

## Open before Step 3

- Final wording of the AI answers.
- Until subthreads exist, the twelve rooms are separate threads, linked from the hub post (item 2) and from each other.

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
