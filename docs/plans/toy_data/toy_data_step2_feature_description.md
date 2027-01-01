> **Feature plan:** [Step 1](./toy_data_step1_solution_assessment.md) · [Step 2](./toy_data_step2_feature_description.md) · [Step 3](./toy_data_step3_development_plan.md) · [Step 4](./toy_data_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/toy_data` ([ledger](../effort_ledger/toy_data.md)), standing enrollment P2
Extended estimates: disabled
**Cycle estimate: 0.50**
Status: approved 2027-01-01 ("approved step 2"), with the assumed answers to the three open questions (one thread; the link says "Start its content thread"; a reply of only tags is not an item). Step 1 approved 2027-01-01 (Option B), commit `ed956c674`.
Storage changes: none.
Feature flag: `FORUM_TOY_DATA_ENABLED`, off until turned on.

# Step 2: Feature Description: site content for a toy

## Problem

A toy can only show what ships in its pack. The Prayer Wheel should turn prayers that people wrote on the site it runs on.

## User stories

- As a visitor, I want to add a prayer by replying in a thread, so that the wheel turns my words too.
- As a visitor, I want the wheel to work with no connection, with the prayers it last had.
- As the operator, I want to choose from the web page which thread a toy reads, and to change it, so that I need no shell.
- As the operator, I want to see what each toy reads, so that no toy reads something I did not choose.
- As a toy's author, I want the content handed to my toy before it starts, so that I write no waiting code.

## Core requirements

1. A pack says that a toy reads a thread: one line in `pack.txt`, `Data: <toy> | thread`. `./v3 toys check` prints it with the tag to use.
2. The operator chooses the thread with the tag `#toy-data-<name>`, in the opening post of a new thread or in a reply in an existing one. Only an operator's tag counts. The newest one wins. Retracting the tagging post takes the thread out.
3. The toy gets the replies of that thread as a list of texts, oldest first, in `window.toyData`, before its own code runs. No names, no dates. The opening post is not in the list, and neither is a reply that holds only tags.
4. Limits: the newest 200 replies, each cut at 2,000 characters, 256 KB in all.
5. Only what a signed-out visitor could read reaches a toy. Retracted and hidden replies never do.
6. The device keeps the last list with the toy. Offline, the toy gets that list.
7. With the flag off, no chosen thread, or no replies, `window.toyData` is `null`. Outside v3 it is `undefined`. A toy must work in both cases.
8. On the Toys page an operator sees, for a toy that reads a thread and has none, a small link that starts one.

## Delivery scope

Work type: application change, in gulkily/v3.

Not in scope: the wheel reading `window.toyData` (gulkily/prayerwheel, checklist item 3). A toy writing to the site. Tags as a source (Step 1, Option A). Several threads for one toy (open question 1). Images.

## Completion boundary

- Normal entry, operator: Toys page, the small link in the toy's row, post the new thread. Or reply `#toy-data-<name>` in an existing thread.
- Normal entry, visitor: reply in that thread, then open the toy.
- End to end: a toy that shows `window.toyData` shows the replies. After a new reply and a reload it shows that one too. With the server gone it shows the last list.
- Recovery: a list that can't be fetched leaves the toy with the kept list, or `null`. The toy still starts. Nothing is shown to the visitor, because the toy has its own content.
- Release: PR, then the flag on for zenmemes.com by the maintainer.

## Known user and environment

Ilya as operator of zenmemes.com, on his iPhone in the installed app and in Firefox.

- What may not match: the installed app keeps toy files in its own cache, and the list is new in it.
- His next action after deploy: turn the flag on, start the thread from the Toys page, reply once, open the wheel. (The wheel shows site prayers only after checklist item 3.)
- Evidence: until item 3, the fixture toy in `tests/fixtures/toy_pack` shows the list; on production his own check waits for item 3.

## Risks

1. **The list goes stale on a device.** Impact: a new prayer does not show until the toy is opened online again. Validation: the browser check reloads after a reply. Mitigation: the toy page fetches the list each time it is online; only offline uses the kept one.
2. **Something private reaches a toy.** Impact: a leak into a sandboxed page that could draw it. Validation: a test with a retracted reply, a hidden reply and a private site. Mitigation: the list is built with the same read a signed-out visitor gets; nothing is added to it.
3. **A long thread slows the toy page.** Impact: a wait before the toy starts. Validation: time the answer for 200 replies in Stage 1. Mitigation: the limits; the toy starts with the kept list if the new one is not there in time.
4. **Text that breaks out of the script it is put in.** Impact: a reply could run as code in the toy. Validation: a reply holding `</script>` in the browser check. Mitigation: the same escaping `withState` uses for `window.toyState`.

## Shared component inventory

- `src/ForumRewrite/ToyPack.php`: extended with the `Data:` line; `scripts/toys_check.php` prints it.
- `src/ForumRewrite/Support/SiteChosenThread.php`, `ToyThread.php`: reused for the tag `toy-data-<name>`; `ToyThread` gains the second label. No second way to choose a thread.
- `src/ForumRewrite/Http/ApiTextController.php` (`get_thread`): its read of a thread's public posts is reused for the list. No second query for "what is public".
- `public/assets/toys.js` (`withState`): extended to put `window.toyData` beside `window.toyState`.
- `public/service_worker.js` (the toy cache, `keepToys`): extended to keep the list with the toy.
- `templates/pages/toys.php`, `public/assets/toys.css`: one more operator-only link in the row's small line, with the look `Start its thread` has. This builds on `toy_row_plain` (PR #810); if that is not merged, this cycle starts from its branch.
- `src/ForumRewrite/FeatureFlags`: one new flag, registered as the others are.
- New, because nothing like it exists: the address that answers a toy's list as plain text, one block per reply.
- `docs/reference/toy_pack.md`, `docs/concepts/toy_pack.md`, `site_chosen_thread.md`, `kept_page_copies.md`: updated.

## User flow

1. The operator opens Toys and, in the Prayer Wheel's row, follows the link that starts its content thread. The new-thread form opens with the toy's name and the tag filled in. He posts it.
2. A visitor opens that thread and replies with a prayer.
3. Anyone opens the toy. It starts with the replies in `window.toyData`.
4. Later, offline, the toy starts with the list the device last had.
5. The operator replies `#toy-data-prayer-wheel` in another thread. From the next visit the toy reads that thread.

## Success criteria

- `./v3 toys check` on a pack with a `Data:` line prints the line and the tag; a `Data:` line for a toy the pack does not have is a named mistake.
- With the flag on and a tagged thread with three replies, the fixture toy shows three texts in order; a retracted one is gone after reload; a tag from a member who is not an operator changes nothing.
- With the server gone, the fixture toy shows the last list.
- With the flag off, `window.toyData` is `null`, and the Toys page has no new link.
- A reply holding `</script><script>` shows as text in the toy.
- The smoke set and the toy tests pass; `toys.mjs` passes in Chrome, Firefox and WebKit.

## Open questions

Each has the answer assumed if you say nothing.

1. "A toy reads one thread: the one an operator tagged last." Assumed: yes, as approved in Step 1. The other way: every thread an operator tagged counts, and the toy gets the newest 200 replies across them. That adds about 0.05 and one decision: how to take a thread out (retract the tagging post, as now).
2. "The operator's link on the Toys page says: Start its content thread." Assumed: yes. It shows only for a toy that reads a thread and has none.
3. "A reply that is only tags is not an item." Assumed: yes, so the operator's tagging reply is not turned as a prayer.

Concepts touched: [toy pack](../../concepts/toy_pack.md), [site-chosen thread](../../concepts/site_chosen_thread.md), [kept page copies](../../concepts/kept_page_copies.md) (all changed), [thread text API](../../concepts/thread_text_api.md) (used unchanged), [feature flags](../../concepts/feature_flags.md) (one added).

## Effort snapshot

2027-01-01: Step 2 handoff **0.50**, scope v2: Step 1's Option B plus the operator link on the Toys page (added after the maintainer asked how an operator tags a thread). R1/P2, single exposed Claude rater.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
