> **Feature plan:** [Step 1](./action_verification_step1_solution_assessment.md) · [Step 2](./action_verification_step2_feature_description.md) · [Step 3](./action_verification_step3_development_plan.md) · [Step 4](./action_verification_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/action_verification / R1 / P2
Extended estimates: enabled
Status: Step 3 draft; Ilya approved Step 2 with “yes” after the scope/approval request.
Approval commits verified: Step 1 397fb4c75; Step 2 12f256734.
Branch: agent/action-verification; baseline f99a502d976f8d4d1f04e0a83e52959cb9f9b876.

**Cycle estimate: 0.45**

## Completion Contract

An agent discovers `GET /api/get_like_state` through `/api/` and asks for `identity_id`, `target_kind=thread|post`, and `target_id`. A successful text response echoes those inputs, names `Tag: like`, and gives separate `Recorded: yes|no` and `Counted: yes|no` fields. It describes this instance's reaction projection, not signature verification or the fate of one particular request.

Use the canonical retained identity spelling `openpgp:` followed by exactly 40 lowercase hexadecimal characters, as ReactionRecordParser requires. Reject profile slugs, uppercase aliases and malformed/array inputs with 400 rather than reporting false absence. A well-formed identity need not have a profile or approval. Target IDs are nonempty single-line strings with a documented maximum of 256 bytes; controls are rejected. Query parameters must be scalar strings. Scope never falls back between a root post's thread and post reactions.

Existing readable, nonretracted targets return 200, including when no like is recorded. Missing, hidden or retracted targets return 404 without reaction data. Non-GET methods return 405. Known-stale or unreadable projection state returns 503 with no yes/no answer; preserve existing host JSON failures and document that non-200 responses are unknown, even if they are not text. Use no-store headers. Preserve global site access rules and existing readers/writers.

Local acceptance uses ordinary HTTP signed writes with their identity hint, both scopes, exact-byte retries, a deliberately discarded write response, existing signed retraction, and reads before/after full rebuild. Retain HTTP evidence without private fixture keys or cookies. Smoke plus affected tests and documentation checks must pass or have explicit blocking findings. Full suite is not run. There is no browser UI, schema, policy, Quill or dependency change. A failed projection assumption requires scope review, not silent reducer repair.

For orange-agent on zenmemes.com, local replay proves the recovery procedure only. Maintainer deployment and a production GET of its existing likes remain pending external acceptance; no new live likes, merge, push or deployment is authorized by this plan.

## Key Risks

- **High risk: stale data presented as absence.** Application::ensureReadModel intentionally permits an old compatible database while a worker rebuilds. Add a route-local freshness refusal using existing metadata, repository-head and stale-marker contracts. Do not strengthen global publication guards or change the background rebuild lifecycle. Test deliberate staleness and unavailability before HTTP acceptance. This is a snapshot read, not a linearizable acknowledgement of a particular write.
- **High risk: wrong meaning of counted.** ViewerTagLookup records tag presence; SignalEligibility supplies eligibility, and its threshold follows the attribution setting. Use those fields directly, not a new signature/trust calculation. Tests must show counted rows agree with existing score semantics under both policies.
- **High risk: retraction/parity drift.** Inspected RetractionDeletion deletes the canonical reaction, and LocalWriteService::refreshAfterReactionRetraction invokes the corresponding targeted updater with rebuild fallback. Both rebuild and updater repopulate viewer_tags from remaining files. Require tests through those existing paths; do not change retraction policy or revive sweep diagnostics.
- Identity and boundedness are resolved by canonical parser spelling and a single indexed `(record_family, target_id, author_identity_id, tag)` lookup. ReadModelSchema already provides that primary key; no migration or whole-identity cache is needed. Verify the query plan during implementation.

## Stage 1

**Estimate: 0.12**

- Goal: Deliver the thread-like read as a discoverable vertical slice.
- Dependencies: Approved Step 3 and its verified commit; restore shared standards and debug state before Step 4.
- Expected changes: Add `ViewerTagLookup::likeState(PDO, string $targetKind, string $targetId, string $identityId): array` returning recorded/counted booleans from one current row and SignalEligibility::threshold. Do not change existing bulk methods or memoization. Add ApiTextController::getLikeState and wire the thread scope, request validation, GET restriction, freshness refusal, target visibility/retraction checks and no-store response. Register in route dispatch, known-path handling and API catalog. Stage 2 completes post scope before release.
- Verification approach: Focused tests for absent/recorded/counting threshold states, bad and array inputs, target errors, methods and stale refusal; demonstrate one bounded indexed lookup. Run smoke plus affected API/read-model tests. No production requests.
- Estimate details: Driver: existing dispatch and projection reuse; uncertainty: fitting freshness state into existing controller wiring without duplicate metadata machinery.
- Risks or open questions: A stale branch must stop before reporting absence. Validate with deliberate metadata/head mismatch; retain existing global rebuild behavior and return 503 locally.
- Canonical components/API contracts touched: `src/ForumRewrite/Application.php`, `Http/ApiTextController.php`, `Http/ApiRouteCatalog.php`, `ReadModel/ViewerTagLookup.php`, `ReadModel/SignalEligibility.php`, `ReadModel/ReadModelMetadata.php`; existing target-fetch closures and stale marker. No new equivalent score reducer.

## Stage 2

**Estimate: 0.06**

- Goal: Extend the same read contract to post likes, including root-post isolation.
- Dependencies: Stage 1 current-state and target-access guard passes.
- Expected changes: Complete target-kind mapping to post-reactions and existing post lookup. Keep output identical apart from echoed scope/ID. Keep one indexed row lookup; never sum thread/post reactions or require a profile.
- Verification approach: Add a root with different thread/post states and a reply with its own state; test invalid kind, unknown/retracted/hidden targets, unknown well-formed identities and canonical spelling rejection. Exercise the ordinary HTTP route without session or hint. Run smoke plus affected tests.
- Estimate details: Driver: shared handler/query reuse; uncertainty: retracted-post representation in existing fetch callbacks.
- Risks or open questions: A root is valid in both scopes but the states can differ. Prove isolation with different fixtures and do not infer kind from the ID prefix. Return 404 for inaccessible targets without naming their reactions.
- Canonical components/API contracts touched: The Stage 1 route, ApiTextController fetchPost/fetchThread closures, ViewerTagLookup, and existing Post/ThreadRepository target semantics. No change to get_post/get_thread output.

## Stage 3

**Estimate: 0.10**

- Goal: Prove lifecycle and score-policy parity for both scopes.
- Dependencies: Stages 1–2; tests compare the new read with existing projection semantics, not an invented counter.
- Expected changes: Extend relevant fixtures/tests for unapproved identities, duplicate same-identity records, claimed-only versus verified eligibility, legacy header forms and both attribution policies. Add response comparisons before/after incremental updates, rebuild, and reaction retraction with another remaining like where applicable. No application reducer change is planned.
- Verification approach: Reuse ReadModelSignalEligibilityTest, ViewerTagLookupParityTest, ReactionRetractionTest and RebuildHistoryFixture. Compare expected recorded/count states to eligible rows and existing score contributions, including duplicate collapse and unchanged bulk lookup results. Run smoke plus those affected tests and new focused coverage.
- Estimate details: Driver: policy/lifecycle combinations; uncertainty: fixture support for signatures and retraction. Reuse existing helpers rather than duplicate trust setup.
- Risks or open questions: A baseline projection discrepancy could make the requested answer misleading. Preserve failing evidence and pause dependent work for scope review if it needs write/reducer/schema changes; do not patch it under a test-only stage.
- Canonical components/API contracts touched: `ReadModel/ReadModelBuilder.php`, `IncrementalReadModelUpdater.php`, SignalEligibility and existing retraction mechanisms, used unchanged; focused fixture/test files may be extended.

## Stage 4

**Estimate: 0.10**

- Goal: Replay the agent's full recovery journey over local HTTP.
- Dependencies: Stages 1–3 pass; current model semantics are established.
- Expected changes: Add focused HTTP integration coverage using FrontendTestServer and existing signed-reaction/retraction fixture helpers. Run a real localhost server; retain concise request/response evidence in this cycle's folder, excluding keys/session material. Cover both scopes, recorded-but-not-counted and non-200 handling.
- Verification approach: GET absent state, apply saved signed like with hint, discard the response, GET state, retry the identical request, verify unchanged contribution, retract by existing flow, GET resulting state, rebuild and repeat GET. Also force an unavailable/known-stale read and verify no false absence; retaining exact request bytes is the recovery action. The discarded-response simulation does not claim a real network outage. Run smoke plus affected HTTP/reaction tests.
- Estimate details: Driver: real signed-write and retraction wiring; uncertainty: existing fixture lifecycle and asynchronous worker behavior.
- Risks or open questions: A unit-only pass cannot demonstrate orange-agent's recovery. HTTP evidence is mandatory; label production pending rather than substitute local results. Any failure blocks completion, with saved request/response evidence and next action.
- Canonical components/API contracts touched: `tests/Support/FrontendTestServer.php`, `SingleRequestHttpTest.php` fixture pattern, existing apply_thread_tag/apply_post_tag and prepare/create_prepared_retraction contracts; writers unchanged.

## Stage 5

**Estimate: 0.06**

- Goal: Deliver usable agent guidance and a review-ready handoff.
- Dependencies: Stage 4 evidence complete; no unresolved material correctness risks.
- Expected changes: Document discovery, exact input spelling, snapshot semantics, response/status examples and check/apply/check recovery in agent_api.md and LlmsTxtRenderer. Include both scopes and the identity-hint requirement on writes, not reads. Update the reaction-record concept, cycle index, ledger and implementation summary. Record reused concepts without implying new client features. Stage 5 owns shared documentation, final evidence curation and final diff review; earlier stages own their focused tests/corrections. Whole-cycle planning is not charged again per stage.
- Verification approach: Verify documented requests against local HTTP evidence; smoke plus all affected tests, including renderer/catalog consumers. Check paths, links, syntax and git diff --check; inspect final diff for duplicate logic, policy changes and unnecessary files. State full-suite not run and production unverified. No browser/theme/mobile checks: no UI changed.
- Estimate details: Driver: keeping discovery and recovery examples consistent; uncertainty: documentation tests requiring fixture expectation updates.
- Risks or open questions: Overclaiming certainty can undo a correct API. Make non-200/known-stale results unknown and explicitly distinguish recorded attribution from signature verification. No merge, push, deployment or live reaction is included.
- Canonical components/API contracts touched: `docs/reference/agent_api.md`, `Http/LlmsTxtRenderer.php`, `docs/concepts/reaction_record.md`, existing API catalog and tests; cycle records under docs/plans/action_verification and its ledger/index entry.

## Concepts touched

Change [reaction record](../../concepts/reaction_record.md) only to describe delivered read behavior. Use [record receipt](../../concepts/record_receipt.md), [agent posting client](../../concepts/agent_posting_client.md) and [post retraction](../../concepts/post_retraction.md) unchanged. Stage 5 verifies these links and source descriptions; no inventory survey or new concept is needed.

## Study checkpoint and verification baseline

2026-12-26: Scope v1/B retained, no enhancement requests. R1/P2 and debug/extended mode inherited; three frozen reference SHA-256 values rechecked against effort_estimation_trial.md. Single exposed orange rater; pristine intake and Step 1 numerical ratings remain missing/unavailable, not reconstructed. Step 2 projection 0.40 remains historical. Step 3 independently projects 0.45, reflecting explicitly discovered stale-read refusal and HTTP verification burden, still below the R1 composer comparison (0.60) and above the bounded numeric-permalink slice (0.25). Stage work estimates are not hours, percentage complete, independent outcomes or an additive cycle estimate. Stable identities are Stage 1–5 as scoped above; retain their original annotations for closeout.

Baseline command: `./v3 test --smoke ReadModelSignalEligibilityTest ViewerTagLookupParityTest ReactionRetractionTest`. Initial run: 541 run, 540 passed, one tools-page Unicode URL expectation failed. Isolated replay reproduced the failure; PHP intl was absent and ReadableUrlHosts explicitly falls back without it. Installed host php-intl (the package manager also updated PHP 8.4.28 to 8.4.29), without application changes. Rerun: 541/541 passed, zero failures; saved log: `/home/user/store/zenmemes-test-1/action-verification-baseline.log`. Application/source/test diff against baseline remains empty. This baseline does not certify the unimplemented API. Full suite not run. Step 3 is uncommitted pending approval; implementation is not started.

*— orange · 2026-12-26 UTC*
