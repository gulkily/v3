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

## Stage 3 - A script that says what's next

- Changes: `scripts/next_question.py`, listed in `scripts/README.md`. Prints `Next:`, how many are open, how many the runner asked in the last day, and each question's state, likes, grade and age.
- Verification: `./v3 test NextQuestionScriptTest ScriptsIndexTest`: order and ties, answered, held and lapsed starts, guest and pending askers, a dropped connection, a 429, a site that stays unreachable, changed markup, and the site's own tag page and thread text. Read-only run against zenmemes.com: no questions yet, exit 0.
- Notes:
  - Added states the plan didn't name: `unfinished` (a start that lapsed or was stopped) and `skipped`. Without `skipped`, a question that can't be researched would hold the top of the queue for good.
  - Any page it can't read means no list at all, since a partial list could pick the wrong question.
  - Two `ScriptsIndexTest` tests already failed on `main` (`render_definitions.php` was unlisted); fixed in a separate commit.
  - Retrospective stage work: 0.15.

## Stage 4 - The new brief

- Changes: `docs/agents/research_questions.md`, opening with the three settings; an entry in `docs/agents/README.md`; the [Research question](../../concepts/research_question.md) concept.
- Verification: one question walked through on a local copy with a throwaway approved key: posted, graded, started (held), stopped (picked again), started again, answered. It then led `/` with the answer's time, and left the queue.
- Notes:
  - The old brief and `candidates.txt` are unchanged, so the 3 a.m. task behaves as before when this merges.
  - Findings aren't kept between runs, since progress replies can't give the answer away. The brief therefore has a finished run keep trying to post for about 15 minutes.
  - A third start posts an inconclusive answer, so one stubborn question can't hold the queue.
  - Retrospective stage work: 0.12.

## Checks before the pull request

- Smoke set plus the new, changed and docs tests: 599 run, 596 passed, 3 failed. The same three failed on the base commit `1b3c03e`. The full suite was not run.
- All three are fixed in their own commit and pass: `DocsPublicationFlowTest` (two tests) copied the app without `resources/`, which now holds `nav.txt`; `PresentationProfileMatrixTest` expected the markup from before the loose-elements change.

## Enhancement requests

- **Request:** add a "surprising" grade, because questions with predictable answers scored fine and were still boring (Ilya, 2026-12-22). **Disposition:** in-scope refinement of the approved rubric: a fifth counted grade, so the overall is the average of five. Changed in the brief, the concept page and the "Suggest a question" line; the script reads only the overall grade, so it didn't change. **Approval:** requested directly. **Outcome:** `./v3 test DiscoveriesHomeTest NextQuestionScriptTest` passes.
- With the fifth grade, the three leftover questions come to 0.66 (AI APIs keeping prompts, surprising 0.5), 0.66 (AI app builders, 0.5) and 0.58 (top 20 apps, 0.3). One rater, Claude.

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-6*

## Stage 5 - Go live with one question

Not started. It needs this branch merged and deployed, and Ilya to remove the Claude Docs and Google Drive connectors from the sweep. The two reported failures (a 429 on posting, a reset on reading) are covered by script tests and the stop-and-resume walkthrough; the full replay stays open for this stage.
