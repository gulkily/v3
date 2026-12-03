Cycle: `v3/sign_in_readout`; Mode: one-shot; Record/index: [this record](./sign_in_readout_one_shot.md) · [plans index](../README.md)
Debug mode: enabled ([log](./sign_in_readout_debug_log.md))
Effort study: `railspike-effort` / `v3/sign_in_readout`, protocol P2, reference R1 ([ledger](../effort_ledger/sign_in_readout.md))
Extended estimates: enabled

**Cycle estimate: 0.30**

Status: planned; next permitted action: implement.

Feedback: `PF-20261104-F22` (optional sign-in debug display).
Evidence: [problem definition](./sign_in_state_problem_definition.md).

## Original request

"can we one-shot the readout/diagnosis page, please?" (2026-12-03, after reading the problem definition and the draft Step 1 of `v3/sign_in_state`.)

## Authorization

The maintainer asked for the readout page as a one-shot on 2026-12-03. Scope: the readout page, the server answer behind it, one link to it, tests and docs. Excluded: the Pending pill fix, the `www` redirect, any change to sessions, keys, the name hint, approval or saved page copies. The draft Step 1 of `v3/sign_in_state` stays unapproved and uncommitted; this cycle is its first item taken alone.

## Outcome and work type

Application. A visitor opens **Sign-in check** and sees, for this browser and this address, every place that answers "who is this, and are they approved?". The page marks answers that disagree and offers one block to copy into a report. It works signed out and with no key. It shows only the visitor's own state.

## Approach and risks

- `GET /api/sign_in_readout` answers in `Key: value` text with what the server sees: scheme, host, session cookie, session identity, its username and approval, the name hint and the key it resolves to, and whether key bootstrap would run. Never cached. The session token is never sent.
- `GET /account/sign-in/` is a static page. `sign_in_readout.js` reads the browser's side (key, published key, remembered approval, saved page copies, offline helper), fetches the server's side, compares them and fills the tables.
- Account's Advanced section links to the page.

Risks:

- **Leaking another person's state.** The answer describes only the caller's own cookies. The hint is unproven, so for a hint the answer gives only what a profile page already shows publicly (key and approval). Checked by test.
- **Members-only sites.** The page must open when sign-in is broken, so both routes join the entry routes that need no session. They reveal nothing about content.
- **The readout disagreeing with real pages.** The server side calls the same resolvers pages use (`ViewerSessions`, `resolveViewerProfileFromIdentityHint`'s lookup), not a copy of their logic.

## Reuse decisions

- Page layout: `templates/pages/offline_health.php` (status card, `codebase-facts` tables, `tool-details.css`). Reused; no new CSS file.
- Server answer: `AuthApiController` gains one method beside `authenticationStatus()`. `RouteServices::sendText()` and `noStoreHeaders()` reused.
- Bootstrap state: `KeyBootstrapApiController::status()` already answers it; the page fetches that endpoint instead of repeating its rules.
- Browser keys: the `forum_pki_*` names used by `member_approval.js`. Read only.
- Copy block: the copy pattern of the Offline Reading page if it has one, otherwise a read-only text area.

## Completion conditions

Entry: Account → Advanced → Sign-in check, or the address directly. Result: the six answers, any disagreements named in plain words, and a copyable block. Recovery: if the server answer fails or times out (10 s), the page still shows the browser's side and says which step failed. Handoff: PR open; the maintainer merges and opens the page on his phone. That phone check is the acceptance evidence and cannot be done from here.

## Concepts touched

Session, browser key, identity hint, approval, saved page copy: used unchanged. Proposed addition: sign-in readout.

## Verification and recovery plan

- New `SignInReadoutTest`: signed out; hint only; signed in and approved; hint naming someone else; method not allowed; no token in the answer; page renders.
- Smoke set plus tests that list routes (`UsageNamesTest`, API catalog tests).
- Browser check of the page in the local server, signed out and with a key.
- Reported failure (dropped sessions on the maintainer's iPhone): not replayable here. Unverified until he opens the page there.

## Starting revisions and branch

Baseline `f291472d` (`origin/main`); branch `feat/sign-in-readout`.

Planning commit: pending.

## Dated execution history

- 2026-12-03: plan written.

## Study history

- 2026-12-03 intake: **0.30**, after source inspection (the problem definition was the inspection), single exposed Claude rater.

*— Claude · 2026-12-03 UTC · Model: claude-fable-5-2*
