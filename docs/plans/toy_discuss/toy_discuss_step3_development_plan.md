> **Feature plan:** [Step 1](./toy_discuss_step1_solution_assessment.md) · [Step 2](./toy_discuss_step2_feature_description.md) · [Step 3](./toy_discuss_step3_development_plan.md) · [Step 4](./toy_discuss_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `v3/toy_discuss` (standing P2 enrollment) · [ledger](../effort_ledger/toy_discuss.md)
Extended estimates: enabled

Status: Step 3 approved 2026-12-28. Step 2 approved 2026-12-28, commit `cef8576be`.

Feedback item: PF-20261226-F02

**Cycle estimate: 0.55**

# Step 3: Development Plan: write about a toy, into its thread

Storage changes: none. The thread is found from its tag, as the support wall's is. Drafts and unsent posts use the browser storage they use today.

## Found while planning

1. **A guest's post can wait in the Outbox too.** Step 2 says it can't. In the code, the Outbox refuses only "Post anonymously" and posts with an image or audio. A guest's ordinary Post is signed with a key made in their browser, and is queued like a member's. So the recovery is better than Step 2 promised. Stage 1 confirms it by running it.
2. **"Post anonymously" always leaves the page**, because it is sent as a plain form. The panel leaves that one menu item out. A guest can still post as a guest, and the thread still offers it.
3. **Post does the same if it is pressed before the signing code has loaded.** The panel keeps Post off until it is ready.
4. **A saved toy page lacks the signing files.** They are named in a script, where the worker doesn't look, so a post written offline would fail. Stage 5 names them in the page.

## Completion Contract

- **Normal entry:** the round button under the back button on a toy with a thread; "Discuss" on its row on the Toys page.
- **End-to-end outcome:** on zenmemes.com a visitor opens the train set, writes, posts and sees "Posted" while the trains run. The post is in the thread once.
- **Required recovery:** a failed post stays in the box with the reason and can be sent again. A post written offline waits in the Outbox and arrives once. An image, or audio, stays in the box with a message.
- **Deployment and external verification:** merged and deployed; an operator starts the thread; Ilya replays the outcome on his iPhone SE in the installed app. Until then that is reported unverified.
- **Release condition:** the above, and a toy with no thread behaves as it does today.

## Key Risks

1. **High risk: a post sent twice, or a draft lost.** Impact: someone's words. Early validation: Stage 1. Mitigation: the form's own sending code stays as it is; only the last step, going to another page, changes.
2. **High risk: a toy reaching the panel.** Impact: a toy posts as the reader. Early validation: Stage 4's browser check, with a toy that tries. Mitigation: the panel is outside the frame, and the page listens to nothing new from it.
3. **The keyboard hides the box on a small phone.** Early validation: Stage 4 at 375 by 550 px, then the iPhone. Mitigation: on a phone the panel opens at the top, not at the bottom as in the mockup.
4. **Other reply forms change.** Impact: replying anywhere on the site. Mitigation: nothing changes for a form unless its page asks to stay.

## Stage 1

**Estimate: 0.08**

- Goal: settle that a reply can be posted, or queued, from a toy's page without leaving it.
- Dependencies: none.
- Expected changes: none kept. A trial reply form on the toy page, and a short decision note in this plan.
- Verification approach: Chromium and WebKit. Post as a guest and as a named member; post with the server stopped, then started. Count the posts in the repository, and check the toy's clock never restarts.
- Estimate details: driver: the reply form on a page that isn't a thread; uncertainty: the guest's first post, which also makes a key.
- Risks or open questions:
  - Impact: decides Stages 3 and 5.
  - Early warning / validation: the page reloads, or the queued post fails to send.
  - Mitigation: if a guest can't be queued, Step 2's wording stands and the panel says so.
- Canonical components/API contracts touched: [`browser_signing.js`](../../../public/assets/browser_signing.js), [`outbox_compose.js`](../../../public/assets/outbox_compose.js) (read only).

## Stage 2

**Estimate: 0.12**

- Goal: a toy has a thread, and the Toys page leads to it. Useful by itself.
- Dependencies: none.
- Expected changes: a small `ToyThread::resolve(slug)` for the tag `toy-<slug>`, with no fallback. The Toys page shows "Discuss (12)", or for an operator only, when there is no thread, "Start its thread". That opens New post with the toy's name as title and `#toy-trains` in the text. The same page goes to everyone; the operator's part is shown before paint, as Update is.
- Verification approach: `ToysPageTest` and a new `ToyThreadTest`: no thread, an operator's tag, someone else's tag, a newer tag, a retracted thread.
- Estimate details: driver: following `ReportThread`; uncertainty: low.
- Risks or open questions:
  - Impact: one lookup for each toy on the page.
  - Early warning / validation: time the page with ten toys.
  - Mitigation: the lookup is already remembered for each version of the site's content.
- Canonical components/API contracts touched: reuse [`SiteChosenThread`](../../../src/ForumRewrite/Support/SiteChosenThread.php); extend [`ToysPageController`](../../../src/ForumRewrite/Http/ToysPageController.php), [`toys.php`](../../../templates/pages/toys.php), [`toys.css`](../../../public/assets/toys.css).

## Stage 3

**Estimate: 0.08**

- Goal: a page can keep its reader after a reply is posted.
- Dependencies: Stage 1.
- Expected changes: after a successful post, and before going to another page, the form announces it. A page that answers "I'll take it from here" keeps the reader; the form then clears its text, draft and attachment, and is ready for another. With no answer, everything is as today. The shared form gets an option to leave out "Post anonymously".
- Verification approach: tests for both answers, for a text and an image reply; the existing composer and guestbook browser checks.
- Estimate details: driver: two places that go to another page; uncertainty: states left over from the first post.
- Risks or open questions:
  - Impact: every reply form.
  - Early warning / validation: the guestbook and thread checks.
  - Mitigation: one announcement in one place, ignored by default.
- Canonical components/API contracts touched: extend [`browser_signing.js`](../../../public/assets/browser_signing.js), [`composer.php`](../../../templates/partials/composer.php), [`reply_form.php`](../../../templates/partials/reply_form.php).

## Stage 4

**Estimate: 0.15**

- Goal: write about a toy without leaving it.
- Dependencies: Stages 2 and 3.
- Expected changes: on a toy with a thread, a second round button, and a panel with the toy's name, the reply form ("What would you like more of?"), Post, "Read the thread (12)" and ×. The panel has its own draft for each toy. The rest of the toy stays usable while it is open. After a post it says "Posted", with a link. On a phone it opens at the top.
- Verification approach: extend [`toys.mjs`](../../../tests/browser/toys.mjs): post, close, reopen, reload with a draft, a failed post, a second post; a toy that tries to open the panel, read it or post. Look at every state of the form in Gloss, Gloss Dark and one pixel-art theme, at 1280 by 800 and 375 by 550. Run it with the real train set.
- Estimate details: driver: the form's menu, status and name field on a page that hides the rest of the site; uncertainty: themes that restyle cards and buttons.
- Risks or open questions:
  - Impact: a form state that can't be seen.
  - Early warning / validation: the list of states above.
  - Mitigation: the panel's own rules in `toy.css`, which only this page loads.
- Canonical components/API contracts touched: extend [`toy.php`](../../../templates/pages/toy.php), [`toy.css`](../../../public/assets/toy.css), [`toys.js`](../../../public/assets/toys.js); reuse the reply form. The panel is new, as Step 2 explains.

## Stage 5

**Estimate: 0.10**

- Goal: it works on a saved toy, with no connection.
- Dependencies: Stage 4.
- Expected changes: the toy's page names the signing files so the worker keeps them, without running them until someone writes. The Toys page names each toy's thread, and the worker renews a saved toy page when that changes. The toy's own large document is not fetched again.
- Verification approach: choose a thread after the toy was saved, stop the server, open the toy: the button is there. Write and post; start the server; the post arrives once, as a guest and as a member. The worker tests in `ToysPageTest`.
- Estimate details: driver: what the worker keeps; uncertainty: WebKit.
- Risks or open questions:
  - Impact: toys that stop opening offline.
  - Early warning / validation: the existing offline checks in `toys.mjs`.
  - Mitigation: the new files are kept apart from the toy, so a toy still opens if one is missing.
- Canonical components/API contracts touched: extend `listedToys` and `saveToy` in the [worker](../../../public/service_worker.js); reuse the [Outbox](../../concepts/outbox.md).

## Stage 6

**Estimate: 0.07**

- Goal: records, and the change delivered.
- Dependencies: Stages 2 to 5.
- Expected changes: concept entries for [toy pack](../../concepts/toy_pack.md), [site-chosen thread](../../concepts/site_chosen_thread.md) and [shared composer](../../concepts/shared_composer.md); the [format reference](../../reference/toy_pack.md) asks for 80 by 110 px clear; the feedback item; the Step 4 summary; the PR.
- Verification approach: the smoke set, the tests above, the final diff read through. The full suite is not run.
- Estimate details: driver: three concepts and one reference; uncertainty: low.
- Risks or open questions: a toy already using the space under the back button. The train set doesn't.
- Canonical components/API contracts touched: documentation only.

## Stage 7

**Estimate: 0.03**

- Goal: it works for Ilya on zenmemes.com.
- Dependencies: Stage 6, merged by Ilya.
- Expected changes: none in code. Deploy, then an operator starts the train set's thread.
- Verification approach: Ilya writes from the train set on his iPhone SE, online and in airplane mode, with the box and Post in view above the keyboard.
- Estimate details: driver: a real phone; uncertainty: Safari's keyboard.
- Risks or open questions: a desktop browser doesn't stand in for this. If it fails, the button can be taken away by retracting the tag, without a deploy.
- Canonical components/API contracts touched: none.

## Concepts touched

Extended: toy pack, site-chosen thread, shared composer. None new.

## Study checkpoint

Step 3 handoff, 2026-12-28 UTC, single exposed Claude rater. Scope v1/B. Starting revision `cef8576be`; R1/P2. Projected total 0.50 → **0.55** (new understanding: signing files for a saved toy, and Post held until signing is ready). Stage estimates are judged separately and don't add up to the total.

*— Claude · 2026-12-28 UTC · Model: claude-opus-5-6*

## Approval

2026-12-28: Ilya replied "approved step 3", to a request to build stages 1 to 6 on a branch and open a PR.
