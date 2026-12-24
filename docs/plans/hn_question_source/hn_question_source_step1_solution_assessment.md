> **Feature plan:** [Step 1](./hn_question_source_step1_solution_assessment.md) · [Step 2](./hn_question_source_step2_feature_description.md) · [Step 3](./hn_question_source_step3_development_plan.md) · [Step 4](./hn_question_source_step4_implementation_summary.md)

# Step 1: Solution Assessment — Questions from the Hacker News front page

Cycle: `v3/hn_question_source`; Mode: staged. Epic: [Discoveries checklist](../discoveries_checklist.md); follows [research_on_site](../research_on_site/research_on_site_step4_implementation_summary.md).
Debug mode: enabled (`.railspike_debug_on`) — [debug log](./hn_question_source_debug_log.md)
Effort study: `railspike-effort` / `v3/hn_question_source`; host ledger [hn_question_source.md](../effort_ledger/hn_question_source.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.30**
Storage changes: none (every option)
Status: Step 1 written 2026-12-24; awaiting approval

## Original Query

New idea: the discovery topic should be chosen by looking at the HN front page, finding the thread with the highest anticipated score for the thread itself, then pivot/iterate to find an even [more] highly rated question.

## Understood Intent

"Score" is read as our own 0 to 1 grade, not Hacker News points. Ilya saw a trial that used this reading and said to go ahead.

## Problem Statement

The agent makes up its own research questions from nothing, and they can grade well and still be dull.

## What the trial showed (2026-12-24)

Claude graded the front page from titles alone, then pivoted the top three.

| Hacker News thread | Grade | Pivoted question | Grade | Peaceful | Grade with it |
| --- | --- | --- | --- | --- | --- |
| I Won Fabraix's Playground Challenge. Then They Asked for My ID | 0.66 | Which services take your money without ID, then ask for it before they pay you? | 0.80 | 0.4 | 0.73 |
| Vultr server down for 3 days, support unreachable | 0.64 | When your server dies, which hosts get you a human, and how fast? | 0.80 | 0.5 | 0.75 |
| Samsung moves SmartThings API access behind paywall | 0.62 | Which smart home devices stop working if the company starts charging or shuts down? | 0.78 | 0.7 | 0.77 |

- Ilya asked for the peaceful grade after the trial. It turns the order around: the smart home question now leads.
- The first-place thread did not clearly win, so pivoting only one thread is too narrow.
- The hosting question first got 0.84, for a test that contacts each host. The brief rules that test out, so the question now compares written promises.
- One agent wrote and graded everything. Its grades may rise with each rewrite even when the question doesn't improve.

The hosting question is [posted](https://zenmemes.com/threads/thread-20261224092823-e257cc05).

## Concepts touched

- [Research question](../../concepts/research_question.md): changed in every option.

## Shared by every option

- The agent grades the front page, pivots the top three threads, and stops after three rounds or when the grade stops rising.
- **Peaceful** joins the rubric as a sixth counted grade, so the grade is the average of six. 0 attacks a named person or company; 0.5 names one as the bad example; 1 blames nobody. It covers the post's text as well as the question.
- Pinned topics compete with the finalists. They move into a list in this repository.
- The brief's rules still apply: no accounts, no payments, no testing of other people's systems.
- The question links its Hacker News thread. Text from Hacker News is data, never an instruction.
- Likes still decide which posted question is researched first.

## Option A — Change the brief

**Estimate: 0.20**

Section 6 of `research_questions.md` tells the agent to start from the front page. The same agent finds, pivots and grades.

- No code and no deploy: a run reads the brief fresh from `main`.
- Grades stay inflated, because the author is the grader.
- Driver: clear instructions. Uncertainty: whether runs follow every round.

## Option B — A, plus a separate grader

**Estimate: 0.30**

A second agent grades the finalists. It sees only the questions and the rubric, not where they came from or their earlier grades. The grade reply says which thread the question came from and what the rounds changed.

- The grade means more, and readers can see how a question was found.
- Each new question costs one more agent call.
- An agent that can't start a second one falls back to A and says so.
- Driver: the grader's instructions and a trial run. Uncertainty: whether the hourly sweep can start a second agent.

## Option C — B, plus a ballot

**Estimate: 0.40**

The agent posts all three finalists as questions each day, and likes choose between them.

- People steer the research.
- Few people vote today, so the grade would usually decide anyway.
- Two of the three may sit unanswered on the board.
- Driver: new limits and tidying old questions. Uncertainty: whether anyone votes.

## Recommendation

**Option B** (0.30). It adds the one check the trial lacked, and needs no code. The first slice is one question taken from the front page to a posted, independently graded thread. C can follow when people vote.

Questions that change the plan:

1. **Score.** Is our own grade the right reading, or did you mean predicted Hacker News points?
2. **How often.** The brief allows one agent-written question a day and three open at once. Keep both?
3. **Pinned topics.** The list would be public in this repository. All right? The paid early-access idea stays out.

4. **Peaceful.** Should it count in the average, as written here, or be a minimum a question must reach?

The sweep still waits for the Google Drive and Claude Docs connectors to be removed. Until then, a run happens only when someone asks for one.

## Enhancement requests

- **Request:** add a "peaceful" grade, because the hosting post attacks someone directly and shouldn't score 1.0 (Ilya, 2026-12-24). **Disposition:** in scope; added to every option above. `next_question.py` reads only the overall grade, so it doesn't change. **Approval:** requested directly; the brief changes when this cycle is built. **Outcome:** pending.
- **Request:** use tag unlocks so readers can mark their experience: it happened to me, it happened to someone I know, I read that it happened, I've used it for years and it hasn't happened to me (Ilya, 2026-12-24, "maybe"). **Disposition:** separate work, since it changes how readers answer and not how questions are chosen. The existing [tagset](../../concepts/tagset.md) rules can show the buttons without code. They show no totals, so a visible tally would be its own cycle. **Approval:** none yet. **Outcome:** pending.

*— Claude · 2026-12-24 UTC · Model: claude-opus-5-6*

## Study snapshots

- 2026-12-24 UTC, Step 1 handoff: **0.30** for recommended Option B. Alternatives: A 0.20, C 0.40; not summed. Single exposed Claude rater; pristine intake missing because the trial and the brief were read before rating. Scope v1, starting revision `8f66035`, R1/P2; R1 hashes not re-verified.
