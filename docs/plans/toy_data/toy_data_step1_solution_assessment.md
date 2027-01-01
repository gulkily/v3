> **Feature plan:** [Step 1](./toy_data_step1_solution_assessment.md) · [Step 2](./toy_data_step2_feature_description.md) · [Step 3](./toy_data_step3_development_plan.md) · [Step 4](./toy_data_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/toy_data` ([ledger](../effort_ledger/toy_data.md)), standing enrollment P2
Extended estimates: disabled
**Cycle estimate: 0.45** (Option B)
Status: approved 2027-01-01 ("approved step 1"), Option B, with the assumed answers to the five open questions
Feedback item: none found in `docs/feedback/items/` (searched "toy", "prayer", "site data")
Epic: item 2 of the [prayer wheel in v3 checklist](https://github.com/gulkily/prayerwheel/blob/main/docs/plans/prayer_wheel_in_v3_checklist.md) in gulkily/prayerwheel; named in [toy packs Step 1](../toy_packs/toy_packs_step1_solution_assessment.md) as the later cycle `toy_data`

# Step 1: Solution Assessment: site content for a toy

## Original Query

Ilya, 2026-12-31, on where the Prayer Wheel's prayers come from:

> The prayers can be saved to a text file, but ultimately the content should come from the v3 content it's part of.

Ilya, 2027-01-01, with the wheel merged and installed as a toy pack:

> continue with integration

## Understood Intent

A toy shows content that people wrote on the site it runs on. The first use: the Prayer Wheel turns the site's prayers, and its own text file is what it uses where there are none.

## Problem

A toy runs in a sandboxed frame. It can't fetch, and it can't read anything of the site's. So the wheel can only turn the prayers that ship in its pack.

## What exists

- The toy page already hands a toy one thing before it starts: `window.toyState`, put in front of the toy's code (`public/assets/toys.js`, `withState`).
- The worker keeps each toy's page and document in a cache of its own, fetched signed out, so toys play offline ([kept page copies](../../concepts/kept_page_copies.md)).
- `pack.txt` is read by `ToyPack`, and `./v3 toys check` prints what a pack declares.
- An operator points a feature at a thread by replying with a tag in it: `#toy-<name>` is each toy's thread today ([site-chosen thread](../../concepts/site_chosen_thread.md), `ToyThread`).
- Threads tagged by an approved member are already selected for the Zen strip and the Prompts page (`ApprovedThreadTags`).
- `/api/get_thread` gives a thread's posts as plain text. Retracted and hidden posts are already left out of public reads.

## The same in every option

- Read-only. A toy gets text. It can't post, and it never sees who is signed in.
- Public content only, read signed out, as the toy's own files are. Retracted and hidden posts never reach a toy. On a private site a toy gets nothing.
- Text only, with limits: at most 200 items, 2,000 characters each, 256 KB in all.
- The worker keeps the last answer with the toy, so the toy has it offline.
- No answer (an old v3, the flag off, nothing written yet, the toy outside v3): the toy uses what it ships with. A toy must work without site content.
- Feature flag: `FORUM_TOY_DATA_ENABLED`, off until turned on.
- The Toys page or `./v3 toys check` says what each toy reads.
- Storage changes: none. The read model already holds threads, replies and tags; the answer is kept in the worker's toy cache.

## Option A: threads with a tag

**Estimate: 0.55**

Storage changes: none.

The pack names a tag (`Data: prayer-wheel | tag | prayer`). Each thread that an approved member tagged `#prayer` gives its opening post. The toy gets them before it starts, as `window.toyData`.

- Pros: a prayer can be any thread on the site. Reuses the approved-member tag rule.
- Cons: one thread per prayer fills the board with short threads. The pack chooses the tag, so two sites can't differ without changing the pack.

## Option B: one thread the operator chooses

**Estimate: 0.45**

Storage changes: none.

The pack says it reads a thread (`Data: prayer-wheel | thread`). The operator replies `#toy-data-prayer-wheel` in the thread to use, as `#toy-<name>` works today. Each reply in that thread is one item. The toy gets them before it starts, as `window.toyData`.

- Pros: prayers stay in one place, one reply each, and the board stays quiet. People add one by replying. The operator picks and can change the thread from the web page. Reuses the site-chosen thread and the thread text read. The same shape fits a sticky-note wall or a guestbook toy later.
- Cons: only one thread per toy. A toy with no chosen thread gets nothing until the operator tags one.

## Option C: the toy asks while it runs

**Estimate: 0.70**

Storage changes: none.

The toy sends a message asking for a tag or a thread, and the page answers, any number of times.

- Pros: the most freedom for a toy; it can ask again for new content.
- Cons: the site can't say in advance what a toy reads, so nothing shows on the Toys page or in the check. Every toy has to handle late and missing answers. More to keep offline.

## Recommendation

**Option B.** It is the smallest whole slice: the operator tags a thread, people reply in it, and the wheel turns their words, offline too. What a toy reads is declared in its pack and chosen by the operator, so it can be shown and checked. Option A's tag source can be added later as a second kind on the same `Data:` line.

This cycle changes v3 only. The wheel reading `window.toyData` is the next small cycle in gulkily/prayerwheel (checklist item 3).

## Open questions

Each has the answer assumed if you say nothing.

1. "Every reply in the chosen thread counts, whoever wrote it." Assumed: yes. The other way: only replies by approved members count.
2. "A toy gets the text of each reply and nothing else: no names, no dates." Assumed: yes.
3. "The opening post of the chosen thread is not an item; it says what the thread is for." Assumed: yes.
4. "The tag is `#toy-data-<name>`." Assumed: yes.
5. "The prayers thread is a different thread from the toy's discussion thread." Assumed: yes.

Concepts touched: [toy pack](../../concepts/toy_pack.md) (changed: toys can be given site content), [site-chosen thread](../../concepts/site_chosen_thread.md) (changed: one more tag), [kept page copies](../../concepts/kept_page_copies.md) (changed: what is kept with a toy), [thread text API](../../concepts/thread_text_api.md) (used unchanged).

## Effort snapshot

2027-01-01: intake and Step 1 handoff **0.45** for Option B (A 0.55, C 0.70; alternatives, not summed), scope v1, starting revision `bca482a05`, R1/P2 (hashes not re-verified). Single exposed Claude rater: the toy page, the worker notes and three concept pages were read before rating, so a pristine intake is missing. The three estimates are first reads of the code, not a costed plan.

*— Claude · 2027-01-01 UTC · Model: claude-fable-5-2*
