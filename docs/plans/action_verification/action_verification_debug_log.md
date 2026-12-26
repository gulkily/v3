# Action verification workflow diagnostics

## 2026-12-26 UTC: Step 1 handoff
*— orange · 2026-12-26 UTC*

### Necessary/useful instructions
- AGENTS.md requires matching feedback search before implementation. It located PF-20261104-F10 and preserved the existing request rather than introducing duplicate work. Retain.
- Railspike Step 1 compares alternatives before further planning. It exposed the distinction between recorded state and counted state. Retain.

### Redundant/unnecessary instructions
No supported findings.

### Uncertain assessments
- RAILSPIKE.md effort study requires exact frozen source recovery. Numeric estimates are unavailable until recovery; earlier inherited estimates are explicitly not new ratings. The value of recovering historical scale sources for this small API slice is not assessed here.

No implementation, source recovery or runtime verification is claimed by this diagnostic.

## 2026-12-26 08:05 UTC: Step 2 handoff
*— orange · 2026-12-26 UTC*

### Necessary/useful instructions
- RAILSPIKE.md approval commit gate preserved the approved Step 1 content in verified commit 397fb4c75 before Step 2 drafting. Retain.
- Step 2 shared-component inspection found llms.txt is produced by LlmsTxtRenderer, correcting a draft's nonexistent static-file reference. Retain source-path checks.
- The effort ledger's frozen R1 manifest located three host-local sources. Their hashes match and a new dated Step 2 estimate is possible without backfilling the missing intake or Step 1 values. Retain historical distinction.

### Redundant/unnecessary instructions
No supported findings.

### Uncertain assessments
The Step 2 draft is longer than the approximately 600-word target because it includes the component inventory, named-user recovery condition and study provenance. A future template could put stable reference metadata behind one link while keeping scope and risks visible; no workflow change is authorized here.

## 2026-12-26: Step 3 handoff
*— orange · 2026-12-26 UTC*

### Necessary/useful instructions
- Step 3 source-backed risk validation exposed Application::ensureReadModel's intentionally stale compatible reads. The planned route refuses known stale state rather than inheriting a misleading absence. Retain early risk inspection.
- Canonical component reuse established that ReactionRecordParser already requires lowercase OpenPGP identity IDs and viewer_tags has the complete primary key needed for a bounded read. Retain; no new identity resolver or schema is needed.
- The approval commit gate saved Step 2 as 12f256734 before planning. Retain. No implementation started.

### Redundant/unnecessary instructions
No supported findings.

### Uncertain assessments
The first baseline had a tools-page Unicode URL expectation failure with PHP intl absent, before application changes. Installing the existing optional host capability and rerunning is environment recovery, not a feature dependency or application patch. Keep original failure and final rerun evidence distinct. Stage 1 includes the most wiring; if its implementation cannot remain atomic, split it before code changes while preserving its stable estimate history.


## 2026-12-26: Step 4 / Stage 1
*— orange · 2026-12-26 UTC*

### Necessary/useful instructions
- Approved Step 3 contents were committed and verified as 08fa5b98d before implementation setup; source edits began after creating the summary and reaffirming cycle estimate 0.45.
- Reusing the existing metadata, stale-marker, target-fetch and eligibility components kept the new snapshot query independent of bulk viewer-tag memoization and left global compatible-stale reads unchanged.
- Smoke checks caught a new fixture INSERT without explicit columns; corrected it, with LikeStateTest plus SqlInsertColumnsTest then 5/5 passed. The first focused run also caught an incorrect fixture cleanup helper; the existing method is remove().

### Redundant/unnecessary instructions
No supported findings.

### Uncertain assessments
The new route uses a transaction to read metadata, target and like state in one database snapshot. This is not a linearizable write receipt; concurrent later changes remain possible. End-to-end HTTP recovery and lifecycle evidence remain pending later stages.


## 2026-12-26: Stage 2 integration checks
*— orange · 2026-12-26 UTC*

### Necessary/useful instructions
- Target fetch inspection found fetchThread does not itself filter a hidden root. The read-only route now also requires the root post fetch to succeed, without changing existing read policies elsewhere.
- Real HTTP testing found the generic non-GET page gate intercepted the new route's method response, and sendText expects list-form header strings. Moving only the new dispatch before that gate and supplying `Allow: GET` fixes the API response. Public GET through FrontController succeeds with no hint/session; no-store and text/plain checked.
- Fixture cleanup must unlink directory symlinks before RebuildHistoryFixture::remove(); it does not follow their targets, but rmdir on a link warns. Test cleanup corrected without changing shared helpers.

### Redundant/unnecessary instructions
No supported findings.

### Uncertain assessments
Public and restricted-target tests use local fixtures, not deployment evidence. Lifecycle, signature/counting policy, real signed-write retries and reaction retraction still belong to later stages.
