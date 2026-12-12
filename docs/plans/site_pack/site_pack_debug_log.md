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

## 2026-12-12 · Step 4 Stage 1
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step4_implementation_before.md` "Planning Docs Commit Gate": checking the approval commits first caught that the Step 3 draft had never been committed in its session; it was restored from that session's transcript and committed before any implementation. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema and migration guidance (no storage change); UI checks (Stage 1 has no page).

**Uncertain assessments**
- A repository stop hook asked for untracked files to be committed and pushed mid-stage; following it produced a work-in-progress commit (`a8503d6`) before the summary existed, which the stage cadence doesn't expect. Disclosed in the summary rather than rewritten.

## 2026-12-12 · Step 4 Stage 2
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- Step 3 Key Risk "Fallback hides a broken pack" (error kept and shown, never swallowed): when the first run left out `presentationSlots`, `./v3 status` named the missing field instead of the site silently showing plain. Retain.
- `step4_implementation_do.md` "Append a material revision before dependent work … changed scope still needs renewed normal approval": the theme-registration move was raised before Stage 2 and approved by voice, then recorded as a revision. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema and migration guidance (no storage change); UI theme checks (no page markup changed).

**Uncertain assessments**
- Recording a voice "Yes, please" as the scope-change approval: it answered a question that named the change, but it was spoken while driving.

## 2026-12-12 · Step 4 Stage 3
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step3_development_plan_do.md` per-stage "Risks or open questions" with a named fallback: Stage 3's "copy flat" fallback was ready when the copier turned out to skip subfolders, so the change needed no new decision. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema and migration guidance; navigation icons (no new nav destination).

**Uncertain assessments**
- Copying the pack's files on every load writes into `public/assets/` from a web request when the files change; on a server where the web user can't write there, `./v3 status` reports it, but the page itself shows no sign. Tools (Stage 5) should show it too.

## 2026-12-12 · Step 4 Stage 4
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- Implementation standards "Inspect existing implementations": `ProfilePresentationContent::about()` already handles a short About from a file, so the pack fills the same fields instead of adding a new About path. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema and migration guidance; navigation icons.

**Uncertain assessments**
- Step 3 named `brandedStylesheet` for a `pack` choice; dropping it is a small deviation from an approved plan without asking, judged within the stage's goal (the pack's look already comes from its themes). Recorded in the summary.

## 2026-12-12 · Step 4 Stage 5
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- AGENTS.md "Error messages" (short message with a next step, closed copyable Details): shaped the broken-pack card directly. Retain.
- CONTRIBUTING UI verification (look at the page): the screenshot caught the layout's indentation leaking into the Details `<pre>`, which a string test had not. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema guidance; navigation icons (no new destination).

**Uncertain assessments**
- The maintainer asked by voice to carry the remaining stages through and hung up; Stages 5–7 proceed under that instruction with no per-stage check-ins.

## 2026-12-12 · Step 4 Stages 6–7 and closeout
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- Step 3 Stage 7 "Chrome screenshots … in both pack themes": the dark screenshot was the only check that showed the test pack's stylesheet set variables v3 doesn't read; string and HTML tests all passed with it. Retain.
- Stage 6 "build a second scratch pack outside the repo from the doc only": confirmed the format table was complete enough to write a pack, though it couldn't catch the stylesheet issue (the pack check doesn't look inside CSS). Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Schema and migration guidance; deployment checks (no server chosen).

**Uncertain assessments**
- The reference page's stylesheet example shipped wrong in Stage 6's commit and was corrected in Stage 7's; the stage boundary let a documentation defect through that only a runtime look found.
