> **Feature plan:** [Step 1](./shared_post_controls_step1_solution_assessment.md) · [Step 2](./shared_post_controls_step2_feature_description.md) · [Step 3](./shared_post_controls_step3_development_plan.md) · [Step 4](./shared_post_controls_step4_implementation_summary.md)

Debug mode: disabled
Effort study: `railspike-effort` / `v3/shared_post_controls`; standing P2 enrollment. Extended estimates: enabled.
Step 1: Option B approved 2026-12-25, saved in `a3e78f176` on `feat/shared-post-controls`.
Approval: Step 2 approved 2026-12-25 (“approved step 2”).

**Cycle estimate: 0.50**

Concepts touched: [high-traffic mode](../../concepts/high_traffic_mode.md), [browser keychain](../../concepts/browser_keychain.md), post format switch, post retraction. Proposed inventory addition: "remembered operator status", beside remembered approval.

## Problem

High-traffic mode serves one pre-built page to every viewer. The post's "…" menu on that page never shows Format or Retract, so authors and operators can't use them without opening a live copy of the page.

## User stories

- As a post's author, I want Format and Retract in my post's "…" menu on every page, cached or live, so I can fix my own posts.
- As an operator, I want Format and Retract on every post I may act on, so I can tidy other people's posts without a workaround.
- As any other viewer, I want a menu with only Reply and Flag, with no empty space where hidden controls sit.
- As the site operator, I want every shared page to stay identical for all viewers, so high-traffic mode keeps its speed.

## Core requirements

- Every eligible post's "…" menu contains Format and Retract in the shared HTML, hidden by default, on cached and live pages alike. Retracted posts and authority posts (identity, approval, invitation) stay without them, as today.
- Each such post card names its author's identity, so the browser can compare it with the key saved in `forum_pki_fingerprint`. A match shows that post's controls.
- The browser remembers whether its saved key is an operator, the way `member_approval.js` remembers approval. The server reports it alongside `approved=` from `/api/authenticate_identity` and from the existing `/api/auth_status` check. A remembered operator sees the controls on every eligible post.
- The head script in `layout.php` applies remembered status before first paint. The only change after paint is when the client learns that status changed during the visit.
- The server's checks stay as they are: `/api/prepare_post_format` and post retraction still refuse anyone who isn't the author or a current operator.

## Delivery scope

- Work type: application change.

## Completion boundary

- Normal entry: an author or operator opens a thread page served by high-traffic mode.
- End-to-end outcome: they open "…", choose Format → Markdown or Retract, and the action completes.
- Recovery: if remembered status is stale, the server refuses with its usual message and the browser updates its remembered status.
- Release condition: merged and deployed with high-traffic mode on.

## Known user and environment

Ilya, signed in as operator key `openpgp:b2d128…` in Firefox on desktop and on iPhone, on zenmemes.com with high-traffic mode on. Ordinary entry: open thread-20261225045616-dd097538 without a query string (`x-v3-high-traffic: hit`) and open "…". Success: the Format section shows, and switching to Markdown re-renders the post. If the section is missing after deploy, the browser hasn't learned operator status yet. One visit to any page with a signed-in session refreshes it; adding `?live` still works meanwhile.

## Risks

- **Stale operator status.** A demoted operator still sees controls until the next status check. Impact is low because the server refuses the action. Validate in Step 3 by testing a refusal; clear remembered status on sign-out and on a refusal.
- **Larger shared pages.** Every eligible post now carries hidden control markup. Validate early by measuring a long thread's page size before and after; keep the hidden markup minimal.
- **Server cost of reporting operator status.** `currentOperator` reads approval seeds. Validate that `/api/auth_status` stays fast with the extra line.

## Shared component inventory

- `templates/partials/retract_post_control.php`: reuse; render the controls for every eligible post, hidden, instead of only for the server-known viewer.
- `templates/partials/post_card.php`, `thread_root_card.php`: extend with the author identity on the card.
- `public/assets/member_approval.js` and the head script in `layout.php`: extend with remembered operator status; no new mechanism.
- `public/assets/post_retraction.js`: reuse unchanged for the actions.
- `src/ForumRewrite/Http/AuthApiController.php`: extend both responses with `operator=`.
- `RetractionAuthority::currentOperator`: reuse as the single source of operator status.
- `site.css` `[data-member-only]` rules: follow the same pattern for author and operator controls.

## User flow

1. An operator or author signs in; the browser remembers approval and operator status.
2. They open a thread page; the head script marks the page before paint.
3. Their eligible posts show Format and Retract in "…".
4. They switch a post to Markdown; the server checks authority and records it.

## Success criteria

- On a `x-v3-high-traffic: hit` thread page, the operator key sees Format on a post by another author.
- An author sees Format only on their own posts; a signed-out viewer sees only Reply and Flag.
- The cached page's HTML is byte-identical for every viewer.
- No visible change after first paint when status is unchanged.

*— Claude · 2026-12-25 UTC*
