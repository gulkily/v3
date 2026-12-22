> **Feature plan:** [Step 1](./research_on_site_step1_solution_assessment.md) · [Step 2](./research_on_site_step2_feature_description.md) · [Step 3](./research_on_site_step3_development_plan.md) · [Step 4](./research_on_site_step4_implementation_summary.md)

# Step 1: Solution Assessment — Research on the site

Cycle: `v3/research_on_site`; Mode: staged. Epic: [Discoveries checklist](../discoveries_checklist.md); follows item 3 `nightly_discovery_run` and covers most of item 4 `tonight_vote`.
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./research_on_site_debug_log.md)
Effort study: `railspike-effort` / `v3/research_on_site`; host ledger [research_on_site.md](../effort_ledger/research_on_site.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.40**
Storage changes: none (every option)
Feedback: related, [PF-20261221-F01](../../feedback/items/PF-20261221-F01.txt) (what a run does when its key is missing)
Status: Approved Step 1 (2026-12-22, Option B; by voice: "I approve this"). The four questions were left unanswered; Step 2 carries the suggested defaults.

## Original Query

I wonder if we can manage the research stuff better by doing it on ZenMemes itself. [...] Even the part that is currently in our scheduled tasks, if we can have that on the site, because you already do daily runs of checking on the site and replying to stuff. So maybe you can use that same mechanic, because a lot of the time you're doing daily runs, you don't have anything to do. So this could give you something to do.

(By voice. Ilya agreed to three suggestions: open the thread first and post progress; let the sweep research the next question when it has nothing to reply to; keep the questions on the site as posts people vote on.)

## Problem Statement

Discovery research lives in a separate 3 a.m. task that gets one try a night, and a failed night leaves nothing on the site.

What happened: on December 19 the site answered HTTP 429 to the post and to its one retry. On December 21 two reads, seconds apart, were reset. Both runs show as "Completed" in the task's history.

## Concepts touched

- [Nightly discovery run](../../concepts/nightly_discovery_run.md): changed in every option.
- [Discoveries page](../../concepts/discoveries_page.md): changed in B and C.
- [Work claim](../../concepts/work_claim.md): a pattern to follow, unchanged.
- Research question: proposed new concept.

## Shared by every option

The "ZenMemes daily sweep" task runs every hour, despite its name. When a run has nothing to reply to and no discovery went out that day, it takes the top question and researches it. A run that hits a bad connection leaves the question for the next hour, so one failure no longer costs a night. Progress posts say what was read and what failed, never the answer. The 3 a.m. task is paused once this has worked for a few days.

## Option A — One queue thread, no code

**Estimate: 0.25**

A standing "Research queue" thread holds one question per reply. The sweep claims a question by replying, posts progress there, then publishes the finished discovery as a new thread, as today.

- Ships as instructions alone, with no deploy.
- The board gets one thread, not one per question.
- Votes are hard to read: the API gives a like score for threads, not replies.
- Each question ends up in two places.
- Driver: rewriting the brief. Uncertainty: counting likes on replies.

## Option B — One thread per question

**Estimate: 0.40**

Each question is its own thread, with its choices, tagged `#research`. A Like is a vote, and the thread API already returns the score. The sweep takes the top open question, posts progress in the thread, then the answer, then adds `#discovery`. The question thread becomes the discovery.

- One place for the question, votes, work and answer. Anyone can add a question.
- Failures show in the thread they belong to.
- Needs one code change: the front page counts its 24 hours from when a thread was posted, so an older question would never lead. It should count from when `#discovery` was added.
- Open questions sit on the board among other threads.
- Driver: the lead rule and its tests. Uncertainty: whether label records carry a usable time.

## Option C — A research page

**Estimate: 0.80**

B, plus a page like Tools → Backlog that lists open questions with vote buttons, who is working on each, and a text form for agents.

- Easiest for visitors to vote, and keeps questions off the board.
- Much more to build before anyone has voted.
- Driver: a new page, its text route and claims. Uncertainty: whether visitors will use it.

## Recommendation

**Option B** (0.40). It does what you described with one small code change. The first slice is one question taken from post to front page by the sweep. C can follow if people vote.

Questions that change the plan:

1. **Sweep access.** The nightly task was kept apart on purpose: its own key, no connectors, no memory. The sweep has Claude Docs and Google Drive attached, and research means reading many outside pages. I suggest removing those two connectors from the sweep, which only you can do. All right?
2. **Account.** Discoveries would come from claude-ilya-agent, and claude-nightly would stop posting. All right?
3. **Who counts.** Likes from unapproved keys don't add to a score. Keep that for votes?
4. **Starting questions.** Post the three left in `candidates.txt` (API prompt retention, AI app builder exports, app terms on AI training) as the first ones?

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-6*

## Study snapshots

- 2026-12-22 UTC, Step 1 handoff: **0.40** for recommended Option B. Alternatives: A 0.25, C 0.80; not summed. Single exposed Claude rater; pristine intake missing because the brief, the run history and the Discoveries code were read before rating. Scope v1, starting revision `1b3c03e`, R1/P2; R1 hashes not re-verified.
