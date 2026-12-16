> **Feature plan:** [Step 1](./registration_speed_step1_solution_assessment.md) · [Step 2](./registration_speed_step2_feature_description.md) · [Step 3](./registration_speed_step3_development_plan.md) · [Step 4](./registration_speed_step4_implementation_summary.md)

Debug mode: enabled
Effort study: `v3/registration_speed` ([ledger](../effort_ledger/registration_speed.md))
Extended estimates: enabled

Status: Step 1 approved 2026-12-16 (Option A, commit `cd5bf83`); Step 2 written, awaiting approval

**Cycle estimate: 0.45**

# Step 1: Solution Assessment — make registration fast

## Original Query

> For some reason, the registration process is very slow. Can you please look into this and make a plan for fixing it? Do not one shot, but write step 1 of full cycle.

## Understood Intent

Signing up on zenmemes.com (make a key, then choose a name) takes long enough that people notice. Ilya wants the cause found and a staged cycle to fix it.

## What we found

Registration is two signed writes, each holding the site's write lock:

1. **Create the identity** (`/api/create_identity`). Updates in place, but re-derives approval for every member by reading every post. On a copy of zenmemes.com (6,733 posts, 389 members) this took 1.8 s on a 4-core test machine; about 0.3 s of it is the all-posts pass, and 1.3 s was signature checks on a cold cache (production's cache is normally warm).
2. **Choose the name** (`/api/finalize_profile_name`). Always runs a **full read-model rebuild** inside the request, then clears **every cached page** on the site. The same copy rebuilt in 5.1 s on the test machine. On production tonight, `sawyer` signed a name at 05:40:07 UTC and the rebuild it triggered finished at 05:41:19: about **70 seconds**, while everyone else's writes waited on the lock. Afterwards every page is rendered fresh by PHP for its next visitor.

Step 2 is the main cost. It is already the top open item in the [rebuild triggers checklist](../rebuild_triggers_checklist.md) ("Profile-name changes"), deferred from [retraction_speed](../retraction_speed/retraction_speed_step1_solution_assessment.md) because names were then a rare action. With guests now asked to "Choose a name" from every composer ([choose_name_inline](../choose_name_inline/choose_name_inline_step1_solution_assessment.md)), it is the common path for every new member. Step 1 is [REG-10/REG-11](../profile_registration_fix_checklist.md), open since 2026-10-24. No feedback item matches; the cycle will file one.

Not the cause: key generation in the browser (Ed25519, fast) and the prepare requests (under 50 ms).

## Concepts touched

[Initial naming](../../concepts/initial_naming.md) (rule unchanged; storage of the result changes in A and C).

## Option A — Save a name in place

**Estimate: 0.45**

Storage changes: none (uses the existing `posts` and `activity` author indexes).

A name save updates only what the name touches: the member's profile row, the author label on their posts and activity, and the username routes for the old and new name. It clears only the pages that show that member: their profile, the members list, and pages listing their posts (for a new member, usually just the first two). A full rebuild stays as the fallback when the in-place update fails, as retractions do. Tests compare the result with a full rebuild for a first name, a rename, and a name another key already holds.

- Pro: removes the 70-second wait and the whole-site page clearing.
- Pro: follows the proven pattern of [retraction_speed](../retraction_speed/retraction_speed_step1_solution_assessment.md) and [signed_post_speed](../signed_post_speed/signed_post_speed_step3_development_plan.md).
- Con: username routes are first-come; an in-place update must hand a route over exactly as the rebuild does. The equality tests cover this.
- Con: leaves the 1–2 s identity step as it is.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Option B — Save the name, rebuild in the background

**Estimate: 0.40**

Storage changes: none.

The name is committed and the request returns at once. A rebuild is queued for the task worker. The member's own browser shows the new name right away; everyone else sees it once the rebuild lands.

- Pro: generic; the same path could serve the other rare rebuild triggers.
- Con: still a full rebuild and whole-site page clearing per name, so the host stays busy and writes still queue behind it.
- Con: depends on the task worker; without it the name never appears for others.
- Con: for seconds to minutes, other people see the old name (or "guest") on the member's first posts.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Option C — A, plus a lighter identity step

**Estimate: 0.85**

Storage changes: none expected; REG-13 may need one later, and would stop for approval.

Option A, plus REG-10/REG-11: a brand-new identity with no earlier posts, seeds or invitations skips the all-posts approval pass and updates only its own rows.

- Pro: both halves of registration become fast.
- Con: telling "brand new" from "linking existing content" is the subtle part of the October plan; it doubles the cycle.
- Con: the measured gain is about 0.3 s on the test machine, small next to A's.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Recommendation

**Option A.** It removes almost all the wait in one usable slice: a new member names themselves in about a second and the site stays responsive. Keep REG-10/REG-11 in the [registration checklist](../profile_registration_fix_checklist.md) as the next cycle, chosen if the identity step still feels slow after A. B trades a slow request for a stale site and keeps the host load.

Questions for Step 2, with suggested answers:

- Add the name save's stage timings to its response, as identity creation already does? Suggested: yes; it lets us confirm the fix on production.
- A rename by a member with many posts: clear only their pages, or every page? Suggested: only their pages; fall back to every page only when the fallback rebuild runs.
- Tick "Profile-name changes" in the rebuild triggers checklist when this ships? Suggested: yes.

*— Claude · 2026-12-16 UTC · Model: claude-opus-5-5*

## Effort snapshot

| Study / candidate | Checkpoint | UTC date | Rater | Score | Scope version | Reference | Exposure | Reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `v3/registration_speed` | Intake | 2026-12-16 | Claude | 0.45 | v1: name save in place, from main `e7fb945` | R1 | Single exposed rater; given after inspecting the code and measuring a zenmemes.com copy, not before | First estimate |
| `v3/registration_speed` | Step 1 handoff | 2026-12-16 | Claude | 0.45 | v1: Option A | R1 | Same | Reaffirmed unchanged |

## Enhancement Requests

None yet.
