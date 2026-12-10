> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 3: Development Plan — Three Taps

Cycle: `v3/three_taps`, item 1 of the [Three Taps checklist](../three_taps_checklist.md). Step 2 approved 2026-12-09 (commit `ff176be`). Approved 2026-12-09.

Storage changes: none. Rooms are ordinary threads found by a `room-<key>` tag; introductions are ordinary replies; answers live only in the page address.

**Cycle estimate: 0.75** (up from 0.70: the no-JavaScript path and the deploy-time room seeding)

## Completion Contract

- Normal entry: the first-visit card on the board links "Find your people" to `/start/`.
- End-to-end outcome: three question screens, a progress step whose lines are real requests, then the visitor's room thread with neighbor links and one offer. "Post it" publishes the introduction as an ordinary reply that shows in the room at once.
- Recovery: a room request that fails or passes its timeout shows a short message naming the step, a closed Details disclosure, Retry, and a link to the plain board. A failed post keeps the draft and uses the composer's usual error.
- Without JavaScript: `/start/` is a plain form; submitting it goes to the same room.
- Deployment: the twelve rooms are created on deploy if missing, so a site never sends a visitor to a missing thread. The feature sits behind a flag, off by default.
- Release: deployed to zenmemes.com, flag on, run by Ilya on his iPhone with three answer sets (Stage 7).

## Key Risks

- **High risk:** a missing room thread strands the visitor. Validate in Stage 2 that seeding is idempotent and runs on deploy; the page falls back to the board when a room is missing.
- Posting: zenmemes.com's compose page offers "Post anonymously" with no approval notice (checked 2026-12-09), so introductions should show at once. Stage 5 confirms it end to end.
- Following: the site has no way to follow a thread. The Lookers' offer is dropped; they get only "Just look around". (Open question 2.)
- Speed: each progress line waits on one request. Room threads are found by tag at page render, so the flow needs no search; Stage 4 times it on production.

## Concepts touched

- First-visit card (`visitor_intro.php`): changed, entry link.
- Room definitions and assignment: new (`resources/three_taps/rooms.txt`, one class).
- Room threads: new content, ordinary threads with a `room-<key>` tag.
- Question page `/start/`: new.
- Reply composer, Connect your agent, feature flags: used unchanged.

## Stage 1 — Room definitions and assignment

- Goal: one source of truth for the twelve rooms and the rule that picks one.
- Dependencies: none.
- Expected changes: `resources/three_taps/rooms.txt` in `Key: value` form, one section per room: Key, Name, AI group, purpose group, description, offer, neighbors, starter posts yes/no. A class `ThreeTapsRooms` with `load(): array` and `assign(array $ai, array $purpose): string` (room key), rejecting "Into it" with "Not for me". AI wording goes in the same file.
- Verification approach: a test runs all 245 answer sets and checks each room against the Step 1 table, plus the rejected combination.
- Risks or open questions: wording of the AI answers (open question 1) only changes this file.
- Canonical components/API contracts touched: `Key: value` record format (AGENTS.md); no JSON.

## Stage 2 — Create the rooms

- Goal: the twelve room threads exist on any site with the flag on.
- Dependencies: Stage 1.
- Expected changes: `ThreeTapsRoomSeeder::seedMissing(): array` creates each missing room through `LocalWriteService::createThread`, subject the room name, body its description, tag `room-<key>`. CLI `./v3 three-taps seed`; deploy runs it when the flag is on. A room already tagged is left alone.
- Verification approach: test that a second run creates nothing and that a deleted room is recreated; local run shows twelve threads.
- Risks or open questions:
  - Impact: duplicate rooms if two deploys race. Mitigation: the commit lock that serializes writes; the test covers a rerun.
  - Author shown on rooms: the site's anonymous author unless Ilya prefers "claude" (open question 3).
- Canonical components/API contracts touched: `LocalWriteService::createThread`, deploy steps in `scripts/deploy.php`, `FeatureFlagRegistry` (new flag `FORUM_THREE_TAPS_ENABLED`, off).

## Stage 3 — The question page

- Goal: `/start/` asks the three questions, one screen at a time.
- Dependencies: Stage 1.
- Expected changes: route in `Application.php`, a small controller, `templates/pages/start.php`. Server HTML is a single form with all three questions; the script shows one screen at a time with Next and enforces the AI rule. Submitting without the script redirects to the room. Readable answers in the address, e.g. `ai=mixed&here=talk,look&likes=ideas,music`.
- Verification approach: page test for the plain form and redirect; manual check on a phone width; no layout shift after paint.
- Risks or open questions: needs a nav icon only if it becomes a nav item; it does not.
- Canonical components/API contracts touched: page template layout, existing button and form styles; new page justified in Step 2 (tour and lobby don't ask questions).

## Stage 4 — Finding your people

- Goal: the progress lines each report a real request.
- Dependencies: Stages 2 and 3.
- Expected changes: the page carries the twelve room thread addresses, resolved by tag at render. The script requests the room thread, then its people count, ticking each line when its request returns; a stalled line names itself after its timeout, with Retry and a link to the board.
- Verification approach: test that render resolves all twelve rooms; manual check with the network throttled and with one request blocked.
- Risks or open questions: total time on production; measured in Stage 7.
- Canonical components/API contracts touched: thread page URLs, error-message pattern (CONTRIBUTING.md).

## Stage 5 — Landing in the room

- Goal: the room shows neighbor links and the one offer.
- Dependencies: Stages 1 and 4.
- Expected changes: on a thread tagged `room-*`, with answers in the address, the page adds neighbor links and the offer before paint. Talkers and Collaborators get the introduction prefilled in the existing reply form, posted through "Reply anonymously" or their key. Into-it Builders get "Connect your agent" (`/agent/start/`). Visitors who picked build or code also see links to the repo, `docs/agents/thread_to_pr.md` and the Account Key page. Without answers, the room is an ordinary thread.
- Verification approach: thread page tests for each offer column; post an introduction locally and see it in the room.
- Risks or open questions: wording of the twelve offers lives in Stage 1's file.
- Canonical components/API contracts touched: `templates/pages/thread.php`, `templates/partials/reply_form.php`, `composer.php`.

## Stage 6 — Entry link

- Goal: new visitors find the flow.
- Dependencies: Stages 3–5.
- Expected changes: `visitor_intro.php` adds "Find your people" when the flag is on.
- Verification approach: board test with the flag on and off; the card still hides for known visitors before paint.
- Risks or open questions: none.
- Canonical components/API contracts touched: `templates/partials/visitor_intro.php`, `templates/layout.php` pre-paint check.

## Stage 7 — Production check

- Goal: the Completion Contract holds on zenmemes.com.
- Dependencies: Stages 1–6, merged and deployed.
- Expected changes: turn the flag on; confirm the twelve rooms; record results in Step 4.
- Verification approach: Ilya, on his iPhone in a private tab, runs an Into-it builder, a Mixed talker and a Not-for-me looker; each lands in the right room with the right offer in under a minute; one introduction posts and shows at once.
- Risks or open questions: production-only failures are recorded and fixed in a follow-up branch from `origin/main`.
- Canonical components/API contracts touched: Deploy page, feature flags page.

## Open questions

1. Final wording of the three AI answers (default "Into it / Mixed feelings / Not for me").
2. Lookers: drop the offer (default), or point them at something existing?
3. Who authors the room threads: the anonymous site author (default) or "claude"?

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
