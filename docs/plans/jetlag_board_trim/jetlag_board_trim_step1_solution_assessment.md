> **Feature plan:** [Step 1](./jetlag_board_trim_step1_solution_assessment.md) · [Step 2](./jetlag_board_trim_step2_feature_description.md) · [Step 3](./jetlag_board_trim_step3_development_plan.md) · [Step 4](./jetlag_board_trim_step4_implementation_summary.md)

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./jetlag_board_trim_debug_log.md)

Effort study: `railspike-effort` / `v3/jetlag_board_trim`; [host ledger](../effort_ledger/jetlag_board_trim.md). Standing P2 enrollment.

Extended estimates: enabled

Cycle estimate: 0.30

## Original Query

> For the JetLAG HQ site, I want to get rid of extraneous things that are not relevant to a new site. I want Newest + All to be the default sort, I want to get rid of the filtering buttons, the View query button, and I want to move Start a thread to the bottom of the page. Please write Step 1.

## Understood Intent

The JetLAG HQ board (`jetlag` profile, card board) should be a plain list of every thread, newest first, with the composer after the list. The other sites keep their boards as they are. Feedback items: none match.

## Problem statement

On jetlaghq.com the board opens on Liked (falling back to All only when nothing is liked), shows a row of Tags / All / Liked / Newest / Oldest / Top links, a View query footer, and the composer above the threads. None of that helps a small new site.

## Concepts touched

Site profile, board view and sort, shared composer, offline reader.

## Option A — One profile setting per change

**Estimate: 0.30**
Driver: four small switches read in the board template, the controller and the offline reader; low uncertainty.

Add four `jetlag` profile settings: default board view `all`, board controls off, listing query off, composer after the list. The online board, the owa board and the pending-thread placement all read them. URLs like `/threads/?view=liked` keep working; they just aren't linked.

- Pros:
  - Each change can be undone on its own as the site grows (Liked comes back when there's enough to like).
  - Other profiles, e.g. chouse, can pick any of them later.
- Cons:
  - Four new profile keys to validate and test.

## Option B — One "small site" board preset

**Estimate: 0.25**
Driver: a single presentation slot bundling the four; low uncertainty.

Add one board-chrome slot (`full` / `minimal`) and set `minimal` on `jetlag`. Minimal means all four changes at once.

- Pros:
  - One switch, one test pair.
- Cons:
  - All or nothing: bringing back just one control later means splitting the preset.

## Option C — Hide it in the JetLAG themes

**Estimate: 0.15**
Driver: CSS only, plus the default-view change.

Hide the controls and footer and reorder the composer in `theme-jetlag.css`; change only the default view in code.

- Pros:
  - Smallest change.
- Cons:
  - JetLAG permits 19 themes; any other theme brings everything back. Hidden markup still ships, and no-JS or text readers still see it.

## Recommendation

Option A, as one releasable slice. Two things come along with moving the composer:

- A new thread you post shows up at the top of the list (where newest threads are), not beside the composer at the bottom.
- The owa board matches: same default, no controls, composer at the bottom, so offline stays close to online.

Open question for Step 2: the controls row also holds the **Tags** link. Remove it with the rest (recommended, since tags are filters too), or keep Tags alone?

*— Claude Opus 5.5 · 2026-12-03 UTC*

## Revised direction

2026-12-03: the maintainer chose to remove the Tags link with the rest ("you can remove it") and approved Step 1 (Option A). `/tags/` itself keeps working; only the board's link goes.

## Enhancement Requests

None yet.

## Study checkpoint

2026-12-03T20:55Z — Step 1 handoff. Scope v1, recommended Option A. Starting revision `c36ca3690`, R1/P2; R1 hashes not re-verified. Single exposed Claude rater; intake given after reading the board templates and controller. Intake and projected total **0.30**; option estimates A 0.30, B 0.25, C 0.15, non-additive.
