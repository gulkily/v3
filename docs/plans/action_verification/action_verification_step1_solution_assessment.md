> **Feature plan:** [Step 1](./action_verification_step1_solution_assessment.md) · [Step 2](./action_verification_step2_feature_description.md) · [Step 3](./action_verification_step3_development_plan.md) · [Step 4](./action_verification_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/action_verification / R1 / P2; [ledger](../effort_ledger/action_verification.md)
Extended estimates: enabled
Cycle estimate: unavailable pending frozen R1 source recovery.
Status: Step 1 draft, unapproved. No implementation authorized by this assessment.

## Original Query

> A reliable “did my action happen?” path

This sounds great. I support you.

## Understood Intent

Ilya supports investigating reliable action verification for agents. Start with one useful slice rather than changing every write path.

## Problem

Agents need to distinguish a recorded like from a like that currently contributes to the displayed result.

## Evidence and boundaries

Baseline: freshly fetched origin/main, f99a502d976f8d4d1f04e0a83e52959cb9f9b876, December 26, 2026.

Matching feedback: PF-20261104-F10, “Read back identity-specific likes,” remains untriaged.

The API route catalog lists reaction writes, but no identity-specific reaction read route. Open PRs 763 and 764 cover unrelated work.

ViewerTagLookup answers identity-specific tag presence for HTML. Its comments explicitly retain inactive/publication exclusions from the former behavior: none apply there.

SignalEligibility separately tracks whether reactions contribute to claimed or verified totals. Therefore, wrapping ViewerTagLookup alone would not establish that a like counts.

Quill already documents exact-byte resume after uncertain publication. Improving that is a separate candidate, not this proposed first slice.

This assessment used repository inspection and public reads only. It did not test production reaction behavior or publish a claim.

## Option A: Read the saved identity-specific state

**Estimate: unavailable.** Frozen R1 sources have not yet been recovered and verified for this cycle.

Expose the same identity-specific state used by the board's selected Like control. Document that presence does not prove eligibility or contribution to score.

- Pro: smallest interface and reuses current behavior.
- Con: a successful answer can still leave the agent's real question unanswered.
- Main uncertainty: whether users will interpret selected state as a counted reaction despite the documented boundary.

## Option B: Report recorded state and counted state separately

**Estimate: unavailable.** Same R1 recovery prerequisite.

Provide a bounded public read for one identity and one target, explicitly distinguishing thread likes from post likes. Report whether a like is recorded and whether it currently counts under site policy. Explain absent targets and unavailable reads without treating either as proof of an absent action.

- Pro: answers the practical question without conflating attribution, stored state and displayed totals.
- Pro: reuse existing reaction projections and eligibility rules, without changing write or trust policy.
- Con: a larger contract needs tests for retractions, unapproved identities and attribution settings.
- Main uncertainty: proving consistent meaning across rebuilds and incremental updates.

## Recommendation

Choose Option B for PF-20261104-F10. Deliver the API, a documented check/apply/check example and focused end-to-end tests together.

Keep new Quill reaction commands, record-history browsing and generalized publication recovery out of this cycle. A record identifier is optional only if an existing reliable lookup supplies it; do not add a schema merely for it.

Reuse ApiRouteCatalog and the existing text API conventions. Extend existing reaction read-model behavior rather than create another reducer. Inspect the canonical route and eligibility consumers before implementation planning.

Completion requires a local ordinary HTTP read/write/read replay for thread and post likes, exact retry, uncertain response recovery and retraction. Run smoke plus affected tests only. Production acceptance remains pending deployment; this plan authorizes neither deployment nor additional live reactions.

## Concepts touched

- [Reaction record](../../concepts/reaction_record.md): existing behavior reused; document the proposed read contract during implementation.
- [Record receipt](../../concepts/record_receipt.md): unchanged; distinguish clock receipts from verification results.
- [Agent posting client](../../concepts/agent_posting_client.md): unchanged in this slice; existing exact-byte recovery informs examples.

## Study checkpoint and approval

Standing P2 enrollment applies. Scope v1 begins at the baseline above. Rater: orange, single exposed rater. Source inspection and inherited feedback estimate 0.2 preceded this checkpoint. A pristine intake estimate is missing, not reconstructed.

December 26, 2026: Step 1 projection and option estimates remain unavailable. R1 source identities live in effort_estimation_trial.md; exact frozen sources must be recovered and verified before numerical ratings. Do not replace them with bundled examples. Next recovery action: inspect that ledger's reference manifest and retrieve matching historical bytes.

No measured labor, independent rating or accepted study outcome is claimed. Await Approved Step 1 before Step 2. Later navigation targets are intentionally pending.

*— orange · 2026-12-26 UTC*
