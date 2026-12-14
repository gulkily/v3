> **Feature plan:** [Step 1](./open_cycles_step1_solution_assessment.md) · [Step 2](./open_cycles_step2_feature_description.md) · [Step 3](./open_cycles_step3_development_plan.md)

Status: Step 1 written 2026-12-12; revised 2026-12-13 with the maintainer's answers (see [Revision 1](#revision-1--maintainer-answers-2026-12-13)); approved 2026-12-13 ("approved step 1"), recommendation A + B + D with cleanup

**Cycle estimate: 0.50** (was 0.45; see Revision 1)

# Step 1: Solution Assessment — Railspike cycles that stall and get lost

## Original Query

> if i were to forget about this right here, how would i find the step 1 again?
>
> well, this is more of a process improvement question, i think we've been doing this a lot lately, getting to step 1-3 (but especially problematic with pre-commit step 1) and then forgetting about it/it sliding out of context window

(Then: "Write the open_cycles Step 1", which starts with a scan of `docs/plans` and the unmerged `plans/*` branches.)

## Understood Intent

Cycles regularly reach Step 1, 2 or 3 and then disappear: the chat scrolls away and nothing in the repo or on the site points back at the plan. The worst case is a Step 1 that was never committed at all. We want two things: a step stops being losable the moment it is written, and one place lists every cycle that is waiting on someone, so nothing depends on remembering a name.

## What we found

The scan covered `main` at `cd70586` (726 cycle folders under `docs/plans/`) and all 28 `plans/*` branches on GitHub.

- **The rules cause the first gap.** Railspike's approval commit gate says to create the branch and folder, commit, and update `docs/plans/README.md` *at approval*, and to exclude unapproved drafts from commits ([RAILSPIKE.md](../../railspike/RAILSPIKE.md#approval-commit-gate)). So an unapproved Step 1 exists only in the chat by design. If approval never comes in that chat, the draft is gone.
- **Five cycles were planned in chat and never reached the repo.** Our notes say Step 1 was written or asked for, but no step doc exists on `main` or any branch: `operator_theme_choice`, `profile_theme`, `linkedin_import`, `post_revision`, `https_nudge`. Some are mentioned in other plans; none can be resumed without redoing Step 1.
- **Six Step 1s exist only on unmerged `plans/*` branches with no PR:** `stale_name_keys`, `cockpit_readable_status`, `history_sync_active_keys`, `nostr_bridge` (plus `nostr_strengths_checklist.md`), `session_replacement` and `session_signed_cookie`. `sign_in_state_checklist.md` is also branch-only. Three more branches (`rebuild_availability`, `retraction_speed`, `signed_post_speed`, all 2026-11-09) hold Step 3 drafts "awaiting approval" whose folders also exist on `main`; they need a look to see whether the branch copy is newer.
- **Seventeen cycles on `main` stop before Step 4** with no one-shot record: Step 1 only for `anonymous_reaction_scoring`, `basic_welcome`, `browser_private_key_restore`, `chouse_production_readiness`, `device_lists`, `forte_mobile_friendly`, `instance_incremental_sync`, `invite_theme`, `site_text_search`, `user_specific_archives`, `viewer_tag_read_model`; Step 2 for `fastmod_ownership`, `thread_root_card_remove_reply_count`, `viewer_tag_lookup_memoization`; Step 3 for `codebase_page_source_details`, `live_openpgp_smoke_test`, `thread_compact_view`. Some are deliberately parked (`device_lists` was split into later cycles); most are just stalled.
- **There is a list, but it is kept by hand.** `docs/plans/README.md` has "Awaiting review before merge", which covers finished work waiting on review. Nothing lists cycles waiting on approval, and nothing checks that the index is complete.
- **`Status:` lines are free text** ("Step 2 approved; Step 3 proposed; implementation unapproved", "awaiting Approved Step 3. Planning uncommitted.", or missing entirely). A reliable list can't parse them; it can work from which step files exist and whether a Step 4 or one-shot record is present, and show the `Status:` line as-is.
- **The Backlog view already planned a home for this.** Cycle 3 of the [backlog checklist](../backlog_checklist.md), `backlog_parked` (estimate 0.15), is a "Parked plans" tab listing each plan with its last step. It hasn't been built.

## Concepts touched

[Backlog view](../../concepts/backlog_view.md) (changed in C). Railspike's approval commit gate (a workflow rule, not a v3 concept; changed in A).

## Option A — Commit every step when it is written

**Estimate: 0.10**

Storage changes: none.

Change the rule: writing Step N means committing and pushing it right away, with `Status: Step N written <date>; awaiting approval`, before asking for approval. Approval is a second small commit that updates the `Status:` line. Planning commits for unapproved steps go straight to `main` (documentation only), so they are visible without a branch or PR; the feature branch is still created at approval, as now. Starting a cycle also adds a one-line entry to a new "Waiting on approval" section in `docs/plans/README.md`.

