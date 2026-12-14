> **Feature plan:** [Step 1](./navigation_abort_errors_step1_solution_assessment.md) · [Step 2](./navigation_abort_errors_step2_feature_description.md) · [Step 3](./navigation_abort_errors_step3_development_plan.md) · [Step 4](./navigation_abort_errors_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/navigation_abort_errors; ledger [`docs/plans/effort_ledger/navigation_abort_errors.md`](../effort_ledger/navigation_abort_errors.md); standing P2 enrollment
Extended estimates: enabled
Branch: `navigation-abort-errors`, from `da2e83b` (Approved Step 3)
Planning commits: Step 1 `ef3d0cd`, Step 2 `6305ba2`, Step 3 `da2e83b` (verified on `main`)
Status: Stage 1 done

**Cycle estimate: 0.65** (Step 4 entry: Step 3 projection reaffirmed, 2026-12-14, Claude, exposed)

# Step 4: Implementation Summary — background request helper, adopted by Messages

Storage changes: none

## Stage 1 - The helper

**Original estimate: 0.20**

- Changes:
  - New `public/assets/background_request.js`: `window.ForumRequest` with `fetch(url, options, { kind })`, `leaving()`, `quiet(error)`, `markIfLeaving(error)`. Background requests with no answer retry once after 400 ms; actions (the default) never retry; a caller's own abort never retries. `quiet` is true for a failure marked while leaving and for any failure while still leaving, which covers a response body cut off mid-read.
  - Leaving starts on a bubble-phase window `click` (plain left click on an `http(s)` link, not prevented, no `download`, same-tab target, not a same-page hash) or an unprevented same-tab `submit`; ends on `pageshow`, focus returning, or 3 s.
  - `TemplateRenderer`: `BACKGROUND_REQUEST_SCRIPT_PATH`, loaded right after `failure_details.js` in both layouts.
  - Concept entry `docs/concepts/background_request.md`; failure details' boundary links it.
- Verification:
  - `./v3 test BackgroundRequestTest FailureDetailsTest`: 8 passed (retry rules, quiet while leaving, nine click cases plus submit, expiry and `pageshow`, load order in both layouts).
- Notes:
  - Bubble phase rather than capture (the plan said capture): a script that handles a link itself calls `preventDefault` before the event reaches `window`, so the check sees it.
- Estimate details: original scope as planned; uncertainty low; no revision.

**Retrospective stage work: 0.20** — as planned.

*— Claude · 2026-12-14 UTC · Model: claude-opus-5-5 (configured; serving model unverified)*
