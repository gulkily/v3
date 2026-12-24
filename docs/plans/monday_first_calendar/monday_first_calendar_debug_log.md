# Railspike debug log — monday_first_calendar

## Step 1 — 2026-12-23 UTC

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

**Necessary/useful instructions**
- `AGENTS.md`, "UI copy" (decide viewer-specific UI before paint, keep server HTML static) separated Option A from a per-viewer server render. Retain.
- `AGENTS.md`, "Storage changes" line on every option made it quick to confirm that no option touches the read model. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Uncertain assessments**
- `RAILSPIKE.md`, "Approval commit gate" says to keep drafts uncommitted. The maintainer's `open_cycles` decision (2026-12-13) commits each step when written. This step follows the later decision. Clarify the vendored text when that release is synced.

## Step 2 — 2026-12-23 UTC

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

**Necessary/useful instructions**
- `step2_feature_description.md`, "Known user or environment" brought out that calendar pages saved on a phone keep the old order until reloaded. Retain.
- `step2_feature_description.md`, "Shared component inventory" confirmed that no new component is needed. Retain.

**Redundant/unnecessary instructions**
- `step2_feature_description.md`, "Simple user flow" repeats the normal entry in "Completion boundary" for a feature this small. Consider making it optional when they match.

## Step 3 — 2026-12-23 UTC

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

**Necessary/useful instructions**
- `step3_development_plan_do.md`, "Resolve each material risk before dependent work begins" led to the reordering check and the baseline test run, which found a test already failing on main. Retain.
- `implementation_standards.md`, "Check affected shared consumers" led to reading the service worker, which keeps a calendar copy on the phone. Retain.

**Redundant/unnecessary instructions**
- `step3_development_plan_do.md` asks for risks in Key Risks and again in each stage. Allow a stage to point to Key Risks only.

**Uncertain assessments**
- `step3_development_plan_after.md`, "Keep the Step 3 draft uncommitted" conflicts with the maintainer's later commit-on-write decision, as noted under Step 1.

## Step 4 — 2026-12-23 UTC

*— Claude · 2026-12-23 UTC · Model: claude-opus-5-6*

**Necessary/useful instructions**
- `implementation_standards.md`, "Check affected shared consumers" was missed in Stage 2: a changed test pack broke `StatusCommandTest`, which the Stage 4 smoke run caught. Retain, and suggest searching for every user of a changed fixture.
- Step 3's rule to validate each risk early found that a page can stall halfway through a table, which changed the design. Retain.

**Redundant/unnecessary instructions**
- No supported findings.
