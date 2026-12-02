> **Feature plan:** [Step 1](./pledge_requires_name_step1_solution_assessment.md) · [Step 2](./pledge_requires_name_step2_feature_description.md) · [Step 3](./pledge_requires_name_step3_development_plan.md) · [Step 4](./pledge_requires_name_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./pledge_requires_name_debug_log.md))

Effort study: `railspike-effort` / `v3/pledge_requires_name`; ledger `../effort_ledger/pledge_requires_name.md` (written with the planning commit). Standing P2 enrollment. Parent: [pledges_checklist.md](../pledges_checklist.md), cycle 14.

Extended estimates: enabled

Status: Steps 1 (Option A) and 2 approved by the maintainer 2026-12-02. Step 2 revised 2026-12-02 (no server refusal). Step 3 rewritten to match and approved by the maintainer 2026-12-02 ("approved step 3").

**Cycle estimate: 0.30**

# Step 3: Development Plan — Pledging needs a username

Base: `origin/main` at `5c3d875`.

## Completion Contract

- Entry: the pledge form on a campaign thread and on `/support/`, on a phone and desktop, in a fresh browser, a named browser, and without JavaScript.
- End-to-end outcome: a fresh browser at 375 pixels types "mara" and 3, presses Post pledge once, and lands back with a pending 3-square pledge under "mara". A named browser's form has no Username field on first paint and posts as before. Without JavaScript the form says "Pledging needs JavaScript." and has no Post pledge.
- Recovery: an empty, taken or invalid username keeps the draft and amount and says why, and nothing is sent. A post that fails after the claim is sent by the next press without a second claim.
- Deployment: no schema change, no dependency, no new flag, no server change. Takes effect on every pledge form while `FORUM_PLEDGES_ENABLED` is on.
- Release condition: Ilya, in a private window on his iPhone SE, pledges from `/support/` with a new username and sees the Pending block. That stays pending in Step 4.

## Findings since Step 2

- `saveRegisteredName()` makes and publishes a key when there is none, then claims the name, and returns only when both are done. Holding the pledge's submit until it returns is enough for the pledge to be signed under the new username.
- Nothing on the server changes. Unnamed pledges that arrive another way behave as today.

## Key Risks

- **Pausing the composer's submit.** Impact: the composer's signed submit starts on the form's submit event; if it starts before the claim, the pledge goes out as "guest". Early validation: Stage 1 checks the pledge's author in a fresh browser before anything else. Mitigation: `pledge_field.js` listens first (capture), cancels the submit while a claim is needed, claims, then calls `form.requestSubmit(submitter)`.

## Stage 1

**Estimate: 0.15**

- Goal: the Username field and the one-press order.
- Dependencies: none.
- Expected changes: `reply_form.php` (pledge placement) adds a `Username` field (`data-role="pledge-username"`, `autocomplete="username"`) and a `<noscript>` line "Pledging needs JavaScript." A `:root[data-viewer-named]` rule hides the field before paint, and a `noscript` style hides Post pledge without script. The pledge form no longer shows "Posting as guest". `browser_signing.js` exposes `saveRegisteredName` on `window.__forumBrowserIdentity`. `pledge_field.js`: on submit, when the field is shown and the browser isn't named, claim first (empty: "Type a username first"; error: shown in the form's status, draft kept), then resubmit. A claimed name is remembered (the pending-name key), so a second press skips the claim.
- Verification approach: a `PledgeCampaignTest` render check for the field, its hiding rule and the `noscript` line, and that the regular reply form has none of them. A quick fresh-browser run checks the pledge's author (the Key Risk) before Stage 2. Smoke set.
- Estimate details: driver: the submit order; uncertainty: where the composer's submit can be paused cleanly.
- Risks or open questions: see Key Risks.
- Canonical components/API contracts touched: `saveRegisteredName()` and `normalizeProfileName()` (reused), `data-viewer-named` (reused), `reply_form.php` pledge placement and `pledge_field.js` (extended).

## Stage 2

**Estimate: 0.10**

- Goal: the whole flow in a real browser.
- Dependencies: Stage 1.
- Expected changes: `tests/browser/pledge_username.mjs`, reusing the support wall fixture and router.
- Verification approach: at 375 by 667: a fresh browser on `/support/` sees Username, presses "3", types "mara", posts once, and lands back with a pending 3-square block under "mara"; on reload, no Username field. An empty username and a taken one each keep the draft and say why. A post failed after the claim (route intercept) goes through on the next press, with one claim record. A named browser's thread form has no field in the first paint. No script: the `noscript` line, and no Post pledge. 21 themes at 375 and 1280: the field fits, no overflow.
- Estimate details: driver: the claim-then-fail replay; uncertainty: low.
- Risks or open questions:
  - Impact: the taken-name case needs another named key. Mitigation: the fixture already makes several named people.
- Canonical components/API contracts touched: the support wall browser fixture and router (reused).

## Stage 3

**Estimate: 0.05**

- Goal: documented and closed.
- Dependencies: Stage 2.
- Expected changes: the [pledge campaign](../../concepts/pledge_campaign.md) concept (pledge forms ask for a username; unnamed pledges from elsewhere behave as before), the [support wall](../../concepts/support_wall.md) note on guests, the pledges checklist (cycle 14 done), the ledger, debug log and closeout.
- Verification approach: smoke set plus `PledgeCampaignTest`, `SupportPageTest` and `SupportWallTest`; `git diff --check`; whole-diff review. The full suite is not run. The iPhone SE check stays pending.
- Estimate details: driver: docs; uncertainty: low.
- Risks or open questions: none.
- Canonical components/API contracts touched: concept inventory (two entries updated).

Concepts touched: pledge campaign, support wall. No matching item in `docs/feedback/items/`.

## Study snapshots

- Step 3 handoff (first version): **0.50**, with a server-refusal stage.
- Step 3 handoff (rewritten after the Step 2 revision): **0.30**. Changed scope: no server refusal (−0.20). Stage estimates 0.15, 0.10, 0.05, not summed. R1, P2; Claude single exposed rater (claude-opus-5-5), 2026-12-02 UTC. R1 hashes not re-verified.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*
