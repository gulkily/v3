> **Feature plan:** [Step 1](./research_on_site_step1_solution_assessment.md) · [Step 2](./research_on_site_step2_feature_description.md) · [Step 3](./research_on_site_step3_development_plan.md)

Debug mode: enabled ([debug log](./research_on_site_debug_log.md))
Effort study: `railspike-effort` / `v3/research_on_site`; [ledger](../effort_ledger/research_on_site.md). Extended estimates: enabled.
**Cycle estimate: 0.50**
Storage changes: none
Status: Step 3 written 2026-12-22; awaiting approval. Built on Approved Step 2, commit 52cd452.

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
- Expected changes: a "Suggest a question" link beside "All discoveries", opening the composer with the tag and a short choices outline (A, B, C) filled in. It works without JavaScript.
- Verification approach: a page test for the link; post one locally and check it appears under `/tags/nextdiscovery`; look at it at phone width in a light and a dark theme.
- Estimate details: driver: one link; uncertainty: composer prefill of the body.
- Risks or open questions:
  - Impact: low; a wrong address opens a blank composer.
  - Early warning / validation: the local post.
  - Mitigation: use the address form `llms.txt` already documents.
- Canonical components/API contracts touched: `templates/pages/discoveries.php`; `/compose/thread?board_tags=`, as "Share a prompt" uses it.

## Stage 3 — A script that says what's next

**Estimate: 0.13**

- Goal: every run picks the same question by rule, not by reading pages and guessing.
- Dependencies: none.
- Expected changes: `scripts/next_question.py`, read-only and standard library only. It lists the threads tagged `#nextdiscovery`, drops the answered ones, and prints the rest in plain `Key: value` blocks: score, age, and state (open, started, or waiting for a like). Highest score first, oldest on ties. A "Started:" reply less than two hours old holds a question. A guest's question with no counted like is waiting. Connection failures and 429s get a few spaced retries, then a clear stop.
- Verification approach: a test against a local server: order, ties, answered, held, expired hold, guest, and a dropped connection.
- Estimate details: driver: the states and their tests; uncertainty: reading the tag page, since there's no plain-text tag list.
- Risks or open questions:
  - Impact: a tag page redesign could break the list.
  - Early warning / validation: the test reads the real template.
  - Mitigation: finding nothing on a page that has threads is an error, not "no questions".
- Canonical components/API contracts touched: `/tags/<tag>` and `/api/get_thread` (`Score-Total`, `Labels`), unchanged. New script because Quill has no tag listing.

## Stage 4 — The new brief

**Estimate: 0.10**

- Goal: any agent can follow one page from question to discovery.
- Dependencies: Stage 3.
- Expected changes: new `docs/agents/research_questions.md`, opening with `Keep open: 3` and `New questions per day: 1`. It covers picking, the "Started:" reply, progress and failure replies that don't give the answer away, the answer with its proof ending in `#discovery`, resuming, and writing a new question. It carries over the current brief's quality bar and safety rules. Add the Research question concept.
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

## Study snapshot

2026-12-22 UTC, Step 3 handoff: **0.50**, scope v3. New understanding: a script to pick questions the same way every time. Stage work 0.12, 0.05, 0.13, 0.10, 0.10, not summed. Same rater, R1/P2.

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-6*
