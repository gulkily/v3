> **Feature plan:** [Step 1](./shared_post_controls_step1_solution_assessment.md) · [Step 2](./shared_post_controls_step2_feature_description.md) · [Step 3](./shared_post_controls_step3_development_plan.md) · [Step 4](./shared_post_controls_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `railspike-effort` / `v3/shared_post_controls`; standing P2 enrollment. Extended estimates: enabled.
Planning gate: Step 1 `a3e78f176`, Step 2 `daf3aba2b`, Step 3 `91268460a` on `feat/shared-post-controls`, verified.
Storage changes: none
Feedback: PF-20261111-B25

**Step 4 entry projection: 0.50** (Step 3 reaffirmed, unchanged)

## Stage 1 - Server reports operator status

**Original estimate: 0.08** (unchanged)

- Changes:
  - `AuthApiController.php`: `/api/authenticate_identity` adds `operator=1|0`; `/api/auth_status` adds it for approved sessions only. Both use `RetractionAuthority::currentOperator`, the same check the format and retraction routes use.
- Verification:
  - New `WriteApiSmokeTest::testAuthStatusReportsOperatorForApprovedSessions`: operator gets `operator=1`, approved member `operator=0`, signed-out viewer no line. Passed.
- Notes:
  - Cost: `currentOperator` runs two `git` commands, only for approved viewers who are active operators. The browser calls `/api/auth_status` only while its status is unknown (with backoff), not on every page, so no timing regression on page loads.
  - Correction after Stage 4: the smoke set found five `LocalAppSmokeTest` cases comparing `/api/auth_status` to `status=authenticated` exactly. They now accept the `operator=` line. No other code reads that response's body. `./v3 test LocalAppSmokeTest`: 173 passed.
- Retrospective stage-work assessment: 0.07.

## Stage 2 - Browser remembers operator status

**Original estimate: 0.08** (unchanged)

- Changes:
  - `member_approval.js`: remembers `forum_pki_operator_fingerprint` and `forum_pki_operator_checked` beside approval; sets `data-operator` on the root; `isOperator()`, `forgetOperator()` and `operatorFrom()` on `window.ForumMemberApproval`. A remembered member whose operator status is unknown asks `/api/auth_status` once (same backoff path), so members signed in before this change learn it. Losing approval or changing keys drops operator status.
  - `private_site_auth.js`: passes `operator=` from `/api/authenticate_identity` to `record()`.
  - `layout.php` head script: sets `data-operator` before paint, same rule as `isOperator()`.
- Verification:
  - `tests/browser/member_approval_contract.cjs` (node, no browser): updated the remembered-approval case to need known operator status; new cases for learning operator status, `forgetOperator()`, loss with approval, and another key's status. Passed.
  - `./v3 test PrivateSiteAuthTest AuthNavigationTest`: 17 passed.
- Notes:
  - Behaviour change: an approved member with no operator memory makes one `/api/auth_status` request after deploy; afterwards none.
- Retrospective stage-work assessment: 0.08.

## Stage 3 - Same controls for every viewer, hidden before paint

**Original estimate: 0.12** (unchanged)

- Changes:
  - `retract_post_control.php`: Format and Retract render for every eligible post (not retracted, not an authority post, author known), no longer only for the server-known viewer. Each owner element (dividers, Format group, Retract button) carries `data-post-controls data-author-identity="openpgp:…"`; on a compact card whose only row is the owner row, the row itself carries them. No wrapper element, so the existing child selectors in `content-interactions.css` keep working.
  - `layout.php` head script: writes one style rule before paint that hides owner controls unless the viewer is a remembered operator or the control's author matches the saved key. Without a usable key every one stays hidden.
  - `content-interactions.css`: hides owner controls when scripts don't run (`html:not([data-script])`); they need scripts to sign anyway.
- Verification:
  - `WriteApiSmokeTest::testFormatSwitchIsSharedMarkupMarkedWithTheAuthor` (was `…AppearsBesideRetractForAuthorsAndOperatorsOnly`): author, operator, other key and signed-out viewer get byte-identical post markup with the author marker. Passed.
  - `WriteApiSmokeTest::testRetractControlIsSharedMarkupForAnUnretractedPost` (was `…AppearsOnlyForTheAuthorOf…`): controls for every viewer, none after retraction. Passed.
  - New `tests/browser/shared_post_controls.mjs` (Chromium, uses the real head script and CSS): author sees only own posts, operator sees all, no key sees none, no scripts sees none, on thread cards and compact cards; losing `data-operator` mid-visit hides others' controls in place. Passed.
- Notes:
  - Page size: each eligible post gains the owner markup for viewers who couldn't see it before, about 1 KB uncompressed per post by the template's size (estimate; not measured on a rendered long thread).
  - Follow-up, out of scope: `retract_record_control.php` and `pledge_amount.php` still decide operator controls on the server, so cached pages miss them too.
- Retrospective stage-work assessment: 0.12.

## Stage 4 - A refusal corrects stale status

**Original estimate: 0.06** (unchanged)

- Changes:
  - `post_retraction.js`: when a format switch or retraction is refused with the server's operator message ("…approved operator…"), it calls `ForumMemberApproval.forgetOperator()`, which hides other people's owner controls in place; the server's message still shows. Other failures keep the status.
- Verification:
  - `tests/browser/shared_post_controls.mjs` refusal case: authority refusal forgets status once and hides only other people's controls; a network failure doesn't. Passed.
  - `tests/browser/member_approval_contract.cjs`: `forgetOperator()` case. Passed.
- Notes:
  - Limitation: on a compact card where the owner row is the whole control row, the feedback line hides with the row after a refusal. The server's message then isn't visible there; a thread page shows it.
- Retrospective stage-work assessment: 0.05.

## Stage 5 - Production check and records

**Original estimate: 0.10** (unchanged)

- Changes:
  - `docs/concepts/high_traffic_mode.md`: viewer controls are shared markup, shown before paint; refusal forgets operator status.
  - `docs/concepts/browser_keychain.md`: remembered approval and operator status beside the active key.
  - `docs/feedback/items/PF-20261111-B25.txt`: `Workflow: blocked` (deployment pending), evidence of the reproduction, dated note.
- Verification:
  - Smoke set (`./v3 test`): 530 run; the five `LocalAppSmokeTest` failures it found are fixed (see Stage 1 correction), and `LocalAppSmokeTest` then passed 173/173. Full suite not run.
  - Pending after merge and deploy: fetch thread-20261225045616-dd097538 with and without a session cookie, confirm `x-v3-high-traffic: hit` and identical bytes; Ilya opens "…" in Firefox on desktop and iPhone, sees Format, switches the post to Markdown.
- Notes:
  - Status: pending deploy. On success, move PF-20261111-B25 to `done`.
