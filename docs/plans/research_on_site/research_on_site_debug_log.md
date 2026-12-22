# Railspike debug log — research_on_site

Debug mode: enabled (project marker `.railspike_debug_on`)

## Step 1 — 2026-12-22

**Necessary/useful instructions**
- `AGENTS.md` § Read-model schema changes, "Use what the read model already holds first": led to checking that thread scores already reach the API, so votes need no storage. Retain.
- `step1_solution_assessment.md` § Structure, Concepts touched: reading the Discoveries page concept exposed the 24-hour rule that would keep an older question from leading. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

*— Claude · 2026-12-22 UTC*

## Step 2 — 2026-12-22

**Necessary/useful instructions**
- `step2_feature_description.md` § Shared component inventory: found that `viewer_tags` has no time but `activity` does, which settled Step 1's open uncertainty without storage, and that `#research` was already in use. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

*— Claude · 2026-12-22 UTC*

## Step 3 — 2026-12-22

**Necessary/useful instructions**
- `step3_development_plan_do.md` § Key Risks: tracing the 3 a.m. task showed it reads its brief from `main` each night, so the new brief became a separate file. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

*— Claude · 2026-12-22 UTC*

## Step 4, Stages 1-4 — 2026-12-22

**Necessary/useful instructions**
- `step4_implementation_do.md` § Stage Boundary Protocol: separate stage commits kept the unrelated `ScriptsIndexTest` repair in its own commit. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

*— Claude · 2026-12-22 UTC*
