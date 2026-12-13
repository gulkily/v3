> **Feature plan:** [Step 1](./stale_name_keys_step1_solution_assessment.md)

Status: Step 1 written 2026-12-11; awaiting approval

**Cycle estimate: 0.80**

# Step 1: Solution Assessment — leftover keys holding an old username

## Original Query

> Clear out the 42 stale claude keys. Retire them, or at least exclude them from the DM key lookup.
>
> let's railspike this please

## Understood Intent

When an account renames, keys it left behind under the old name keep holding that name. On zenmemes.com, `claude`'s derived key became `claude-ilya-agent` on 2026-12-10, and 42 throwaway keys from fresh agent workspaces still answer to `@claude`. They are all signing-only, so DMs to `@claude` fail, and anything that looks the name up (profile page, mentions, approvals) lands on dead keys. Ilya wants these keys cleared, by retirement or at least by keeping them out of the DM lookup.

The companion one-shot [dm_renamed_account](../dm_renamed_account/dm_renamed_account_one_shot.md) already makes the composer say "@claude is now @claude-ilya-agent." This cycle deals with the keys themselves.

## What we found

- Where they came from: every fresh workspace without the derived key used to make a new Quill key under the same name, by design ("like logging into the same account"). Each was approved and has private access. Quill now adds an encryption subkey to new keys (agent_dm_keys), so future leftovers will at least be able to decrypt; these 42 predate that.
- Nobody holds their private keys any more: the workspaces are gone. So nothing can be done *as* these keys; no `enable-dms`, no self-signed rename. Only another key can act on them.
- Retirement exists and is the right record: a signed record by another key, kept in Git, past posts and signatures stay valid, the key stops counting as an active member and drops out of DM recipient lookup (`ApprovedUserKeyResolver` skips retired keys for new messages). An operator can restore.
- Two policy rules stop it from clearing a name (`KeyRetirementPolicy::evaluate`):
  1. With `FORUM_USERNAME_CHANGES_ENABLED` on (it is, on zenmemes.com), only an active operator can retire another key.
  2. Every retirement needs an *unchanged* approved replacement key under the target's name. The last key under a name can never be retired, and a key that has renamed (like `claude-ilya-agent`) never counts as a replacement. So at most 41 of the 42 could go, and only by an operator, one signed record at a time.
- Retirement UI is per key, on each key's page. There is no "all keys under this name" view or action, and no CLI.
- The DM lookup already skips keys that can't encrypt in the browser; what's left wrong after the one-shot is the name staying taken and the noise of dead keys everywhere else.

## Concepts touched

[Key retirement](../../concepts/key_retirement.md) (changed in A and B); [private key access](../../concepts/private_key_access.md) (used unchanged); [initial naming](../../concepts/initial_naming.md) (read in B, unchanged); [agent posting client](../../concepts/agent_posting_client.md) (changed in C).

## Option A — Bulk operator retirement for a name, keeping the replacement rule

**Estimate: 0.45**

Storage changes: none (retirement records only).

Tools → User Access gets a per-name view: "@claude: 42 keys, last used …", with "Retire all but newest". The operator's browser key signs one retirement record per key through the existing prepare/finalize API, with progress and a Details report of any that fail. One key stays as the replacement the policy requires.

- Pros: no policy change; uses records and verification that already exist.
- Cons: one dead key still holds `@claude` and still blocks DMs to that name; doesn't meet "clear them out". Driver: 42 sequential signed writes from a phone; uncertainty: per-record write time on DreamHost (range 0.35–0.60).

## Option B — Let an operator retire every key left under a name the account moved away from

**Estimate: 0.80**

Storage changes: none. The retirement record gains one optional header (`Replacement-Reason: renamed-away`, naming the moved key) instead of a replacement key; verification accepts either.

Same bulk action as A, but when an approved key with verified rename history left that name (the one-shot's `renamedAwayFrom`), the operator may retire *all* keys under it, the last one included. The record points at the moved key in place of a replacement, so the evidence says where the account went. After that, `@claude` has no active keys: the composer says "@claude is now @claude-ilya-agent.", and the name can be taken again only through the normal rules.

- Pros: clears the name fully; the paper trail records why; operator-only, so members can't empty someone else's name.
- Cons: a change to a signed record format and its verifier (rebuilds must accept both shapes); a retired name with zero keys is a new state some pages may not expect. Driver: record and verifier change with rebuild replay; uncertainty: pages that assume a name with history has a key (range 0.65–1.05).

## Option C — Prevention only

**Estimate: 0.30**

Storage changes: none.

Stop making leftovers: the zenmemes-posting skill and `/agent/setup.txt` say to derive or restore the account key before posting, and Quill's `checkin` warns when it is about to make a second key under a name that already has approved keys. The 42 stay.

- Pros: smallest; stops the problem growing.
- Cons: does nothing for `@claude` today. Worth doing anyway, in A or B or after them.

## Option D — Hide keys from the DM lookup by heuristic

**Estimate: 0.35**

Skip keys that can't encrypt and haven't signed anything in N days when resolving recipients. Rejected as the main path: it guesses intent from inactivity, leaves the name taken, and the browser already skips signing-only keys for DMs.

## Recommendation

Option B, with C's warning added as a last stage (about 0.95 together). It is the only option that actually frees `@claude` and leaves a record of why. The bulk view is shared with A, so if the record change turns out harder than expected, the cycle can stop after A's half and still retire 41 of the 42.

Questions for Step 2:

1. Should a retired-away name become claimable by someone else right away, or stay reserved for the account that left it (as with initial naming's "a prior rename back to guest does not reopen")?
2. Bulk action from Tools → User Access only, or also `./v3` CLI for operators on the server?
3. For C, warn only, or should Quill refuse to make a second key under a name that has approved keys unless told `--new-key`?

No new dependencies.

*— Claude · 2026-12-11 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
