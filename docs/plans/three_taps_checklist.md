# Three Taps checklist

Coordination record for Three Taps: a newcomer answers three one-tap questions and lands, within a minute, in a live thread of people who answered the same way. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-12-08. Approver: Ilya.

## Resume here

Next: item 1 `three_taps` (staged), Step 4 Stage 7: merge, deploy, flag on, iPhone check. Branch `three-taps` from `main`. Last session: 2026-12-09.

## Items

- [ ] **1. `three_taps`** (staged) — the flow: three taps, a real "finding your people" step, landing in the archetype thread, one archetype-chosen action. [Step 1](./three_taps/three_taps_step1_solution_assessment.md)
  - Status: Step 1 approved 2026-12-09 (commit `c1329f7`); [Step 2](./three_taps/three_taps_step2_feature_description.md) approved 2026-12-09; [Step 3](./three_taps/three_taps_step3_development_plan.md) approved 2026-12-09 with its default answers to the open questions; Step 4: Stages 1–6 built (PR #618); Stage 7 (production check) pending.
- [ ] **2. `three_taps_starter_content`** (staged) — a starter content package shipped with the feature: the durable top-level post, the twelve archetype descriptions and starter posts. Not site-specific, seeded as real posts before the first visitor, replaceable by a site later.
  - Status: not started.
- MVP line: items 1–2.
- [ ] **3. `subthreads`** (staged) — a reply can become a top-level thread, as on peekaboo.ru. Then the twelve archetype threads sit under one parent, which makes them easier to manage.
  - Status: not started.
- [ ] **4. `three_taps_guest_key`** (one-shot or staged) — Step 1 Option C: a browser key prepared on the first tap, so the visitor returns as the same person and replies reach them through Unread.
  - Status: not started.

## Decisions so far

- Three questions: relationship to AI; why you're here (build, talk, look around); what lights you up (music, code, ideas). (2026-12-08)
- AI answers must be balanced, not two positives and a negative; mockups use "Into it / Mixed feelings / Not for me" until the wording is picked. (2026-12-08)
- "Mixed feelings" can be picked with "Into it" or "Not for me"; why you're here and what lights you up are multiple choice. (2026-12-08)
- No starter posts in the rooms for people not into AI. (2026-12-08)
- No starter posts in the "Mixed feelings" rooms either; only the four "Into it" rooms get them. (2026-12-09)
- ~~Nine main archetypes (AI relationship × why you're here); interest is the sub-archetype. (2026-12-08)~~ Superseded by twelve below.
- Twelve rooms: AI in three groups (into it, mixed, not for me; "mixed" beside a firm answer softens it) × purpose in four (builders, collaborators, talkers, lookers). Interests and an added "mixed" are sub-types. Table in Step 1. (2026-12-09)
- Visitors land in their archetype's thread first; one tailored offer follows; nothing posts without their tap. (2026-12-08)
- Picking build or code counts as technical; only those visitors see the repo, PRs and keys. (2026-12-08)
- Starter posts ship as a content package with the feature, become real posts, and can be replaced later. (2026-12-08)
- The top-level post is durable, so it stays small: the feature's name, a short intro paragraph and a blessing. (2026-12-08)
- Lookers get no offer (no follow feature exists); room threads are posted by the site's anonymous author. (Step 3 defaults, approved 2026-12-09)
- Posting before having an account: whatever the server is set up for. (2026-12-08)

## Open questions

1. Until subthreads exist, how do the twelve archetype threads hang together: one hub thread that links them, or twelve separate threads? (items 2, 3)
2. Does the top-level post use the name "Three Taps", or a name for the room the visitor lands in? (item 2)
3. How does a site replace the starter package, and what happens to already-seeded posts when it does? (item 2)
4. ~~With multiple answers, which room does a visitor land in?~~ Settled by the twelve-room table (2026-12-09).
5. ~~Do "Mixed feelings" rooms get starter posts?~~ No (2026-12-09).
6. ~~Final wording of the AI answers.~~ Step 3 approved with the default "Into it / Mixed feelings / Not for me" (2026-12-09).
