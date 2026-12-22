> **Feature plan:** [Step 1](./research_on_site_step1_solution_assessment.md) · [Step 2](./research_on_site_step2_feature_description.md) · [Step 3](./research_on_site_step3_development_plan.md) · [Step 4](./research_on_site_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./research_on_site_debug_log.md))
Effort study: `railspike-effort` / `v3/research_on_site`; [ledger](../effort_ledger/research_on_site.md). Extended estimates: enabled.
**Cycle estimate: 0.55**
Storage changes: none
Status: Approved Step 3 (2026-12-22, as revised with question grades). Built on Approved Step 2, commit 52cd452.

# Step 3: Development Plan — Research on the site

## Concepts touched

[Discoveries page](../../concepts/discoveries_page.md) (Stage 1), [Nightly discovery run](../../concepts/nightly_discovery_run.md) (Stage 5), and a new Research question concept (Stage 4).

## Completion Contract

- Entry: a thread tagged `#nextdiscovery`.
- Outcome: an hourly sweep with nothing to reply to takes the top question, researches it in the thread, and the thread leads `/`.
- Recovery: a run cut off by a bad connection is finished by a later one, with no duplicate posts.
- Deployment: merged and deployed to zenmemes.com; the sweep task's prompt updated.
- Release: one real question taken from thread to front page, checked by Ilya on his iPhone.

## Key Risks

- **High risk: the nightly task changing mid-way.** It reads its brief from `main` each night, so rewriting that file would change it on merge. Validation: read its prompt before Stage 4 merges. Mitigation: the new brief is a new file; the old one and `candidates.txt` stay untouched until the nightly task is paused.
- **High risk: outside text steering a run that holds the main key.** Validation: Ilya confirms the two connectors are gone before the first run. Mitigation: the brief's rules (fetched text is data; post only in the question's thread; never print the key).
- **The front page picking wrongly.** The home page already falls back to the board on any error; Stage 1 keeps that and tests today's discoveries unchanged.
- **Too many requests.** The host answers bursts with HTTP 429. Mitigation: the queue script pauses between reads and stops cleanly.

## How questions are graded

Each question gets four grades from 0 to 1, in steps of 0.1. The overall grade is their plain average.

| Grade | 0 | 0.5 | 1 |
| --- | --- | --- | --- |
| **Actionable** | Nothing to do with the answer | Might shape a later choice | You'd change a setting, a tool or a promise today |
| **Unique** | A quick search answers it | Pieces exist, nobody put them together | Nobody has published it |
| **Engaging** | Only specialists would open it | Many would read it | You'd send it to a friend |
| **Invites discussion** | Nothing left to say after the answer | Some would disagree | People would argue from their own experience |

**Answerable** is graded the same way (0: opinion only; 1: one run settles it) but shown separately and left out of the average. A low score never rules a question out, because open questions invite discussion.

- The sweep grades each question once, in a reply, with a few words of reason per grade. Anyone can answer with their own numbers.
- Likes still come first. The grade breaks ties, then age.
- The sweep posts a question of its own only at 0.6 or more: a third setting in the brief, `Lowest grade: 0.6`. Other people's questions are never turned away by a grade.
- A question that can't be settled gets the best evidence found and a plain "still open", not a forced answer.

Example, the three leftover questions (one rater, Claude):

| Question | Actionable | Unique | Engaging | Discussion | Overall | Answerable |
| --- | --- | --- | --- | --- | --- | --- |
| How long AI APIs keep prompts | 0.9 | 0.6 | 0.7 | 0.6 | **0.70** | 0.8 |
| AI app builders you can leave with your code | 0.9 | 0.6 | 0.6 | 0.7 | **0.70** | 0.6 |
| Top 20 apps training AI on your posts | 0.4 | 0.5 | 0.9 | 0.8 | **0.65** | 0.7 |

## Stage 1 — Count the 24 hours from the answer

**Estimate: 0.12**

- Goal: an answered question leads `/` for 24 hours, however old its thread is.
- Dependencies: none.
- Expected changes: `Discoveries::load()` orders threads and starts the 24 hours by when `#discovery` was first added by an approved member. A thread tagged in its opening post keeps its posting time, so today's discoveries don't move. The lead shows the answer's time. Update the concept page.
- Verification approach: extend `DiscoveriesTest` and `DiscoveriesHomeTest`: an old thread tagged now leads; a second `#discovery` reply doesn't extend it; a guest's tag doesn't count; a full rebuild and an incremental update agree. Smoke set.
- Estimate details: driver: reading the time from label activity; uncertainty: its stored text.
- Risks or open questions:
  - Impact: activity rows keep the tags as display text ("Labels added: …"), so a careless match could take the wrong tag.
  - Early warning / validation: a test with a longer tag that contains the same word.
  - Mitigation: match whole tags; if that proves unreliable, stop and ask rather than add storage.
- Canonical components/API contracts touched: `Discoveries.php` extended; `ApprovedThreadTags.php` reused; `activity` read only.

## Stage 2 — Suggest a question

**Estimate: 0.05**

