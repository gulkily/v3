# pack_fonts debug log

## 2026-12-12 · Step 1
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Inspect existing implementations": reading `ActiveSitePack::publishAssets` and `ThemeRegistry::stylesheetPaths` showed that fonts can reuse the pack asset copy and fingerprinting. Only the declaration format was open. Retain.
- `CONTRIBUTING.md` "Third-party dependencies": naming the fonts' home (the private pack) and the synthetic test fixture closed the question before it reached code. Retain.
- `AGENTS.md` "Storage changes" line: a quick confirmation of `none` up front. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- Option C fails a stated requirement. It stays as a no-change baseline, so the comparison shows what v3 work buys.

## 2026-12-12 · Step 2
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Identify all existing UI/API surfaces": checking `public/.htaccess` and `service_worker.js` showed `.woff2` under `/assets/` is already served and cached, so neither needs a change. Retain.
- `step2_feature_description.md` "Risks … earliest validation": naming the first-visit behaviour of `font-display: optional` as a risk turned a decision into a testable check. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- The Step 1 decisions had no separate answers. Step 2 states them as requirements, and the user can still change them here.

## 2026-12-12 · Step 3
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `step3_development_plan_do.md` "include a stage that replays each reported failure": Stage 4 replays the four `pack check` faults through the ordinary command, not only unit tests. Retain.
- `CONTRIBUTING.md` "Feature flag presentation order": it puts the new flag at the end of the Forum experience list, not beside the theme flags as Step 1 suggested. Retain; the handoff says so.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- Stage 4's browser check proves the font request, not the rendered glyphs, because the fixture is not a real font. Real glyphs are checked in the Study Hall pack, outside this cycle.

## 2026-12-12 · Step 4
*— Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

**Necessary/useful instructions**
- `implementation_standards.md` "Identify all existing UI/API surfaces": following the fingerprinted font URL to `FrontController::contentTypeForAsset` found that `.woff2` was served as `application/octet-stream`; Stage 2 fixed it. Retain.
- `step4_implementation_do.md` "Stage Boundary Protocol": a test and commit at each stage caught the registry-order test in Stage 3, not at closeout. Retain.
- `step3_development_plan_do.md` "replays each reported failure": Stage 4 ran the four faults through `./v3 pack check` on pack copies, the same path an operator takes over SSH. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- The flag's spot in Feature flags followed CONTRIBUTING (end of the group), not Step 1's "next to the theme flags". Nobody reviewed that difference before Step 4; the handoff names it.
