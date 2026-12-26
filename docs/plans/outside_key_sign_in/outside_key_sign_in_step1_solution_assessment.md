> **Feature plan:** [Step 1](./outside_key_sign_in_step1_solution_assessment.md) · [Step 2](./outside_key_sign_in_step2_feature_description.md) · [Step 3](./outside_key_sign_in_step3_development_plan.md) · [Step 4](./outside_key_sign_in_step4_implementation_summary.md)

# Step 1: Solution Assessment — Sign in with a key you already have

Cycle: `v3/outside_key_sign_in`; Mode: staged. [`nostr_bridge`](../nostr_bridge/nostr_bridge_step1_solution_assessment.md) waits for this cycle.
Debug mode: enabled — [debug log](./outside_key_sign_in_debug_log.md)
Effort study: `railspike-effort` / `v3/outside_key_sign_in`; host ledger [outside_key_sign_in.md](../effort_ledger/outside_key_sign_in.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.65**
Storage changes: no read-model change in any option. Options A to C add one table to a private server store (see Shared by every option).
Status: Step 1 written 2026-12-26; awaiting approval

## Original Query

> I have a related thought on this... Can you please outline in a couple sentences how much hassle it would be to accept MetaMask logins on localhost?
>
> New people coming to the system don't expect login to be as easy as it is. This is helping them experience just the right amount of friction they expect when registering, and a familiar path to do it. It's also a way to connect their accounts, for sure. So the vouch should be enough.
>
> Is there a way to make ourselves available and visible to MetaMask users with the extension installed without wasting cognitive [load] from unaware users?
>
> Yes, please update Step 1 with these. I support your other directions.

[Said in chat, 2026-12-26, after a review of `nostr_bridge` Step 1. The last line attached this sentence of Claude's, marked "100%": "Having a wallet doesn't mean wanting to use it here, so it should sit beside the normal path, not replace it."]

## Understood Intent

A newcomer who has MetaMask signs in with it and feels that they registered. The wallet vouches for the ZenMemes key in their browser. That key still signs their posts. People without a wallet see nothing new.

It also answers people who ask Ilya about Nostr. He wants to say that v3 supports it, and for that to be true.

## Problem Statement

Signing up is so quiet that newcomers can't tell it happened, and a member who loses every key has no way back in alone.

## What we checked (2026-12-26)

- **PHP can check wallet signatures without extensions.** A scratch script in plain PHP recovered the right address for 40 of 40 test signatures, in about 60 ms each. This machine has neither GMP nor BCMath. The signatures came from a Python library, not from MetaMask itself.
- **Wallets can be detected quietly.** MetaMask supports [EIP-6963](https://docs.metamask.io/wallet/concepts/wallet-interoperability): the page asks, and each wallet answers with its name and icon.
- **We already have most of "getting back in".** [`session_key_bootstrap`](../session_key_bootstrap/session_key_bootstrap_step1_solution_assessment.md) lets a live session vouch for a new key, with a record, a receipt and a Replaced pill. A wallet would be a second kind of voucher.

## Concepts touched

- [Initial naming](../../concepts/initial_naming.md): new entry point in A, B and C; changed in D.
- [Viewer session](../../concepts/viewer_session.md): used unchanged.
- [Approval acceptance](../../concepts/approval_acceptance.md): changed in B and C (a new kind of voucher).
- [Key retirement](../../concepts/key_retirement.md): used unchanged in B and C.
- New concept candidate: outside key (A, B, C).

## Shared by every option

- **Show it only when a wallet is detected.** Everyone else sees no button and no mention of wallets. Detection stays in the browser; the server learns nothing until the person presses the button.
- **Beside the normal path, never instead of it.** The button sits last, where people already choose a name and on Account. Posting without signing in stays as it is.
- **The wallet opens only on a press**, never on page load.
- **The wallet vouches; it doesn't sign posts.** It never moves money or asks for a transaction.
- **Linking grants no membership.** A new person's key is approved the way it is today.
- **A wallet address is private by default.** Anyone with the address can see its balance and history. The address and its signature stay in a private server store, out of Git, exports and downloads. The operator can still read them. "Show on my profile" is a separate choice.
- **One flag, off by default.** The first trial is on localhost. Elsewhere it needs HTTPS.
- **No third-party code.** We write the signature check ourselves.

## Option A — Sign in with a wallet

**Estimate: 0.45**
Storage changes: read model none; one private table.

A person presses "Sign in with MetaMask", signs one message, picks a name and sees "You're in". The site links the wallet to that name. The browser makes the ZenMemes key as it does today.

- Pro: the smallest version that gives newcomers a familiar step.
- Con: the link does nothing afterwards. A second browser gets no help from it.

Main driver: the signature check, the private store and the button states. Uncertainty: medium; real MetaMask behavior is untested.

## Option B — Option A, plus getting back in

**Estimate: 0.65**
Storage changes: as Option A.

A browser with no key signs in with the linked wallet. It makes a new key, and the wallet vouches for it. The new key gets the old key's membership, and the old key is marked Replaced.

- Pro: gives a way back after a browser loses its key, or someone loses every key.
- Pro: reuses the `session_key_bootstrap` records and screens.
- Con: a stolen wallet can now get into the account. The member's other browsers must show the new key, with a way to refuse it.
- Con: old private messages stay unreadable without a key backup.
- Con: a site rebuilt elsewhere from the public record has no wallet links, so people must link again.

Main driver: the second kind of voucher and its replay in rebuilds. Uncertainty: medium.

## Option C — Option B, for MetaMask and Nostr together

**Estimate: 0.85**
Storage changes: as Option A; Nostr links can be public records in Git.

The same button also appears for people with a Nostr signer. Nostr keys are meant to be shared, so the profile can show them.

- Pro: "Yes, you can sign in with Nostr" becomes true at once.
- Con: two signature formats and two kinds of link in one cycle, before either is tried.

Main driver: the second signature format and the public link record. Uncertainty: medium to high.

## Option D — A sign-up moment for everyone

**Estimate: 0.25**
Storage changes: none.

No wallets. Choosing a name becomes a short sequence: name, save your key backup, "You're in".

- Pro: reaches the many newcomers who have no wallet, phone users included.
- Pro: more people end up with a backup.
- Con: connects no other accounts, and helps only those who keep the backup.

Main driver: the screens and their failure states. Uncertainty: low.

## Recommendation

**Option B, tried on localhost first.** Getting back in is the lasting reason to link a wallet, and most of it exists already. Nostr follows as the second kind of key in its own cycle.

Option D deserves its own cycle soon after. The wallet button never reaches most newcomers, so B alone doesn't solve the problem for them.

Vertical slice for B: on localhost with MetaMask, a new person signs in, picks a name and posts. They clear the site's storage, sign in with the same wallet, and post again under the same name.

## Open questions for the maintainer

- **"May a wallet get you back in alone?"** Default: yes, for members. A restored key never gets operator powers.
- **"May one wallet link to two names?"** Default: no, one name per site.
- **"Any wallet, or only MetaMask?"** Default: any wallet that answers, shown under its own name. We test only MetaMask.
- **"Where does the button go?"** Default: beside "Choose a name" in the composer, and on Account. Not on the board or in the toolbar.
- **"Does disconnecting delete the link?"** Default: yes, at once.

## Limits

- iPhone browsers don't run the MetaMask extension. The button would appear there only inside the MetaMask app's own browser.
- Not tested: real MetaMask, any other wallet, Firefox, and speed on the production host.

## Enhancement Requests

- 2026-12-26, Ilya: a Nostr answer that is true. Disposition: Nostr sign-in follows as the second kind of key; `nostr_bridge` is parked until then. Approval: direction supported in chat.
- Related, not in scope: passkeys ([PF-20261224-F13](../../feedback/items/PF-20261224-F13.txt)). A passkey could later be another way back in, and works on iPhone.

## Study snapshots

- 2026-12-26 UTC, Step 1 handoff: **0.65** for Option B (A 0.45, C 0.85, D 0.25; alternatives, not summed). Rated after inspection and the scratch test; no pristine intake. Scope v1, reference R1, protocol P2, starting revision `04fa3c65`. Single exposed rater: Claude. R1 hashes not re-verified. Anchor: `v3/session_key_bootstrap` 0.80 at close.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
