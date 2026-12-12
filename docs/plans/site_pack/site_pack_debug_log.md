# site_pack debug log

## 2026-12-11 · Step 1
*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Inspect existing implementations": listing the five registries a built-in site touches (profile, theme, slot, favicon, editorial) and the asset build gave the pack its contents table and showed that assets need no PHP route. Retain.
- `step1_solution_assessment.md` "Solution Options": comparing against `plain_default_site` Option B kept this cycle to one external pack. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- This Step 1 replaced an earlier unapproved Step 1 for a narrower cycle (`studyhall_site`, a built-in profile). That draft was never committed; this record starts at `site_pack`.

## 2026-12-11 · Step 2
*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `AGENTS.md` "Read-model schema changes are loud": Step 1 lacked the `Storage changes:` line; Step 2 states `none` and notes the omission instead of editing the approved Step 1. Retain.
- `step2_feature_description.md` "Known user or environment": naming the first pack's operator and his recovery (`pack check` over SSH) made requirement 3 concrete. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- The effort ledger file was meant to land with the Step 1 approval commit and came one commit later (`Plan site_pack: effort ledger…`).

## 2026-12-11 · Step 3
*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step3_development_plan_do.md` "Known user or environment": the first real server isn't chosen, so Stage 7 reports it unverified instead of claiming it. Retain.
- `AGENTS.md` "Error messages": made Stage 5's Details disclosure a requirement, not a nicety. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules; migration guidance (no schema change).

**Uncertain assessments**
- Stage 3's fingerprinting of a subfolder is unverified until built; the fallback is named in the stage.
- The Step 3 draft was left uncommitted in an earlier session's workspace; on approval (2026-12-12) it was restored word for word from that session's transcript before this commit.
