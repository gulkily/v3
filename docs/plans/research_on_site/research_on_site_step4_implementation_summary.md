> **Feature plan:** [Step 1](./research_on_site_step1_solution_assessment.md) · [Step 2](./research_on_site_step2_feature_description.md) · [Step 3](./research_on_site_step3_development_plan.md) · [Step 4](./research_on_site_step4_implementation_summary.md)

# Step 4: Implementation Summary — Research on the site

Debug mode: enabled ([debug log](./research_on_site_debug_log.md))
Effort study: `railspike-effort` / `v3/research_on_site`. Entry projection **0.55** reaffirmed 2026-12-22 (Approved Step 3, `90b1b0b`). Original stage work: 0.12, 0.05, 0.15, 0.12, 0.10. Rater: Claude, exposed.
Storage changes: none
Branch: `feat/research-on-site`

## Stage 1 - Count the 24 hours from the answer

- Changes:
  - `Discoveries::load()` orders discoveries, and starts the 24 hours, from the first post by an approved member that gives the tag. A tag in the opening post keeps the thread's posting time, so today's discoveries don't move.
  - The home page shows that time on the lead. Concept page updated.
- Verification: `./v3 test DiscoveriesTest DiscoveriesHomeTest`: 14 of 14. New cases: an old question answered now leads; a later `#discovery` reply doesn't extend it; a pending member's tag, a longer tag (`#discovery-ideas`) and a mention in a sentence don't count.
- Notes:
  - In-scope refinement: the time comes from the posts, not the `activity` rows the plan named. An activity row is written only for whoever adds a tag first, so a guest's early tag would have hidden the approved member's. Posts also avoid matching display text.
  - Full rebuild and incremental update were not compared separately: both fill the same `posts` rows, and nothing new is stored.
  - Retrospective stage work: 0.10.

## Stage 2 - Suggest a question

- Changes: a "Suggest a question" link at the foot of the discoveries page, with one line on what makes a good one. It opens the composer with the `nextdiscovery` tag, "Who it helps:" and A, B, C.
- Verification: `./v3 test DiscoveriesHomeTest` 8 of 8, following the link into the composer. Looked at in Chromium at 375 px in Gloss and Gloss Dark. A guest post with the tag, made on a local copy, showed on `/tags/nextdiscovery`.
- Notes: a plain link, so it works without JavaScript. The link shows only while the discoveries page does. Retrospective stage work: 0.05.
