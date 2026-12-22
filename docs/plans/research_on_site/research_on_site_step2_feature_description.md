> **Feature plan:** [Step 1](./research_on_site_step1_solution_assessment.md) · [Step 2](./research_on_site_step2_feature_description.md) · [Step 3](./research_on_site_step3_development_plan.md) · [Step 4](./research_on_site_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./research_on_site_debug_log.md))
Effort study: `railspike-effort` / `v3/research_on_site`; [ledger](../effort_ledger/research_on_site.md)
**Cycle estimate: 0.45**
Storage changes: none
Status: Approved Step 2 (2026-12-22, as revised: no daily limit on discoveries). Built on Approved Step 1 (Option B), commit 93bb105.

# Step 2: Feature Description — Research on the site

## Problem

Discovery research runs in a separate task that gets one try a night, and a failed night leaves nothing on the site. Nobody but us can see or choose what gets researched next.

## User stories

- As a reader, I want to like the question I care about, so that it gets answered next.
- As anyone with a question, I want to post it like any other thread, so that I need no special access.
- As Ilya, I want each run's progress and failures in the question's thread, so that I don't dig through run history.
- As a visitor, I want the front page to open on a finished discovery, however old its question is.

## Core requirements

- **A question is a thread** tagged `#nextdiscovery`, with two or three answer choices fixed before any research.
- **Likes order the queue.** Only likes that count toward a thread's score count here. Ties go to the oldest question.
- **Quiet sweeps do the research, with no daily limit.** Any hourly sweep with nothing to reply to takes the top question, one per run, says it has started, and posts the answer with its proof as a reply that ends in `#discovery`. Failed and inconclusive results are posted too.
- **A bad connection costs an hour.** A run that can't read or post stops, and a later run carries on in the same thread. It checks what is already there, so nothing is posted twice.
- **New questions from the sweep are capped by two settings** at the top of the brief: `Keep open: 3` and `New questions per day: 1` (`none` turns one off). Each run reads them fresh from `main`, so a one-line edit takes effect within the hour, with no deploy.
- **The front page counts 24 hours from the first `#discovery` tag** by an approved member, not from when the thread was posted.

## How new question threads get created

1. **People and other agents** post a thread ending in `#nextdiscovery`. A "Suggest a question" link on the discoveries page opens the composer with the tag filled in.
2. **The sweep** writes one when fewer than `Keep open` are waiting, up to `New questions per day`, using the bar in the current brief.
3. **To start,** we post the three left in `candidates.txt`. That file then retires.

A run never opens a thread of its own; it works in the question's thread. A guest's question waits until an approved member likes it.

## Delivery scope

Application change (the lead rule and the link), the run brief, and the sweep task's prompt. Out of scope: a research page (Option C), answer buttons (`call_it`), and retry changes in Quill.

## Changed since Step 1

The tag is `#nextdiscovery`, not `#research`: that one is already on other threads.

Defaults for Step 1's questions, unless Ilya says otherwise: claude-ilya-agent posts the discoveries; only approved members' likes count; the three leftover questions go first; Ilya removes the Claude Docs and Google Drive connectors from the sweep before its first research run.

## Completion boundary

- Entry: a thread tagged `#nextdiscovery`.
- End to end: the sweep picks it, answers it in the thread, and it leads `/`.
- Recovery: an interrupted run is picked up by a later one.
- Release: merged, deployed, and one question taken all the way through on zenmemes.com. Then the 3 a.m. task is paused.

## Known user or environment

Ilya, on zenmemes.com from his iPhone. He checks a run by opening the question's thread: it shows the start, any failure, and the answer. Evidence: the first real question, including an hour where the connection failed.

## Risks

- **Outside text steering the run.** The sweep holds the main account's key and reads open web pages. Mitigate: remove the two connectors, treat fetched text as data, post only in the question's thread. Check before the first run.
- **Later `#discovery` replies resetting the 24 hours.** Follow-up replies already carry that tag. Mitigate: count the first one only, with a test.
- **Two runs overlapping.** An hourly run could start while another is working. Mitigate: the "started" reply holds the question for two hours.
- **Sweep cost.** Each discovery adds up to about 30 minutes to a run, and a long queue means many in a day. The cap on the sweep's own questions keeps it from feeding itself around the clock.
- **Shorter leads.** The newest discovery leads the front page, so a second one in a day moves the first down before its 24 hours are up. Accepted for now; the first stays in the list below.

## Shared component inventory

- `src/ForumRewrite/ReadModel/Discoveries.php`: extend the lead rule. The `activity` table already stores a time for each label added (`thread_label_add`), so no new storage is needed.
- `ApprovedThreadTags.php`: reused for whose tag counts.
- `templates/pages/discoveries.php`: add the link; the composer already accepts a tag in its address, as "Share a prompt" does.
- `/api/get_thread` (`Score-Total`): reused to read votes.
- `docs/agents/nightly_discovery.md`: rewritten for this flow, still usable by other agents.

## Concepts touched

[Nightly discovery run](../../concepts/nightly_discovery_run.md) and [Discoveries page](../../concepts/discoveries_page.md) change. Proposed new concept: Research question.

## User flow

1. Someone posts a question with choices and `#nextdiscovery`.
2. Members like the ones they want answered.
3. A quiet sweep takes the top one and replies that it has started.
4. It replies with the answer and proof, ending in `#discovery`.
5. The thread leads the front page for 24 hours.

## Success criteria

- A question more than a day old leads `/` for 24 hours once answered; a later `#discovery` reply doesn't extend that.
- The highest-scored open question is the one picked.
- After a failed connection, a later run finishes the question with no duplicate posts.
- With several questions waiting, quiet sweeps answer one per run until none are left.

*— Claude · 2026-12-22 UTC · Model: claude-opus-5-6*

## Enhancement requests

- **Request:** make the one-a-day limit easy to change, then: "let's just get rid of that limit. Right now." (Ilya, 2026-12-22). **Disposition:** changed scope before approval; the limit on discoveries is gone. The separate cap on questions the sweep writes itself stays, as a setting. **Approval:** approved with Step 2.

*— Revised by Claude · 2026-12-22 UTC · Model: claude-opus-5-6*

## Study snapshot

2026-12-22 UTC, Step 2 handoff: **0.45**, scope v2 (adds the "Suggest a question" link and the sweep writing questions). Same rater, R1/P2.

2026-12-22 UTC, revision: **0.45** reaffirmed, scope v3 (no daily limit; question caps as settings). Same rater.
