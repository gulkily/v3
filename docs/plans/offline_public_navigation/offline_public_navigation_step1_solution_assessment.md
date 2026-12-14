> **Feature plan:** [Step 1](./offline_public_navigation_step1_solution_assessment.md) · [Step 2](./offline_public_navigation_step2_feature_description.md) · [Step 3](./offline_public_navigation_step3_development_plan.md) · [Step 4](./offline_public_navigation_step4_implementation_summary.md)

Status: parked: device-first and local-first work may cover it (triage 2026-12-14). Brought to main from branch `feat/offline-public-navigation` on 2026-12-14.

Debug mode: enabled\
Effort study: railspike-effort / v3/offline_public_navigation · [ledger](../effort_ledger/offline_public_navigation.md)\
Extended estimates: enabled\
**Cycle estimate: 0.85**

Approval received on November 29, 2026 (America/New_York): “approved step 1, please implement it with the other pages in mind”. Option A proceeds as the first release. Step 2 will define the shared behavior future routes can reuse.

## Original Query

> Please work on this v3 backlog item as one Railspike cycle, one-shot or staged as AGENTS.md says.
>
> Repository: https://github.com/gulkily/v3
>
> Work in a clone of the repository and open the pull request yourself. Please don't give me patch files or pasted code. If you can't clone or push, stop before writing code and tell me what to connect.
>
> Read first:
> - docs/agents/backlog_to_pr.md
> - docs/feedback/items/PF-20261111-F13.txt
>
> Begin now. If you go staged, wait for my approval of each step. Go all the way to an open pull request, or as close as you can get.

## Understood Intent

PF-20261111-F13 asks for the rest of the site to work offline. The six linked November 5 posts repeat the same notes without naming another destination. The [one follow-up](https://zenmemes.com/posts/reply-20261106151455-c7a7c3de) discusses offline compose and the banner. Those have separate items, as do the Like jump and image presentation. The current worker already serves Board, saved threads, Tags, compose, Offline Reading, and Outbox when disconnected.

## Problem statement

Readers can open individual saved discussions offline, but the public Recent feed currently needs a connection.

## Option A — Open Recent from the saved archive

**Estimate: 0.85**

Start with one page at the usual Recent address. Show up to 50 eligible saved posts and replies newest first. Each item opens the relevant saved thread at that post.

- Gives people a place to catch up without visiting Recent in advance.
- Uses the public archive, its freshness indicator, and the saved-thread reader. Keep the installed-app launch behavior in the verification matrix.
- Recent has stricter eligibility than the current snapshot guarantees. Preserve the live feed's exclusions and avoid guessing when an older archive lacks eligibility information.
- One page keeps the first release bounded. Deep page links can offer the saved first page and a reload after reconnection.

## Option B — Save the last public Recent page visited

**Estimate: 0.55**

Keep one deliberately public online first page for later viewing. Show when the copy was saved and offer reconnection for further pages.

- Preserves more of the online presentation and starts with the online feed's exact post selection.
- Requires a prior Recent visit, a verified public response, and a stale-content indicator. A saved page may link to posts outside the saved archive.
- Adds a second content copy with its own freshness and removal behavior.

## Option C — Add several public routes in one cycle

**Estimate: 1.70**

Bring Recent, Calendar, Gallery, and saved-content search into the offline reader together.

- Covers more ways people browse and provides a common pattern for unavailable pages.
- Dates, media, and search each add data, compatibility, and recovery decisions. A reviewable rollout would split these into separately usable slices.

## Recommendation

Approve Option A as the first slice. Verify the normal Recent link, a disconnected reload, a click to the exact saved reply, and a return to the live feed after reconnecting. A missing or incompatible archive should offer a clear recovery path. Track the remaining destinations against the [offline roadmap](https://github.com/gulkily/v3/blob/1e67d1b7524b3919a2838ac6809d7f7ac8688414/docs/plans/backlog/offline_support_extended_roadmap.md) and keep the parent backlog item open after this slice.

## Concepts touched

- Recent conversation changes in A, B, and C.
- Public offline reader is a proposed inventory entry. A and C extend the worker and existing reader. B would use the worker's page-copy facilities.
- Outbox remains a regression check. C also touches Calendar and image serving.

## Study history

2026-11-29 UTC · Codex · v3/offline_public_navigation · Step 1 · R1/P2 · scope v2/A · 0.85. Base revision `1e67d1b7524b3919a2838ac6809d7f7ac8688414`. The slice is one public Recent page with normal navigation, reload, missing or incompatible archive recovery, and reconnection. The score increased from intake 0.80 after inspection found that the current archive lacks fields needed to reproduce some live eligibility rules. Single exposed rater. Inherited broad backlog estimate 0.8 is separate. Implementation and browser acceptance are pending.

*— Codex · 2026-11-29 UTC*
