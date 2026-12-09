# Per-dialog π: Railspike debug log

## 2026-12-09T02:58:00Z — Step 1 handoff

*— Claude · 2026-12-09 UTC*

### Necessary/useful instructions

- Source: AGENTS.md, "Every change that will be committed runs as a Railspike cycle… staged when the approach or scope needs review". The request leaves open how no-script visitors reach a dialog's advanced parts and what happens to advanced parts outside any dialog; staging surfaced both as choices. Retain.
- Source: RAILSPIKE.md, Key Rules, `## Original Query` preservation. Keeping the follow-up answers verbatim recorded the "never remember, reset on load" constraint that rules out stored state. Retain.
- Source: AGENTS.md, `Storage changes:` line. Confirmed none early, which simplified the options. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Approval commit gate, branch creation and implementation stage rules: nothing approved yet; the draft stays uncommitted.

### Uncertain assessments

Option estimates are whole-cycle projections; the frozen R1 references were not re-hashed in this step.

### Checks and limitations

Read LayerSetting, layer_switch.js, the flag definition, the base inventory and the pi_button_expansion plans. No tests run; no application files changed.

## 2026-12-09T03:35:00Z — Step 2 handoff

*— Claude · 2026-12-09 UTC*

### Necessary/useful instructions

- Source: RAILSPIKE.md, approval commit gate. Saved approved Step 1 as 7734335 before drafting Step 2; the mockup decisions were recorded in its Approval section rather than silently changing the approved option. Retain.
- Source: step 2 shared component inventory. Listing what stays (beginner switch, `/layer.css`, `data-layer-expand`) kept the removal of the global π from spilling into the beginner layer. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Implementation and stage commits: Step 2 not yet approved.

### Uncertain assessments

Step 1's three open questions were not answered at approval; Step 2 proposes answers and flags them for review. The thread-page inclusion raises the estimate from 0.55 to 0.65.

### Checks and limitations

Checked board row data for the extra line (tags via thread labels, last activity, score total exist; no schema change). No tests run.

## 2026-12-09T03:50:00Z — Step 3 handoff

*— Claude · 2026-12-09 UTC*

### Necessary/useful instructions

- Source: RAILSPIKE.md, approval commit gate. Saved approved Step 2 (with the approver's added View query requirement recorded in its Approval section) as d725010 before drafting Step 3. Retain.
- Source: implementation_standards.md, reuse. Following `BoardListingQuery`/`boardRowsSql()` gave one source for shown and executed SQL instead of a second copy. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Stage commits and the Step 4 summary: Step 3 not yet approved.

### Uncertain assessments

Stage estimates are separate stage-work annotations, not summed. The calendar and Crew queries were not inspected line by line; Stage 4 may find one built in PHP rather than SQL.

### Checks and limitations

Read layout.php's layer head script, LayerSetting, query_action.php, BoardListingQuery and existing layer tests. No tests run.

## 2026-12-09T05:30:00Z — Step 4 handoff

*— Claude · 2026-12-09 UTC*

### Necessary/useful instructions

- Source: AGENTS.md / user preference, fix pre-existing failing tests. `ProfileThemePresentationTest` failed on `origin/main`; fixing it in Stage 4 kept the run at 0 failures instead of an excused failure. Retain.
- Source: implementation_standards.md, reuse. One SQL source per list (shared `listSql`-style methods) made the View query test a direct comparison. Retain.
- Source: AGENTS.md, feedback items. Searching `docs/feedback/items/` found PF-20261208-B01, which this cycle resolves. Retain.

### Redundant/unnecessary instructions

No supported findings.

### Inapplicable instructions

Read-model schema callouts: none needed (no storage changes).

### Uncertain assessments

The plan put the π "in the dialog's top-right corner"; screenshots showed it colliding with first-row controls on four pages, fixed with a 44 px allowance per page. A plan check of each page's first row would have caught it earlier.

### Checks and limitations

See the Step 4 summary's Checks and limitations.
