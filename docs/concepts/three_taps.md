# Three Taps

Purpose: Get a new visitor from the board to a room of people who answered like them in under a minute, with nothing to set up.
Scenario: a fresh browser taps "Find your people" on the [visitor intro](visitor_intro.md), answers three questions one at a time (how they feel about AI, why they're here, what lights them up; all but "Into it" with "Not for me" can combine), watches "Finding your people…" open their room, and lands in one of twelve room threads with one offer, the rooms they also fit and, for builders, links to contributing code. "Write it" puts a draft introduction in the thread's reply box; nothing posts until they tap Post reply.
Sources: [questions and rooms](../../resources/three_taps.txt), [assignment](../../src/ForumRewrite/Support/ThreeTapsRooms.php), [room threads](../../src/ForumRewrite/Support/ThreeTapsRoomSeeder.php), [page](../../src/ForumRewrite/Http/ThreeTapsPageController.php), [page script](../../public/assets/three_taps.js), [room card](../../templates/partials/three_taps_room.php), [plans](../plans/three_taps/three_taps_step3_development_plan.md).

Behind `FORUM_THREE_TAPS_ENABLED` (off by default). Rooms are ordinary threads tagged `room-<key>`, posted by the site's anonymous author; while the flag is on, each cron run of the [internal task queue](internal_task_queue.md) creates any that are missing (`./v3 three-taps seed` does it by hand). The answers live only in the room's address (`?ai=mixed,not&here=talk,look&likes=ideas`); the room card's inline script reads them before paint, so the thread's HTML is the same for everyone. Without a script, `/find-your-people/` is one form that redirects to the room.

*— Claude · 2026-12-10 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
