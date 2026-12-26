> **Feature plan:** [Step 1](./shared_post_controls_step1_solution_assessment.md) · [Step 2](./shared_post_controls_step2_feature_description.md) · [Step 3](./shared_post_controls_step3_development_plan.md) · [Step 4](./shared_post_controls_step4_implementation_summary.md)

Debug mode: disabled
Approval: Option B approved 2026-12-25 (“i'm loving option b, please continue to step 2”).
Effort study: `railspike-effort` / `v3/shared_post_controls`; standing P2 enrollment. Extended estimates: enabled.
Concepts touched: [high-traffic mode](../concepts/high_traffic_mode.md), [browser keychain](../concepts/browser_keychain.md), post format switch, post retraction.

## Original Query

"Please help me look into why I can't change this post to Markdown format? Logged in as openpgp-b2d12875604b3844b7dd79695f7410d23f1c777b." Then: "The '…' menu has no Format section at all." Then, choosing between fixes: "Add controls in the browser: keep serving the pre-built page, and have the page add the author and operator controls after it loads. Let's work towards this, please. Can you check Pollyanna for more ideas?"

## Understood Intent

In high-traffic mode, every viewer gets the same pre-built thread page, rendered for nobody. The post's "…" menu then lacks Format and Retract, even for the author or an operator. Keep the pre-built pages and make those controls appear for the right viewer in the browser.

## Problem

Thread pages served by high-traffic mode (`x-v3-high-traffic: hit`) never show Format or Retract, because `retract_post_control.php` decides them on the server for a viewer the shared page doesn't have.

Evidence: `/api/prepare_post_format` accepts this operator key for thread-20261225045616-dd097538, and the same thread with a query string (a live page) shows the controls. The high-traffic Step 1 assumed pages had no identity-specific UI; these two controls are the exception.

## Ideas from Pollyanna

- Pollyanna ships every control in the shared HTML and marks it with a class (`beginner`, `advanced`, `admin`). `settings.js` shows or hides each class from browser preferences. The server still checks every action.
- `itsyou.js` compares the fingerprint saved in the browser with the page's author fingerprint and personalizes the page when they match.
- v3 already has the same pattern for members: `member_approval.js` remembers approval, and the head script in `layout.php` sets `data-member="approved"` before paint (cycle viewer_nav_prepaint).

## Option A: Author controls from the saved key

**Estimate: 0.30**

Every post's menu always contains Format and Retract, hidden. Each post carries its author's fingerprint. A small script compares it with `forum_pki_fingerprint` in the browser, like Pollyanna's `itsyou.js`, and shows the controls on a match.

Storage changes: none

- Fully client-side; no server change and no extra request.
- Covers the common case: people fixing their own posts.
- Operators still need a live page for other people's posts, so this doesn't fix the reported case.

## Option B: Option A plus remembered operator status

**Estimate: 0.50**

Option A, plus the browser remembers whether its key is an operator, the way `member_approval.js` remembers approval. The server already answers `/api/authenticate_identity` with `approved=`; it would add `operator=`. The head script sets a root attribute before paint, and CSS shows the operator controls on every post.

Storage changes: none (operator status comes from approval seeds, not the read model)

- Fixes the reported case and the author case, before first paint on most visits.
- Reuses the viewer_nav_prepaint path rather than adding a new mechanism.
- Remembered status can be stale for one visit after it changes; the server still refuses unauthorized actions.

## Option C: Ask the server after load

**Estimate: 0.60**

After the shared page loads, the browser asks a new endpoint which posts on the page this viewer may format or retract. Then it inserts the controls.

Storage changes: none

- Always current; no remembered state.
- Adds a request and server work to every thread view, which is the load high-traffic mode exists to avoid.
- The menu changes after paint, against the goal of removing post-paint changes.

## Recommendation

Option B. It fixes the reported bug and the author case with state the browser already keeps, and follows the existing member pattern. Live pages keep rendering the controls on the server, so browsers without JavaScript lose nothing there. It is one vertical slice under 1.0, so no split is needed.

*— Claude · 2026-12-25 UTC*
