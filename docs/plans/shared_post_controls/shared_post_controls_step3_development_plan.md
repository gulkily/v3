> **Feature plan:** [Step 1](./shared_post_controls_step1_solution_assessment.md) · [Step 2](./shared_post_controls_step2_feature_description.md) · [Step 3](./shared_post_controls_step3_development_plan.md) · [Step 4](./shared_post_controls_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `railspike-effort` / `v3/shared_post_controls`; standing P2 enrollment. Extended estimates: enabled.
Approvals: Step 1 (Option B) in `a3e78f176`; Step 2 in `daf3aba2b`, both on `feat/shared-post-controls`.
Approval: Step 3 approved 2026-12-25 (“approved step 3”).
Storage changes: none
Feedback: PF-20261111-B25 ("Post menu missing on cached pages"). Stage commits carry its `Feedback:` trailer; the item moves to `blocked` at merge and `done` after Stage 5. Effort snapshots are indexed in `docs/plans/effort_ledger/shared_post_controls.md`, created with the approved Step 3.

**Cycle estimate: 0.50**

Concepts touched: [high-traffic mode](../../concepts/high_traffic_mode.md), [browser keychain](../../concepts/browser_keychain.md), post format switch, post retraction. Inventory update in Stage 5: add "remembered operator status" beside remembered approval.

## Completion Contract

- Normal entry: an author or operator opens a thread page that high-traffic mode serves (`x-v3-high-traffic: hit`).
- Outcome: "…" shows Format and Retract on posts they may act on; switching to Markdown or retracting completes.
- Recovery: a stale remembered status leads to the server's usual refusal, and the browser forgets that status.
- Deployment check: on zenmemes.com, the cached HTML of one thread is byte-identical with and without a session cookie, and Ilya sees Format on thread-20261225045616-dd097538 in Firefox on desktop and on iPhone.
- Release condition: merged and deployed with high-traffic mode on.

## Key Risks

- **Stale operator status.** A demoted operator sees controls until the next check. Validate in Stage 4 with a refusal test. Mitigation: forget status on refusal and on sign-out.
- **Larger shared pages.** Hidden controls ride on every eligible post. Validate in Stage 3 by measuring a long thread. Mitigation: keep the markup as it is today; no extra wrappers.
- **Visible change after paint.** Authors and operators must see no shift. Validate in Stage 3 on a compact board card, where Retract sits inline. Mitigation: the head script writes the rules before first paint.

## Stage 1

**Estimate: 0.08**

- Goal: the server says whether the signed-in key is an operator.
- Dependencies: none.
- Expected changes: `authenticateIdentity` and `authenticationStatus` in `AuthApiController.php` add an `operator=1` or `operator=0` line. Both call `RetractionAuthority::currentOperator` for the session's identity.
- Verification approach: extend `AuthNavigationTest.php` for an operator, an approved non-operator and a signed-out viewer. Time `/api/auth_status` locally before and after.
- Estimate details: driver: two responses and their tests; uncertainty: how the controller reaches the repository root.
- Risks or open questions:
  - Impact: a slower session check on every page.
  - Early warning / validation: the timing comparison.
  - Mitigation: compute only for approved viewers.
- Canonical components/API contracts touched: `AuthApiController.php`; `RetractionAuthority::currentOperator` (reused, the single source); the `/api/auth_status` text contract gains one line.

## Stage 2

**Estimate: 0.08**

- Goal: the browser remembers operator status before paint.
- Dependencies: Stage 1.
- Expected changes: `member_approval.js` records an operator fingerprint from both responses, next to the approved one, and clears it on sign-out or a key change. The head script in `layout.php` sets `data-operator` on the root when the saved key matches. A change during a visit fires the existing approval-changed event.
- Verification approach: a browser test that a remembered operator gets `data-operator` before any script but the head script runs, and loses it after sign-out.
- Estimate details: driver: mirroring existing approval code; uncertainty: low.
- Risks or open questions: none beyond Key Risks.
- Canonical components/API contracts touched: `public/assets/member_approval.js`, `templates/layout.php` head script (both extended, no new mechanism).

## Stage 3

**Estimate: 0.12**

- Goal: every viewer gets the same controls, shown only to the right one.
- Dependencies: Stage 2.
- Expected changes: `retract_post_control.php` renders Format and Retract for every eligible post, no longer only for the server-known viewer. The control carries the post's author identity. The head script writes one style rule before paint: show controls whose author matches the saved key. A site.css rule shows them all under `data-operator`; otherwise they stay hidden, divider included. `post_card.php` and `thread_root_card.php` pass what the partial needs.
- Verification approach: update `WriteApiSmokeTest.php` for the new markup. Extend `tests/browser/post_retraction_menu.mjs` for author, operator and other viewer, on a thread page and a compact card. Measure a long thread's page size before and after.
- Estimate details: driver: template change plus three viewer cases; uncertainty: inline compact cards.
- Risks or open questions:
  - Impact: a shift after paint on compact cards.
  - Early warning / validation: the browser test captures before first paint.
  - Mitigation: style rule written in the head, not by a later script.
- Canonical components/API contracts touched: `retract_post_control.php`, `post_card.php`, `thread_root_card.php`, `site.css` (extended); `post_retraction.js` (reused unchanged).

## Stage 4

**Estimate: 0.06**

- Goal: a refusal corrects stale status.
- Dependencies: Stage 3.
- Expected changes: when the format switch or retraction is refused for authority, `post_retraction.js` tells `member_approval.js` to forget operator status. The page then hides the controls in place and shows the server's message.
- Verification approach: a browser test with remembered operator status that the server refuses.
- Estimate details: driver: one error path; uncertainty: low.
- Risks or open questions: none beyond Key Risks.
- Canonical components/API contracts touched: `post_retraction.js`, `member_approval.js`.

## Stage 5

**Estimate: 0.10**

- Goal: confirm on zenmemes.com for the reported user and finish records.
- Dependencies: Stages 1–4, merged and deployed.
- Expected changes: add "remembered operator status" to `docs/concepts/browser_keychain.md`. Note in `docs/concepts/high_traffic_mode.md` that author and operator controls are shared markup.
- Verification approach: replay the report. Fetch thread-20261225045616-dd097538 with and without a session cookie; confirm `x-v3-high-traffic: hit` and identical bytes. Ilya opens "…" in Firefox on desktop and on iPhone, sees Format and switches the post to Markdown. Run the smoke set and changed tests, not the full suite.
- Estimate details: driver: waits on deploy and Ilya's check; uncertainty: deploy timing.
- Risks or open questions:
  - Impact: the browser hasn't learned operator status at first.
  - Early warning / validation: Ilya's first visit.
  - Mitigation: any page with a signed-in session runs the status check; `?live` still works.
- Canonical components/API contracts touched: concept docs only.

*— Claude · 2026-12-25 UTC*
