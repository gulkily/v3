> **Feature plan:** [Step 1](./three_taps_step1_solution_assessment.md) · [Step 2](./three_taps_step2_feature_description.md) · [Step 3](./three_taps_step3_development_plan.md) · [Step 4](./three_taps_step4_implementation_summary.md)

# Step 4: Implementation Summary — Three Taps

Cycle: `v3/three_taps`, item 1 of the [Three Taps checklist](../three_taps_checklist.md). Step 3 approved 2026-12-09 with its default answers: AI answers "Into it / Mixed feelings / Not for me", no offer for Lookers, rooms posted by the site's anonymous author. Branch `three-taps`, with `origin/main` merged in at Step 4 entry. Debug mode: off. Extended estimates: off.

Storage changes: none.

**Cycle estimate: 0.75** (Step 4 entry; Step 3 projection reaffirmed)

## Stage 1 - Room definitions and assignment

- Changes:
  - `resources/three_taps.txt`: the three questions with their answer labels and the twelve rooms (name, AI group, purpose, offer, starter posts, opening text), in `Key: value` blocks with schema `three-taps-v1`.
  - `src/ForumRewrite/Support/ThreeTapsRooms.php`: `shipped()`, `parse()`, `normalize()`, `assign()` and `alsoFits()`. Parsing rejects a missing schema, a missing or invalid room, reordered answers, and any AI × purpose cell without a room.
  - `tests/ThreeTapsRoomsTest.php`.
- Verification:
  - `./v3 test --smoke ThreeTapsRoomsTest`: 512 run, 512 passed. The new test maps all 245 answer sets and matches the Step 1 counts per room (28/28/28/14, 14/14/14/7, 28/28/28/14), checks the "into" + "not" rejection, neighbor rooms, and that only "Into it" rooms are marked for starter posts. Full suite not run.
- Notes:
  - Reuse: modeled on `Support/Tagsets.php` (shipped `Key: value` resource, parse-and-check); no site override record yet, since replacing the package is item 2.

## Stage 2 - Create the rooms

- Changes:
  - `FORUM_THREE_TAPS_ENABLED` in `FeatureFlagRegistry` (Experience group, site-mutable, off by default).
  - `src/ForumRewrite/Support/ThreeTapsRoomSeeder.php`: `existing()` finds each room's thread by its `room-<key>` tag in the read model (oldest wins), `missing()`, `seedMissing()` creates missing rooms through `LocalWriteService::createThread` as plain unsigned threads (subject = room name, body = its opening text), and `reconcile()` does this for a deployment when the flag is on.
  - `scripts/three_taps.php` with `./v3 three-taps rooms|seed`; listed in `v3` help and `scripts/README.md`.
  - `scripts/task_queue.php`: the per-minute cron worker calls `reconcile()` in its discovery phase, next to retraction discovery; a failure is logged as `three_taps_rooms_failed` with the CLI as the fix.
- Verification:
  - `ThreeTapsRoomSeederTest`: twelve rooms created once, a rerun creates nothing, the room thread carries its subject and only its room tag, and a deleted room is created again.
  - `./v3 test --smoke ThreeTapsRoomsTest ThreeTapsRoomSeederTest ScriptsIndexTest`: one failure, `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags`, from the new flag; its expected list now includes it and it passes. Full suite not run.
  - `./v3 three-taps --help` prints the usage.
- Notes:
  - Deviation from Step 3 wording, same outcome: Step 3 said "deploy runs it". Deploy only pulls code (`scripts/deploy.php`: "Pull only"), so the rooms are created by the cron worker within a minute of the flag being on, after any deploy. No SSH needed; `./v3 three-taps seed` remains for a site without the cron.
  - Reuse: `LocalWriteService::createThread` (anonymous thread path, write lock, commit, read-model sync); tag matching copies `ReadModel/TagPage.php`'s `json_each` test.

## Stage 3 - The question page

