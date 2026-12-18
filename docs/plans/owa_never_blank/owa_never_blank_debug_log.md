# owa_never_blank Railspike debug log

## 2026-12-18 UTC — Step 1 handoff
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Debug state: enabled by repository marker `.railspike_debug_on`.
- Instructions read: AGENTS.md, RAILSPIKE.md (overview, approval commit gate, effort estimation), step1_solution_assessment.md; open_cycles Step 1 Revision 1 for the rule that unapproved step docs go straight to `main`.
- Sources: the maintainer's screen recording (34 s; ~11 s black, then white); the one-shot record and diff of `v3/owa_launch_bound` (PR #694); `public/service_worker.js` (`navCopyTarget`, `networkOrReader`, `networkFirstNavigation`); `templates/layout.php` (owa_resume script, launch images); basic_welcome Step 1.

### Necessary/useful instructions
- step1 "Original Query first, preserve the request": kept all three messages, including "Replace 694", which sets this cycle's relationship to the one-shot. Retain.
- AGENTS.md "Storage changes line in every Step 1 option": stated once for all options since none touch storage. Clarify that one shared line is enough when every option says none.

### Redundant/unnecessary instructions
- No supported findings.

### Inapplicable instructions
- Step 1 reminder about /new or /clear: there was discussion before this Step 1, so the reminder applies; included in the handoff.

### Uncertain assessments
- Whether replacing an open one-shot should reuse its cycle ID or start a new one. Chose a new ID (`v3/owa_never_blank`) with a replacement link, following "distinct follow-up cycles get distinct IDs".

## 2026-12-18 UTC — Step 1 approval
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Approval: "Approve step 1" from the maintainer, with answers to both questions (private copies yes; trace operators only) and a request to file Option C as a task. Recorded as Revision 1 and in the `Status:` line; no substantive change to the options.
- Option C filed as backlog item PF-20261218-F01 rather than in todo.txt (AGENTS.md: todo.txt only on explicit request).
- Branch `feature/owa-never-blank` created from `main` at approval, per the open_cycles rule; plans stay on `main`.

## 2026-12-18 UTC — Step 2 handoff
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Read step2_feature_description.md and the writing style. Inspected `templates/layout.php` (owa_resume runs before the theme stylesheet), `pwa_registration.js` and `offline_health.js` (tap times and missing-worker launches already recorded on the device), and the kept_page_copies, usage_reports and visit_tree concepts.
- Discovery: D can extend the existing Offline Reading page and its copyable report instead of adding a Tools page; this narrows D.

### Necessary/useful instructions
- "Known user or environment": forced naming the maintainer's iPhone as acceptance and ruling out desktop checks as proof. Retain.
- "Shared component inventory": surfaced that launch evidence already exists in `pwa_registration.js`. Retain.

### Redundant/unnecessary instructions
- No supported findings.

### Uncertain assessments
- Whether "operators only" can be enforced on a page the worker serves offline; Step 2 records it as a client-side, before-paint gate and leaves the mechanism to Step 3.

## 2026-12-18 UTC — Step 2 approval
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Approval: "approved step 2". Between the handoff and the approval, the maintainer asked how the change reaches his installed app. Answering it found that the worker's `activate` deletes every owned cache except `CACHE_NAME`, including the kept-copy cache, so each worker update empties kept copies once. Claude offered to add a check for it to Step 3 "unless you'd rather leave it"; the approval came without objection, so Step 3 carries it as an enhancement request within scope.

## 2026-12-18 UTC — Step 3 handoff
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Read step3 before/do/after. Inspected the worker `fetch` handler (`cacheableRequest`: `/assets/` answered only from `CACHE_NAME`, which holds the reader's assets), `activate` (deletes the kept-copy cache on update), `refreshOfflineReader`, the operator-status gate in `app_header.php`. Fetched the live home page: hashed asset names, 2.7 s to first byte on a good link.
- Discovery: a render-blocking stylesheet the reader doesn't use waits on the network with no limit; likely contributor to the white stage. Planned as Stage 2 with validation first.
- Vendored Step 3 says keep the draft uncommitted; this host commits on write (open_cycles Revision 1), so the draft goes to `main` with "awaiting approval".

### Necessary/useful instructions
- step3_do "include a stage that replays each reported failure": Stage 7. Retain.
- step3_do "Resolve each material risk before dependent work": put the stylesheet validation at the start of Stage 2. Retain.

### Redundant/unnecessary instructions
- step3_before/after "Keep the Step 3 draft uncommitted": overridden by the host's commit-on-write rule; the upstream text still says otherwise. Suggest updating upstream (already planned in open_cycles).

### Uncertain assessments
- Stage 6 operator gate offline depends on a stored operator list; left as a stage risk.

## 2026-12-18 UTC — Step 3 Revision 1
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- The maintainer rejected 3 s and then 1 s as the launch limit. Revised to no wait: the device answers every launch first (kept copy, reader, or Still loading). Stage 1 changes #694's race instead of applying it as is. No new storage.

## 2026-12-18 UTC — Step 4 handoff
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Read step4 before/do/after and the shared implementation standards. Seven stages plus one correction commit; smoke set plus changed tests 587/587; five browser checks ok; full suite not run.

### Necessary/useful instructions
- step4_do "Stage Boundary Protocol": running the related browser checks at each boundary caught the reload loop (Stage 1) and the stylesheet hang (Stage 1 → 2) before later stages built on them. Retain.
- step3_do "Resolve each material risk before dependent work": the held-stylesheet risk showed up as a concrete failure at the first boundary. Retain.
- implementation_standards "replay that condition or report it unverified": the replay check and the explicit "not verified on iPhone" line came from it. Retain.

### Redundant/unnecessary instructions
- step4_do "one stage-scoped commit per completed stage; do not batch": a gap found in Stage 4 during Stage 6 had no clear home. A separate "stage 4 correction" commit worked; the rule could name corrections to earlier stages explicitly. Clarify.

### Uncertain assessments
- Whether the vendored "keep drafts uncommitted" text should be followed over the host's commit-on-write rule; followed the host (open_cycles), as in Steps 1–3.
