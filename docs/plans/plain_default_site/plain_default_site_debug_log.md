# plain_default_site debug log

## 2026-11-30T05:40Z · Step 1
*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Inspect existing implementations": surveying every place ZenMemes reaches a default install (slot fallback, unsuffixed static root, manifest, push titles) turned up the cutover risk for zenmemes.com, which sets no `FORUM_SITE_ID`. Retain.
- `step1_solution_assessment.md` "Understood Intent": the surface table made "no zenmemes stuff in default install" concrete enough to separate Options A and B. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- The ~600-word Step 1 budget is tight when the request is a restructure whose scope is the inventory itself; the table pushed this one slightly over.

## 2026-11-30T06:10Z · Step 2
*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step2_feature_description.md` "Known user or environment": naming zenmemes.com's Deploy now as the entry point exposed that the Step 1 deploy guard would run as old code during the very deploy it was meant to guard. That led to the remembered-profile requirement. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- There's no slot for "correction to an approved earlier step" short of renewed Step 1 approval; this used a labeled section in Step 2 and kept Step 1 unchanged.

## 2026-11-30T06:30Z · Step 3
*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step3_development_plan_do.md` "Resolve each material risk before dependent work": Stage 1 ends by counting default-dependent test failures, so Stage 2's size is known before it starts, with a split rule ready. Retain.
- `implementation_standards.md` reuse: Engagify reads the existing app-title meta and push titles reuse the manifest name, so no new site-name channel is needed. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only rules; migration/schema guidance (no read-model change).

**Uncertain assessments**
- None.

## 2026-11-30T08:20Z · Step 4
*— Claude · 2026-11-30 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Complete the recorded outcome through its ordinary entry": running a fresh clone with `./v3 start` mid-Stage 3, not just the tests, found the two biggest leaks (the new-install seed copied from a test fixture, and the "Z" default favicon). The plan's checks alone would have missed them. Retain; consider moving "use normal entry" earlier than the acceptance stage in plan templates.
- `step4_implementation_do.md` stage revision rule: recorded Stage 3's revision before the extra work. Retain.
- User preference + AGENTS.md "fix pre-existing failures": surfaced and fixed `ProfileThemePresentationTest`, which failed on main.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only rules; read-model schema guidance.

**Uncertain assessments**
- Parallel test failures on main: the standards say to identify reproduced baseline failures, and the preference says fix them. Here they are harness-level (parallel workers) rather than individual tests, so they were reported, not fixed. The rule could say how to handle failures in the harness itself.