- Changes:
  - Route `/find-your-people/` in `Application.php`, 404 while `FORUM_THREE_TAPS_ENABLED` is off.
  - `src/ForumRewrite/Http/ThreeTapsPageController.php`: `answersFromQuery()` reads both `ai[]=x&ai[]=y` (the plain form) and `ai=x,y` (the readable address); `resolve()` sends valid answers to the room thread (`/threads/<id>?ai=..&here=..&likes=..`) or returns a short error; `render()` lists the questions and all 35 answer routes (AI set × purpose set → room key, name, thread address) for the script.
  - `templates/pages/three_taps.php`: one plain form with the three questions as checkbox fieldsets and a submit button; an inline script marks the section before paint.
  - `public/assets/three_taps.css` (registered in `TemplateRenderer::PAGE_STYLESHEET_PATHS`): 44 px choices, the picked state, and, with the script, one question at a time.
  - `public/assets/three_taps.js`: Next per question (disabled until the first two have an answer), "Into it" and "Not for me" uncheck each other, and the last Next goes to the room address. `ThreeTaps.finish()` is the hook Stage 4 replaces.
  - `tests/ThreeTapsPageTest.php`.
- Verification:
  - `ThreeTapsPageTest`: hidden with the flag off; the plain form, all 35 routes and the page assets are present; a form submission redirects to the right room with a readable address; "into" + "not" shows the error; both query shapes parse.
  - `./v3 test --smoke ThreeTapsPageTest ThreeTapsRoomsTest ThreeTapsRoomSeederTest FeatureFlagEvaluatorTest PresentationProfileMatrixTest`: 526 run, 526 passed. Full suite not run.
  - `node --check public/assets/three_taps.js`.
  - Phone-width and no-shift checks are done in a browser with Stage 5, when the whole flow runs.
- Notes:
  - Deviation: the page is `/find-your-people/`, not `/start/`, because `/start/` is already the Getting started page on sites that have one. The address matches the button text.
  - Reuse: page template layout, `card`/`stack`/`button-row`, the site's color variables; the pre-paint pattern follows `visitor_intro.php`.

## Stage 4 - Finding your people

- Changes:
  - `public/assets/three_taps.js`: after the last Next, "Finding your people…" lists three lines: the room the answers match (worked out on the page), "Opening <room>" (a real request for the room thread, which also warms the cache), and the room's reply count read from that response. Then the browser goes to the room. A request that fails or passes its 8-second timeout turns its line into "Your room didn't load." with Retry, "Look around the board" and a closed Details naming the step, error, address and timeout.
  - `templates/pages/three_taps.php`, `public/assets/three_taps.css`: the progress area; choice rows laid out left to right; Next rows hidden without the script (the theme's `.button-row` overrode `hidden`).
  - `tests/browser/three_taps.mjs` with `tests/Support/three_taps_browser_fixture.php` (a site with the twelve rooms).
- Verification:
  - `node tests/browser/three_taps.mjs` at 375 × 667 with Chromium: one question at a time, Next disabled until answered, "Not for me" unchecks "Into it", no sideways scroll, the full flow lands on the Human-first Talkers thread with `?ai=mixed,not&here=talk,look&likes=music,ideas`, no page errors; with the room request blocked, the failure line, Retry, board link and closed Details naming "Opening Agent Builders"; without a script, all three questions, no Next buttons, and the submit lands on Quiet Readers. PASS.
  - Screenshots of the AI question and the failure line checked by eye.
- Notes:
  - The browser check needs `playwright-core` (the repo's existing dev dependency); run locally with `node_modules/playwright-core` linked to the installed copy.
  - Production timing of the room request is measured in Stage 7.

## Stage 5 - Landing in the room

- Changes:
  - `templates/partials/three_taps_room.php`, included by `templates/pages/thread.php` after the opening post when the flag is on and the thread has a `room-<key>` tag. The card is in the static HTML, hidden; its inline script shows it before paint only when the address carries answers. It shows the room's one offer, the rooms these answers also fit (each AI answer × each purpose an answer points to, as in `ThreeTapsRooms::alsoFits()`), and, for build or code, "How to contribute code" and "Your key".
  - Offers by room: "Connect your agent" (`/agent/start/`) for Agent Builders; links to Agent Builders and AI Workshop for Careful Builders; "Everything in this room is written by people." for Handmade Builders; "Write it" for Talkers and Collaborators, which fills the thread's existing reply box with a draft from the answers (Collaborators' draft ends "Right now I'm working on "); none for Lookers.
  - `/find-your-people/rooms/<key>` in `Application.php` sends a room link to its thread (404 for an unknown room or with the flag off).
  - `threeTapsEnabled` in `TemplateRenderer`'s shared page data; two `[data-three-taps-room]` rules in `site.css` (the card's `hidden` and link spacing), since the card shows on thread pages that don't load `three_taps.css`.