This is a local v3 rule in `AGENTS.md` and `docs/reference/railspike_workflow.md` first, like quickfix; upstreaming to Railspike is a separate change once it has proved itself.

- Pros: stops new losses at the source; tiny; works for any agent that reads `AGENTS.md`, not just Claude.
- Cons: does nothing for cycles already lost; the README section is still hand-kept and will drift; drafts that are later rejected stay in history (they can be marked superseded).

## Option B — A generated list of open cycles

**Estimate: 0.20**

Storage changes: none (reads files in the repo; no database).

`./v3 plans open` lists every cycle whose latest step is not Step 4 and has no one-shot record, from `docs/plans/` plus any `plans/*` branch the clone has fetched, oldest first, with the latest step, last commit date and the `Status:` line as written. `--text` gives the same list as plain text for agents. A `parked:` line in the Status (or a `Parked:` line under it) moves a cycle to a separate "parked on purpose" group so deliberate stops don't crowd the list. A short test covers the folder rules (step files, one-shot, Step 4, flat older plans ignored).

- Pros: needs no one to remember to update it; recovers everything already scattered on `main`; agents can run it at the start of a session.
- Cons: can't see a Step 1 that was never committed (that's A's job); branch-only plans show only if the clone fetched them.

## Option C — B, shown in the Backlog view (`backlog_parked`)

**Estimate: 0.35 total (B plus about 0.15)**

Storage changes: none.

Build backlog cycle 3 on top of B: a "Plans" tab on `/backlog` lists the same open cycles, each linking to its latest step doc and with a Start button whose prompt says "resume cycle X at Step N". On zenmemes.com the list comes from the deployed checkout, so it covers `main` only; branch-only plans need A to stop existing.

- Pros: one page shows items and stalled cycles together, where we already look; finishes a planned cycle.
- Cons: larger; deployed list lags until a deploy.

## Option D — A reminder at the moments it matters

**Estimate: 0.05 on top of B**

Storage changes: none.

The daily sweep and the handoff prompt run `./v3 plans open --text` and mention the oldest few. Optionally a weekly scheduled task posts the list as a reply in one standing ZenMemes thread, and now.md links to the list instead of tracking each cycle.

- Pros: nearly free once B exists; puts the list in front of us without us asking.
- Cons: noise if the list is long, so it should come after the one-time cleanup below.

## One-time cleanup (any option)

Whatever we choose, the cycle ends with a rescue pass: merge the branch-only Step 1s and checklists listed above to `main` (or mark them superseded), compare the three 2026-11-09 Step 3 branches with `main`, decide for each of the seventeen stalled cycles whether it is parked or still live, and either rewrite the five chat-only Step 1s or file them as backlog items so they aren't lost again. That cleanup doesn't need any code.

## Recommendation

A + B + D now, with the cleanup (about 0.45), and C as the existing `backlog_parked` cycle right after. A stops new losses, B finds the old ones without anyone keeping a list, and D makes sure we actually see it. C is worth doing but can follow once the list is short enough to be useful on a page.

Questions for Step 2:

1. Is it OK for unapproved planning commits (step docs only) to go straight to `main`, or should they go to one standing `plans/drafts` branch with an open PR?
2. Should A's rule live only in v3 for now, or go straight into Railspike for all projects?
3. Is "no Step 4 and no one-shot record" the right meaning of "open", or should an approved Step 3 with no implementation also count as open (it does in this scan)?

No new dependencies.

## Revision 1 — maintainer answers (2026-12-13)

The three questions above were answered before approval, which settles them for Step 2:

1. **Unapproved step docs go straight to `main`: yes.** "now that we are logging approvals in the doc, and it's clear when it has not been approved yet." The `Status:` line is the approval record. A doc without an approval in its `Status:` is a draft, wherever it lives.
2. **The commit-on-write rule goes into Railspike itself, not a v3-only rule first:** "let's just put it into railspike, no sense delaying". Option A changes `rlspk/railspike`: the approval commit gate, the Step 1–3 instructions, and the rule that excludes unapproved drafts from commits. It ships as a Railspike release that v3 then takes with `./v3 railspike sync`. A v3-only rule in `AGENTS.md` isn't needed.
3. **An approved Step 3 with no implementation counts as open: yes,** "if it is approved". That matches B's rule: a cycle is open until it has a Step 4 summary or a one-shot record. Unapproved steps are open too, waiting on approval. The list shows which kind each one is.

Effect on scope: A goes from 0.10 to about 0.15. The extra is the upstream release and sync, though the rule text stays the same size. The cycle estimate goes from 0.45 to 0.50, and the recommendation is unchanged: A + B + D plus the cleanup, then `backlog_parked`.

*— Claude · 2026-12-12 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
