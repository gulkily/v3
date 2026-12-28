> **Feature plan:** [Step 1](./toy_discuss_step1_solution_assessment.md) · [Step 2](./toy_discuss_step2_feature_description.md) · [Step 3](./toy_discuss_step3_development_plan.md) · [Step 4](./toy_discuss_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `v3/toy_discuss` (standing P2 enrollment) · [ledger](../effort_ledger/toy_discuss.md)
Extended estimates: enabled

Status: Step 2 approved 2026-12-28. Step 1 approved 2026-12-28 (Option B), commit `c6a8bcfbb`.

Feedback item: PF-20261226-F02

**Cycle estimate: 0.50**

# Step 2: Feature Description: write about a toy, into its thread

Storage changes: none.

## Problem

Someone playing with a toy has a wish or a thought about it, and nowhere to put it. A toy fills the window and has no link to a conversation.

## User stories

- As a visitor playing with the trains, I want to write what I'd like more of without leaving them, so that the thought isn't lost.
- As a visitor, I want to read what others wrote about a toy, so that I can join in.
- As an operator, I want to choose a toy's thread from the site itself, so that no code or setting has to change.
- As the maker of a toy, I want all of this in one thread, so that my agent and I can work from it.

## Core requirements

1. **One thread per toy.** An operator chooses it with the tag `#toy-<name>`, such as `#toy-trains`. Every post from the toy is an ordinary reply in it.
2. **The toy keeps running.** Opening the panel, posting and closing it never reload or pause the toy.
3. **Everyone who can reply on the site can write here**, guests included, under the same rules as in the thread.
4. **Nothing written is lost.** Closing the panel keeps the draft. A failed post stays in the box with the reason and a way to try again.
5. **The toy learns nothing.** It never gets the text, a name or a key, and can't open the panel or post.

A toy with no thread looks as it does today, except that an operator sees "Start its thread" on the Toys page.

## Carried forward from Step 1

Ilya approved without changing these: the button shows on every toy that has a thread; the empty box says "What would you like more of?"; the postbox in the town comes later.

## Delivery scope

Work type: application change, in v3 only. Not included: the postbox, pictures of the toy attached to a post, toys reading site data (`toy_data`), showing the thread's posts inside the toy.

## Completion boundary

- **Normal entry:** the round button under the back button on a toy, and "Discuss" on the Toys page.
- **End-to-end outcome:** on zenmemes.com a visitor opens the train set, writes a wish, posts it, sees "Posted" while the trains still run, and finds it in the thread.
- **Recovery:** with no connection, a named member's post waits in the Outbox and goes out later. A guest's stays in the box, with a message saying so, because the Outbox doesn't take guest posts today.
- **Release condition:** merged and deployed, with a thread tagged `#toy-trains` on zenmemes.com.

## Known user or environment

Ilya plays in the installed app on an iPhone SE (3rd gen).

- **Failure to handle:** the keyboard covers Post or the box on a small screen, or the page zooms.
- **Next action:** both stay in view above the keyboard; the panel closes with ×.
- **Evidence:** the end-to-end outcome replayed on his iPhone. A desktop browser at phone size doesn't count.

## Risks

1. **Posting leaves the page.** The reply form goes to another page after a post, which would reload the toy. v3's way of staying put works only on thread pages. Check first in Step 3. Mitigation: the form reports success to the panel here.
2. **A phone's saved copy hides the button.** A saved toy page is renewed only with a new version of the site or the toy, not when a thread is chosen. Check: choose a thread, then open the toy offline. Mitigation: a changed thread also renews the copy.
3. **The toy's page hides the rest of the site**, and may hide the form's menus and messages too. Check every state of the form in the panel.
4. **More to load on a toy's page.** Signing code loads only when someone starts to write.

## Shared component inventory

- **Choosing the thread:** reuse [`SiteChosenThread`](../../../src/ForumRewrite/Support/SiteChosenThread.php).
- **The form:** reuse the [reply form](../../../templates/partials/reply_form.php), with its own draft, as the [guestbook](../../../templates/pages/guestbook.php) places it. No new form.
- **The toy's page:** extend [`toy.php`](../../../templates/pages/toy.php), [`toy.css`](../../../public/assets/toy.css) and [`toys.js`](../../../public/assets/toys.js). The panel is new, because nothing on the site opens over a full-window frame.
- **Toys page:** extend its [rows](../../../templates/pages/toys.php), beside Update.
- **Starting a thread:** reuse New post with its title and text filled in from the address.
- **Offline:** reuse the [Outbox](../../concepts/outbox.md); extend `saveToy` in the [worker](../../../public/service_worker.js).
- **Errors:** the [failure details](../../concepts/failure_details.md) disclosure.
- **For toy makers:** the [format reference](../../reference/toy_pack.md) asks for 80 by 110 px clear at the top left, not 80 by 60.

## Concepts touched

Extended: [toy pack](../../concepts/toy_pack.md), [site-chosen thread](../../concepts/site_chosen_thread.md), [shared composer](../../concepts/shared_composer.md). None new.

## User flow

1. An operator presses "Start its thread" beside the train set, and posts. The tag is already in the text.
2. A visitor opens the train set and taps the button under the back button.
3. They write, and press Post. The trains keep running.
4. The panel says "Posted", with a link to the thread.
5. Later, others tap "Discuss" on the Toys page and reply there.

## Success criteria

- A post from the toy appears once in the right thread, for a guest and for a named member.
- The toy's clock never jumps or restarts between opening the panel and closing it after a post.
- Closing and reopening the panel, or reloading the page, brings the draft back.
- A named member's post written offline arrives after reconnecting, once.
- On a 375 by 550 px screen the box and Post are both visible with the keyboard open.
- A toy with no thread shows no button. A tag from someone who isn't an operator changes nothing.
- A script in a toy can't open the panel, read it or post. A browser check proves it.

## Study checkpoint

Step 2 handoff, 2026-12-28 UTC, single exposed Claude rater. Scope v1/B. Starting revision `c6a8bcfbb`; R1/P2. Projected total 0.45 → **0.50** (new understanding: posting without leaving the page, and renewing a phone's saved copy).

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

## Approval

2026-12-28: Ilya replied "approved step 2".
