> **Feature plan:** [Step 1](./pledge_requires_name_step1_solution_assessment.md) · [Step 2](./pledge_requires_name_step2_feature_description.md) · [Step 3](./pledge_requires_name_step3_development_plan.md) · [Step 4](./pledge_requires_name_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./pledge_requires_name_debug_log.md))

Effort study: `railspike-effort` / `v3/pledge_requires_name`; ledger `../effort_ledger/pledge_requires_name.md` (pending, written with the planning commit). Standing P2 enrollment. Parent: the pledge epic, [pledges_checklist.md](../pledges_checklist.md) (cycle 14).

Extended estimates: enabled

Status: Step 1 written 2026-11-27, revised 2026-12-02 (username, not real name). Approved by the maintainer 2026-12-02 ("approved step 1"), Option A. The maintainer approves every step in this cycle.

**Cycle estimate: 0.45**

# Step 1: Solution Assessment — Pledging needs a name

Base: `origin/main` at `a14caee` (Step 2 moves to `5c3d875`, which includes cycle 13, PR #453). This works on every pledge form, the thread's and `/support/`'s.

## Original Query

1. 2026-11-24: "a guest username is not ok for pledging at all"; pledging "should force key generation with a username prompt"; an unapproved username is ok and shows "Pending".
2. 2026-11-27: "please make a pr, and start the username prompt".

## Understood Intent

Every pledge comes from a username, not a guest. It's a username like the rest of the site, not a real or legal name. Someone who hasn't chosen one is asked for one at the moment they pledge, without leaving the form. A username that isn't approved yet is fine: the pledge shows Pending and counts once approved, as now.

## Problem

Today a browser with no key signs a pledge with an automatic key named "guest". The pledge waits as Pending under "guest", and once approved it counts under "guest" (seen in cycle 13's browser check). Without JavaScript the post has no name at all, and the thread says "Not counted: no name". The composer shows "Posting as guest · Choose a name", but naming happens on `/account/key/`, away from the pledge.

The parts exist: `saveRegisteredName()` in `browser_signing.js` makes a key if there is none and claims a name (the Account page's "Choose a name" uses it), and the head script already marks a named browser (`data-viewer-named`) before paint.

Concepts touched: [pledge campaign](../../concepts/pledge_campaign.md), changed in every option.

No matching item in `docs/feedback/items/`.

## Option A — A name field in the pledge form (recommended)

**Estimate: 0.45**

- A browser without a named key sees a "Username" field above Post pledge. It's the same username used everywhere on the site; nothing asks for a real name. A named browser never sees it; it's hidden before paint, like "Posting as guest".
- Pressing Post pledge names the browser first (a key is made if there is none), then sends the pledge, signed under that name. A taken or invalid username shows the usual error, and the pledge isn't sent.
- The server refuses a pledge line from a post with no name or from a key still named "guest", with a reason, so an agent or a page without script can't slip one in. Without JavaScript, the form says pledging needs JavaScript in place of Post pledge.
- One press for the visitor, and the rule holds everywhere.
- Estimate details: driver: chaining the name claim and the signed post in one press, with retry if either fails; uncertainty: how the name claim's pending state behaves when the post follows immediately.

## Option B — Send the guest to "Choose a name" and back

**Estimate: 0.25**

- Pressing Post pledge as a guest keeps the draft and goes to `/account/key/#choose-name`, then returns to the form. The second press posts.
- Reuses the Account page as is, plus the same server refusal as A.
- Two pages and two presses, at the moment someone is about to give money.
- Estimate details: driver: carrying the return path through Account; uncertainty: low.

## Option C — Refuse guest pledges, nothing else

**Estimate: 0.15**

- Only the server refusal, with "Choose a name first" linking to Account.
- Smallest, but the visitor finds out after pressing, and has to start over.

## Recommendation

Option A. It answers "force key generation with a username prompt" in the form itself, and the server refusal makes the rule hold for every way of posting.

Questions for Step 2:
- Refuse at the server, or keep accepting and show "Not counted: no name" as today? Suggested: refuse pledge lines from no-name and guest posts, with the reason; nothing already posted changes.
- Without JavaScript, hide Post pledge and say pledging needs JavaScript? Suggested: yes; a no-script pledge could never count.
- The field's label: "Username" (not "Your name", which could read as asking for a real name)? Suggested: yes, with the username rules shown only on error, the same rules as Account's "Choose a name".

Enhancement requests: 2026-12-02, the maintainer: pledgers "don't need to provide a real government name"; "they can just provide a username like the rest of the site". Applied to the intent, Option A and the label question. Approval: approved 2026-12-02.

## Study snapshots

- Intake (after reading the composer's guest note, the layout head script, `saveRegisteredName()`, `normalizeProfileName()` and `PledgeCampaign`; no pristine intake): 0.45 for Option A. Base `origin/main` at `a14caee`; R1, P2; Claude single exposed rater (claude-opus-5-5), 2026-11-27 UTC. Option estimates: A 0.45, B 0.25, C 0.15, not summed. R1 hashes not re-verified.

*— Claude · 2026-11-27 UTC · Model: Claude Opus 5.5*