- Verification:
  - `ThreeTapsPageTest::testRoomThreadCarriesItsOfferOnlyWhileTheFlagIsOn`: the hidden card with its offer and eleven room links, Connect your agent on Agent Builders, the room link redirect, an unknown room, no card with the flag off.
  - `node tests/browser/three_taps.mjs`: after landing, the card shows with Curious Talkers, Curious Lookers and Quiet Readers and no code links; "Write it" fills the reply box with "Hi! AI is mostly not for me. I came to talk and look around. Music and ideas light me up."; nothing is posted before the tap; "Post reply" posts it and the reply shows in the room at once; the same thread without answers shows no card. PASS.
  - `./v3 test --smoke ThreeTapsPageTest ThreeTapsRoomsTest ThreeTapsRoomSeederTest FeatureFlagEvaluatorTest`: 518 run, 518 passed. Full suite not run.
- Notes:
  - Locally a guest's introduction shows at once with the "Pending" pill an unapproved author gets. Whether zenmemes.com shows the same pill is checked in Stage 7.
  - Reuse: the thread page and its reply composer unchanged (the draft goes into its `textarea[name="body"]`); Connect your agent; no follow feature, so Lookers get no offer (Step 3 default).

## Stage 6 - Entry link

- Changes:
  - `templates/partials/visitor_intro.php`: "Find your people" before About while the flag is on. The card's before-paint hiding for known visitors is unchanged.
  - Concepts: new `docs/concepts/three_taps.md`; `visitor_intro.md` and `internal_task_queue.md` updated for the link and the per-minute room check.
- Verification:
  - `ThreeTapsPageTest::testFirstVisitCardLinksTheFlowOnlyWhileTheFlagIsOn`.
  - `./v3 test --smoke BoardListTest PresentationProfileMatrixTest ThreeTapsPageTest` (every test that checks the card): 522 run, 522 passed. Full suite not run.
  - `node tests/browser/three_taps.mjs` now starts on the board and taps the card's link. PASS.
- Notes:
  - Reuse: the existing card and its pre-paint check; no second welcome card.

## Stage 7 - Production check

- Status: pending. Needs PR #618 merged and deployed, `FORUM_THREE_TAPS_ENABLED` turned on in Tools → Feature Flags, and a minute for the cron worker to create the twelve rooms (or `./v3 three-taps seed`).
- Then, on Ilya's iPhone in a private tab: an Into-it builder, a Mixed talker and a Not-for-me looker each land in the right room with the right offer in under a minute, and one introduction posts and shows at once (noting whether it carries the "Pending" pill).

## Completion

- Stages 1–6 built and committed; Stage 7 (production) pending, so the cycle is not complete.
- Feedback items searched (`docs/feedback/items/` for onboarding, first visit, newcomer): none describe this flow; PF-20261201-F01 (guided tour) is nearest and stays separate.
- Full test suite not run (smoke set plus the changed areas only).
