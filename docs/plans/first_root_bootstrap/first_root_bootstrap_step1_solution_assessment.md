> **Feature plan:** [Step 1](./first_root_bootstrap_step1_solution_assessment.md) · [Step 2](./first_root_bootstrap_step2_feature_description.md) · [Step 3](./first_root_bootstrap_step3_development_plan.md) · [Step 4](./first_root_bootstrap_step4_implementation_summary.md)

Debug mode: enabled (project marker). [Debug log](./first_root_bootstrap_debug_log.md)

Effort study: `railspike-effort` / `v3/first_root_bootstrap`; host ledger [first_root_bootstrap.md](../effort_ledger/first_root_bootstrap.md). Standing P2 enrollment. New cycle.
Extended estimates: enabled

**Cycle estimate: 0.6**

Status: Step 1 approved 2026-12-26

Approved Step 1 (Ilya, 2026-12-26): "approved step 1", as written: Option A. The two open questions stand as written: the demo operator seed stays, and `/local/` does not get the button.

Epic: item 2 of the [fresh install checklist](../fresh_install_checklist.md). Feedback: PF-20261130-F09. Base: `main` at `427e6bc` (PR #627 merged).

# Step 1: Solution Assessment — First root bootstrap

Storage changes: none in any option. No read-model table, column or index is added, changed or removed. A and B write one approval seed, the record format local trust already writes. C also keeps a one-time setup code in a file under `state/`, outside the read model.

## Original Query

Continue the v3 fresh install epic in gulkily/v3 (Railspike, staged cycles). Next: item 2 `first_root_bootstrap` (PF-20261130-F09), Railspike Step 1. Nothing is approved for it. Its "become the first operator" button belongs on the welcome page as a first step; there's no placeholder for it yet. Re-check the checklist's reuse inventory for item 2. Keep it consistent with basic-first item 8 (docs/plans/basic_first_checklist.md). Write Step 1 on a new branch.

Feedback item: "If we show the local development page, make it easy to bootstrap the first root user(s). We already do this via message import, so maybe this is its own task." Done when: "On a fresh local install, the first person can make their browser key a root key from the local page in a click or two, without importing content first."

## Problem Statement

On a new local copy, the only ways to become an operator are the terminal (`./v3 approval seed`) or pulling messages from zenmemes.com.

## What the code does now (`427e6bc`)

- An approval seed makes a key an operator (`ApprovalPolicy::isOperator`). Root and operator mean the same thing here.
- Local trust already seeds a browser's key from the page: `LocalDevelopmentRemoteController::trust` calls `LocalWriteService::seedApprovedIdentity`. It runs behind the loopback guard and token of `LocalDevelopmentImport`, and only after zenmemes.com vouches for the key.
- Account's Continue button makes a browser key. "Make root…" (`operator_grant.php`) lets an existing operator make another key root.
- Every new copy carries a demo operator seed for `openpgp:0168ff20…` from `resources/local_seed/`. Its private key is not in the repository.
- `TestingSelfApproval` and Account's "Approve current account" are test-only; the inventory rules them out as a model.
- The welcome (`getting_started.php`) is an ordered list of links. It shows until the first import or thread.

## Fit with basic-first item 8

The welcome stays plain markup that reads in order before styling. The new first step is a list item with one button and a line of text. Without script it says to run `./v3 approval seed` in the terminal, because a browser key needs script anyway. Whether this browser is already the operator is decided before paint, as "Make root…" does. Item 8's signal treatment applies to the welcome unchanged.

## Concepts touched

- [Fresh install welcome](../../concepts/fresh_install_welcome.md): gains a first step; every option.
- [Operator grant](../../concepts/operator_grant.md): later operators still come this way; every option.
- [Local development import](../../concepts/local_development_import.md): shares its guard and token; A and B.
- [Local development server](../../concepts/local_development_server.md): `./v3 start` prints the setup link; C.

## Option A — The local machine proves it, first operator only

**Estimate: 0.6**
Driver: the "first operator" rule and making a key in the same click. Uncertainty: how the demo seed counts.

The welcome's first step is "Become the operator". It works on the loopback dev server, behind the guard and token the local page already uses. It shows only while no operator exists besides the demo seed. One click makes a browser key if there is none, then writes an approval seed for it. The step then reads "You are the operator" and links the key's root approval page. More operators come through "Make root…".

- Pro: one or two clicks, nothing to copy, and reuses local trust's write.
- Pro: "first" has a plain rule that needs no new storage.
- Con: anyone at the machine counts as the first person, as with every local tool.

## Option B — The local machine proves it, any time

**Estimate: 0.5**
Driver: a button on two pages. Uncertainty: none of note.

As A, but with no "first" rule. Any browser on the local machine can make its key an operator at any time. The button sits on the welcome and on `/local/`, since the welcome goes away after the first thread.

- Pro: the simplest rule; still useful after an import, which carries no seeds.
- Con: it is not "first root"; a copy can gather operators without a record of who allowed them.

## Option C — A one-time setup link from the terminal

**Estimate: 1.0**
Driver: a new code, its lifetime, and a public-server path. Uncertainty: security review of a public first-visit claim.

`./v3 start` prints a one-time setup link, like a notebook server's token. Opening it shows "Become the operator", which works once and only with that code. The same link could later bootstrap a deployed server.

- Pro: proves the person holds the terminal, and works beyond loopback.
- Con: an extra copy-and-paste step, a new secret to store, and public-server scope this epic did not ask for.

## Recommendation

Option A. Vertical slice: on a fresh clone, run `./v3 start` and open the printed address. Click "Become the operator". The step reads "You are the operator", and Tools shows operator tools. Recovery: a failed write shows a short message with Details and Retry; the seed command in the terminal always works.

Open questions for you:

1. Should becoming the operator also remove the demo operator seed? A leaves it; a change to the seed could go with item 3, `seed_first_post`.
2. Imported copies start with no real operator, and the welcome is gone by then. Should `/local/` also offer the button under A's rule?

*— Claude · 2026-12-10 UTC · Model: claude-opus-5-5 (configured; serving model unverified) · Reasoning effort: unavailable*

## Study checkpoint

2026-12-10 — Intake, `v3/first_root_bootstrap`, scope v1, R1/P2; R1 hashes not re-verified. Intake **0.7**, recorded after reading the epic checklist, the feedback item and item 1's records, before reading code. Single exposed Claude rater.

2026-12-10 — Step 1 handoff. Starting revision `427e6bc`. Projected total **0.6** for Option A; option estimates A 0.6, B 0.5, C 1.0, non-additive. The drop from intake: `seedApprovedIdentity` and the local guard and token already do the hard part. Read before rating: `FreshLocalCopy`, `getting_started.php`, `LocalDevelopmentRemoteController`, `seedApprovedIdentity`, `ApprovalPolicy`, `RootApprovalPageController`, the local seed and Account's key card.