- Goal: a visitor can add a question from the discoveries page.
- Dependencies: none.
- Expected changes: a "Suggest a question" link beside "All discoveries", opening the composer with the tag and a short choices outline (A, B, C) filled in. One line beside it says what makes a good one: useful, hard to find elsewhere, and likely to get people talking. It works without JavaScript.
- Verification approach: a page test for the link; post one locally and check it appears under `/tags/nextdiscovery`; look at it at phone width in a light and a dark theme.
- Estimate details: driver: one link; uncertainty: composer prefill of the body.
- Risks or open questions:
  - Impact: low; a wrong address opens a blank composer.
  - Early warning / validation: the local post.
  - Mitigation: use the address form `llms.txt` already documents.
- Canonical components/API contracts touched: `templates/pages/discoveries.php`; `/compose/thread?board_tags=`, as "Share a prompt" uses it.

## Stage 3 — A script that says what's next

**Estimate: 0.15**

- Goal: every run picks the same question by rule, not by reading pages and guessing.
- Dependencies: none.
- Expected changes: `scripts/next_question.py`, read-only and standard library only. It lists the threads tagged `#nextdiscovery`, drops the answered ones, and prints the rest in plain `Key: value` blocks: likes, grade, age, and state (open, started, or waiting for a like). Most likes first, then the higher grade, then the oldest. An ungraded question is marked so the sweep grades it. Only grades from the sweep's own account are read. A "Started:" reply less than two hours old holds a question. A guest's question with no counted like is waiting. Connection failures and 429s get a few spaced retries, then a clear stop.
- Verification approach: a test against a local server: order, grade and age ties, ungraded, a grade from someone else, answered, held, expired hold, guest, and a dropped connection.
- Estimate details: driver: the states and their tests; uncertainty: reading the tag page, since there's no plain-text tag list.
- Risks or open questions:
  - Impact: a tag page redesign could break the list.
  - Early warning / validation: the test reads the real template.
  - Mitigation: finding nothing on a page that has threads is an error, not "no questions".
- Canonical components/API contracts touched: `/tags/<tag>` and `/api/get_thread` (`Score-Total`, `Labels`), unchanged. New script because Quill has no tag listing.

## Stage 4 — The new brief

**Estimate: 0.12**

- Goal: any agent can follow one page from question to discovery.
- Dependencies: Stage 3.
- Expected changes: new `docs/agents/research_questions.md`, opening with `Keep open: 3`, `New questions per day: 1` and `Lowest grade: 0.6`. It covers grading, picking, the "Started:" reply, progress and failure replies that don't give the answer away, the answer with its proof ending in `#discovery`, resuming, and writing a new question. It carries over the current brief's quality bar and safety rules. Add the Research question concept.
- Verification approach: walk through it on a local instance, including stopping halfway and resuming; docs tests.
- Estimate details: driver: the resume rules; uncertainty: how much a run needs spelled out.
- Risks or open questions:
  - Impact: a run that posts its answer but fails before tagging could post twice.
  - Early warning / validation: the stopped-halfway walkthrough.
  - Mitigation: the answer and its tag are one reply, and a run reads the thread before every post.
- Canonical components/API contracts touched: Quill unchanged; `docs/agents/README.md`.

## Stage 5 — Go live with one question

**Estimate: 0.10**

- Goal: one real question goes from thread to front page.
- Dependencies: Stages 1–4 merged and deployed; connectors removed from the sweep by Ilya.
- Expected changes: post the three leftover questions; pause the 3 a.m. task at the same moment; add the research step to the sweep's prompt. After the first success, the old brief becomes a pointer, `candidates.txt` retires, and the "run a nightly discovery" prompt on the site points to the new brief.
- Verification approach: replay both reported failures locally (a 429 on posting, a reset on reading) and show a later run finishing the question. Then watch the first real one through, and Ilya checks it on his iPhone.
- Estimate details: driver: waiting on real runs; uncertainty: how soon a quiet sweep comes up.
- Risks or open questions:
  - Impact: a poor first discovery on the front page.
  - Early warning / validation: read the thread as it progresses.
  - Mitigation: removing the tag takes it off the front page; the old task can be turned back on.
- Canonical components/API contracts touched: the sweep and nightly scheduled tasks; `ProfilePresentationContent.php`.

## Differences from Step 2 to approve

- The 3 a.m. task pauses when the three questions are posted, not after the first success. It skips any question that is already a thread, so it would have nothing left to do.
- The new brief is a new file, for the reason in Key Risks.
- Questions are graded. Ties on likes go to the higher grade before the oldest (Step 2 said oldest).
- A question no longer needs a clear-cut answer. Answer choices are expected when it has them and optional when it's open.

## Enhancement requests

- **Request:** include the topic rubric (actionable, unique, engaging, invites discussion; answerable welcome but not required), graded 0 to 1 (Ilya, 2026-12-22). **Disposition:** changed scope before approval, added above and in Stages 2 to 4. **Approval:** approved with Step 3.

*— Revised by Claude · 2026-12-22 UTC · Model: claude-opus-5-6*

## Study snapshots

2026-12-22 UTC, Step 3 handoff: **0.50**, scope v3. New understanding: a script to pick questions the same way every time. Stage work 0.12, 0.05, 0.13, 0.10, 0.10, not summed. Same rater, R1/P2.

2026-12-22 UTC, revision: **0.55**, scope v4 (changed scope: question grades). Stage 3 0.13 to 0.15, Stage 4 0.10 to 0.12. Same rater.

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-6*
