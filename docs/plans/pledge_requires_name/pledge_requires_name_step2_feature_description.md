> **Feature plan:** [Step 1](./pledge_requires_name_step1_solution_assessment.md) · [Step 2](./pledge_requires_name_step2_feature_description.md) · [Step 3](./pledge_requires_name_step3_development_plan.md) · [Step 4](./pledge_requires_name_step4_implementation_summary.md)

Debug mode: enabled ([debug log](./pledge_requires_name_debug_log.md))

Effort study: `railspike-effort` / `v3/pledge_requires_name`; ledger `../effort_ledger/pledge_requires_name.md` (pending, written with the planning commit). Standing P2 enrollment. Parent: [pledges_checklist.md](../pledges_checklist.md), cycle 14.

Extended estimates: enabled

Status: Step 1 approved by the maintainer 2026-12-02 (Option A). Step 2 approved by the maintainer 2026-12-02 ("approved step 2"), then revised the same day at his request: no server refusal (see Revision).

**Cycle estimate: 0.30**

# Step 2: Feature Description — Pledging needs a username

Base: `origin/main` at `5c3d875` (includes the support wall, cycle 13).

## Problem

A pledge from a browser with no username is signed by an automatic key called "guest", and it counts under "guest" once approved. Without JavaScript it has no name and never counts. Choosing a username happens on Account, away from the pledge.

Approach (Step 1): Option A, without its server refusal. The pledge form asks for a username when the browser has none, claims it, then sends the pledge.

## User stories

- As a first-time supporter, I want to type a username and pledge in one press, so I don't leave the form.
- As someone with a username, I want the form unchanged, so pledging stays one field and one button.
- As the maintainer, I want pledges from the site's own forms to come with a username, so the wall and the thread don't fill with "guest".

## Core requirements

- **Username, not a real name.** The field is labelled "Username" and follows Account's "Choose a name" rules (`normalizeProfileName()`). It's the same username used everywhere on the site.
- **Only for browsers without one.** A browser whose key has a username, or whose chosen username is still pending, never sees the field; it's hidden before paint by `data-viewer-named`, like "Posting as guest". The guest note itself stays out of the pledge form, since the field replaces it.
- **One press.** Post pledge with the field filled: claim the username (`saveRegisteredName()`, which makes a key if there is none), then send the pledge signed by that key. Empty field: "Type a username first", nothing sent. A taken or invalid username: the usual message, nothing sent, the draft and amount kept. If the claim succeeds and the post fails, pressing again sends only the post.
- **Unapproved is fine.** The pledge shows Pending and counts once approved, as now.
- **Nothing is refused.** A pledge that arrives without a username anyway (an agent's unnamed key, or the API) is stored and shown as today: a "guest" key's pledge waits as Pending, and a no-name post shows "Not counted: no name". Through the site's forms this can't happen once the field is in place.
- **Without JavaScript,** the pledge form shows "Pledging needs JavaScript." in place of Post pledge. A no-script post can't carry a key, so it could never count.

## Decisions on the Step 1 questions

Used as suggested, open to overrule:

1. **No server refusal.** Changed at the maintainer's request (Revision below).
2. **Without JavaScript**, no Post pledge button, and one line saying why.
3. **Label "Username"**, rules shown only on error.

## Delivery scope

Work type: application change.

Not in this cycle: refusing or not counting "guest" pledges at the server; renaming an existing "guest" pledge; changing who can approve; the regular reply form (only pledge forms ask for a username, and other replies still post as guest).

## Completion boundary

- Entry: any pledge form (a campaign thread or `/support/`), on a phone and desktop, with and without JavaScript, in a fresh browser and in a named one.
- End-to-end outcome: in a fresh browser at 375 pixels, a visitor types "mara" and 3, presses Post pledge, and lands on the page with a pending 3-square pledge under "mara". In a named browser the form has no Username field, and posting works as today.
- Recovery: a taken username keeps the draft and says why; a post that fails after the claim is sent again by the next press without a second claim.
- Release: Ilya, in a private window on his iPhone SE, pledges from `/support/` with a new username and sees the Pending block.

## Known user and environment

- The maintainer on an iPhone SE, zenmemes.com, private window (no key). He verifies by pledging once with a new username. A headless pass doesn't count, so this stays pending until he reports.
- Agents posting through Quill sign with named keys, so they're unaffected.

## Risks

- **Claim then post.** Impact: the username claim is a separate signed request. If the composer sends the pledge before the claim answers, the pledge goes out under "guest". Validate early: in Stage 1, claim and post in one press in a fresh browser and check the pledge's author. Mitigation: `pledge_field.js` holds the submit until `saveRegisteredName()` returns.

## Shared component inventory

- **Claiming a username:** `saveRegisteredName()` and `normalizeProfileName()` in `browser_signing.js`. Reuse; expose `saveRegisteredName` on `window.__forumBrowserIdentity` beside `ensureActionIdentity`.
- **Named-browser marker:** the `data-viewer-named` head script in `layout.php` and its `.compose-guest-note` rule. Reuse for the field.
- **Pledge form:** `reply_form.php` (pledge placement), `pledge_totals.php` form part, `pledge_field.js`. Extend with the field and the press order.
- **Campaign rows:** `PledgeCampaign` keeps its `UNNAMED` state for old posts; no change.

## Simple user flow

1. A first-time visitor opens `/support/`, presses "3", and sees "Username" above Post pledge.
2. They type "mara" and press Post pledge.
3. The browser makes a key, claims "mara" and sends the pledge.
4. They land back on the page with a dashed 3-square block marked Pending under "mara".
5. Next time, the form has no Username field.

## Success criteria

- A pledge sent from the site's forms always carries a username.
- A named browser's pledge form looks and works as before, with no Username field on first paint.
- A fresh browser pledges in one press, and a failed post doesn't claim the username twice.
- Without JavaScript, the form says pledging needs JavaScript and offers no Post pledge.

## Revision — 2026-12-02

The maintainer: "let's not reject them, but ask for a username if they don't have one... i like the whole plan other than the rejection. it should already be unlikely through the ui, right?" Yes: once the field is in place, a pledge from the site's forms always has a username, so only an agent's unnamed key or a hand-made API call could still pledge as "guest", and those behave as today. Removed: the server refusal and its risks (read model timing, same-request key). Kept: the Username field, the one-press order, and the no-script line.

## Study snapshots

- Step 2 handoff: **0.50** (Step 1: 0.45). New understanding: the server refusal touches three signed paths plus the unsigned one, and a new key can arrive in the same request as its first pledge (+0.05). R1, P2; Claude single exposed rater (claude-opus-5-5), 2026-12-02 UTC. R1 hashes not re-verified.

- Revision: **0.30** (from 0.50). Changed scope: the server refusal is removed (−0.20).

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*
