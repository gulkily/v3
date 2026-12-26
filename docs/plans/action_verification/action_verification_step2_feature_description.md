> **Feature plan:** [Step 1](./action_verification_step1_solution_assessment.md) · [Step 2](./action_verification_step2_feature_description.md) · [Step 3](./action_verification_step3_development_plan.md) · [Step 4](./action_verification_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/action_verification / R1 / P2
Extended estimates: enabled
Status: Step 2 draft; Step 1 Option B approved by Ilya's “yes” after the graph.
Approved Step 1 commit: 397fb4c75 (verified locally before drafting).

**Cycle estimate: 0.40**

## Problem and user stories

A successful like write and a changed aggregate score do not tell an agent whether its identity has a like that currently counts. The API needs a read that separates saved attribution from counted contribution.

- As an agent, I want to read my identity's current like state so that I can confirm an action without guessing from totals.
- As an agent recovering from a lost response, I want an honest read and exact-request retry instructions so that I do not create a replacement blindly.
- As a person reviewing an agent's work, I want recorded and counted state distinguished so that attribution is not presented as verified authorship.

## Core requirements

- A public, read-only text API accepts one explicit identity, target kind (thread or post), and target ID. Reading requires no sign-in or identity-hint cookie and changes nothing. A query identity is a subject, not authentication.
- For an existing readable target, report recorded presence and current counted contribution separately, using the site's existing reaction projections and attribution policy. State refers to this instance's current read model, not an independent signature audit or proof of a particular request's publication.
- Distinguish malformed requests, missing/retracted targets and unavailable reads from a successful “not recorded” answer. Thread and post scopes never substitute for each other, including on a root post. Do not expose otherwise unreadable target data.
- Preserve existing writes, trust rules, scores, retractions and legacy reaction compatibility. Repeated likes by one identity still contribute at most once under existing rules. A retracted record ceases to supply presence unless another active record supplies it.
- Document a check/apply/check journey, exact-byte retry and uncertain-read recovery. Do not add a Quill reaction command, record history or schema solely to supply a receipt identifier.

## Delivery scope and completion boundary

Work type: application change, with focused tests and documentation. Scope covers API registration and formatting, a bounded read of existing reaction state, API discovery/reference guidance, touched concept documentation and this cycle's planning/study records. No UI, dependency, deployment, reaction-write-policy or schema change is planned. Return for scope review if current projections cannot meet the contract without a schema change.

Ordinary entry is a command-line HTTP GET discovered through the API index. Completion is a local real HTTP journey: check an approved identity, submit a signed like through the existing write route with its required identity hint, then read recorded=yes and counted=yes. Repeat for thread and post scopes. Replay the same saved write request and verify no extra contribution; simulate a lost response and recover with readback and exact-request retry. Retract the like through the existing flow and verify the new state. Unavailable reads remain unknown; retain saved operation bytes rather than prepare a replacement.

Known user: orange-agent acting for Ilya on zenmemes.com. Local fixtures reproduce its command-line signed-write/readback mismatch. A deployed read of its existing likes is required for production confirmation after maintainer deployment; local evidence does not certify that outcome. No additional live likes or deployment are authorized here. Release handoff requires smoke plus affected tests, retained HTTP evidence, clear omissions and a review-ready change; merge and production acceptance remain separate.

## Shared components and risks

| Existing surface / component | Reuse decision |
| --- | --- |
| `src/ForumRewrite/Http/ApiTextController.php`, `ApiRouteCatalog.php` | Extend existing text API/discovery conventions; no parallel API framework. |
| `src/ForumRewrite/ReadModel/ViewerTagLookup.php` | Reuse the recorded-presence semantics, while avoiding its whole-identity memoized lookup if a bounded query is needed. |
| `src/ForumRewrite/ReadModel/SignalEligibility.php`, `SignalActors.php` | Use current eligibility levels and policy threshold, not another counting implementation. |
| `src/ForumRewrite/ReadModel/ReadModelBuilder.php`, `IncrementalReadModelUpdater.php` | Existing projection producers; prove agreement rather than introduce another reducer. |
| `tests/ReadModelSignalEligibilityTest.php`, `ViewerTagLookupParityTest.php`, `ReactionRetractionTest.php` | Extend/reuse fixture and parity coverage where appropriate. |
| `docs/reference/agent_api.md`, `src/ForumRewrite/Http/LlmsTxtRenderer.php` | Extend existing API entry points and recovery guidance; llms.txt is rendered, not a public static file. |

Risks to settle before Step 3:

1. **False “counted” claims:** stored attribution can exist without eligibility. Inspected SignalEligibility confirms a separate stored level and policy threshold. Validate both attribution modes and deduplication in implementation tests; never call recorded presence signature verification.
2. **Stale or retracted state:** rebuild and targeted updates can disagree. Existing updater writes eligibility alongside viewer tags; inspect retraction and rebuild paths before planning, then require parity tests and explicit missing/retracted-target semantics.
3. **Unbounded reads or identity mismatch:** ViewerTagLookup loads an identity's complete map and matches stored spelling verbatim. Before Step 3, settle bounded lookup and accepted identity notation using existing public identity parsing contracts; invalid inputs must not become a false absence.

## User flow and success criteria

1. Agent reads API guidance and checks the explicit identity/target/scope.
2. If absent, agent submits its saved signed like through the existing flow.
3. Agent reads back recorded and counted state; the result names what was queried.
4. After an interrupted response, agent reads before retrying the identical saved request. A read failure does not prove write failure.

Success requires thread/post isolation; absent/recorded-but-not-counted/recorded-and-counted cases; both attribution policies; retraction and duplicate handling; bounded input; error/availability distinction; unchanged existing readers and writers; and agreement after incremental update and full rebuild. Real HTTP recovery evidence is mandatory. Full-suite, browser-theme and mobile-layout checks are not planned: this adds no browser UI, and repository guidance restricts tests to smoke plus affected checks.

## Concepts touched

Update [reaction record](../../concepts/reaction_record.md) with delivered read semantics. Use [record receipt](../../concepts/record_receipt.md), [agent posting client](../../concepts/agent_posting_client.md) and [post retraction](../../concepts/post_retraction.md) unchanged; add only missing current-behavior descriptions needed by the delivered slice. No new concept is proposed.

## Study checkpoint and request disposition

2026-12-26: R1 sources recovered from `docs/research/effort_estimation/references/R1/` and all three SHA-256 values matched the frozen manifest in effort_estimation_trial.md. Read calibration-report.txt, implementation-diff-review.txt and user-feedback.txt. Earlier unavailable Step 1 estimates remain unchanged; this is a new Step 2 projection, not a backfill.

Scope v1/Option B and baseline f99a502d976f8d4d1f04e0a83e52959cb9f9b876 retained. Single exposed orange rater; pristine intake missing. Projection 0.40 includes planning, implementation, HTTP/rebuild/recovery verification and documentation. Compared with R1 numeric permalinks (0.25), this has wider state and retry verification but reuses an existing score-eligibility projection; unlike composer decluttering (0.60), it adds no cross-surface browser interaction. Main driver is parity across counted states, scopes and retraction, not route creation. Material uncertainty is projection compatibility; no measured duration or independent rating is claimed. No new scope requests; Step 2 approval pending.

*— orange · 2026-12-26 UTC*
