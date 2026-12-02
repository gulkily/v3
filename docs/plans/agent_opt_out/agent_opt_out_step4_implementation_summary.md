> **Feature plan:** [Step 1](./agent_opt_out_step1_solution_assessment.md) · [Step 2](./agent_opt_out_step2_feature_description.md) · [Step 3](./agent_opt_out_step3_development_plan.md) · [Step 4](./agent_opt_out_step4_implementation_summary.md)

Cycle: `v3/agent_opt_out`. Branch `plans/agent-opt-out`. Planning commits: Step 1 `2aa3e2b`, Step 2 `e5ee5c3`, Step 3 `87053e0` (verified before Stage 1).

Debug mode: enabled

Effort study: `railspike-effort` / `v3/agent_opt_out`; host ledger [agent_opt_out.md](../effort_ledger/agent_opt_out.md). Standing P2 enrollment.

Extended estimates: enabled.

**Cycle estimate: 1.10** (Step 4 entry; Step 3 value reaffirmed, single exposed Claude rater, 2026-12-02 UTC)

Approval: "approved step 3", 2026-12-02. No split was chosen, so Stage 7 stays in this cycle.

Tests: smoke set plus each stage's tests (`./v3 test --smoke …`); the full suite was not run.

## Stage 1 - Agent header, derived columns, feature flag

**Original estimate: 0.15**

**Retrospective: 0.15**

- Changes:
  - `PostRecord::$agent` and `PostRecordParser`: optional `Agent: yes|no` header; any other value is a parse error. Spec updated in `canonical_post_record_v1.md`.
  - Read model (schema 58): `posts.agent_declared` (the post's own header, cleared on retraction) and `posts.agent_tagged` (an approved key gave #agent), plus a partial index for declarations. Written by the full rebuild and by both incremental insert paths and the scoped reaction update.
  - New `Support\AgentMarker`: the marking rule in one place. `markedIdentityIds()` (identity's own latest value, or the latest value among approved keys of the same username), `markedCondition()` for SQL, `isMarked()` for loaded rows.
  - Feature flag `FORUM_AGENT_OPT_OUT_ENABLED`, off by default, site-mutable, in the Experience group.
- Verification:
  - New `AgentMarkerTest` (5 tests): header parsing, latest declaration marks earlier posts and a later "no" takes it back, guest posts, same-username keys, approved-only #agent with scoped and full rebuild agreeing, incremental post write.
  - Updated expectations: `FeatureFlagEvaluatorTest::testRegistryListsCurrentPublicFlags`, `ReadModelSchemaTest`, `EventWhenRecordTest` (now reads the schema constant instead of a literal).
  - `./v3 test --smoke AgentMarkerTest FeatureFlagEvaluatorTest ReadModelSchemaTest ScopedPostReactionUpdateTest EventWhenRecordTest CanonicalRecordParsersTest`: all pass.
- Notes:
  - Identity marking is computed per request from declarations, not stored per post, so a new declaration needs no re-derivation of older posts. The Stage 1 risk about propagation through incremental updates no longer applies.
  - The schema bump means one full rebuild on deploy.
- Estimate details: original scope as planned; no revision.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 2 - Member #agent mark

**Original estimate: 0.10**

**Retrospective: 0.15**

- Changes:
  - `LocalWriteService::applyPostTag` accepts `agent` while the flag is on, through the existing reaction record (`Target-Kind: post`). An unapproved key is refused: "Only approved members can mark a post as agent."
  - Retraction: `ReactionTarget` reports `is_agent_mark`; `requireRetractableReaction` lets the mark's author or a current operator retract it, the same rule as likes. The records table offers Retract for "Agent mark" rows, and `PostRecordList` labels them.
  - "Mark agent" button on reply cards and the root card for approved viewers while the flag is on; hidden once the post is marked. The existing "Agent" button (request an agent reply) is unrelated and unchanged.
  - Thread and post queries (`fetchThreadPosts`, `fetchPost`, `ThreadRepository`) now select `agent_tagged` and `agent_declared`.
- Verification:
  - New `AgentOptOutPageTest`: flag off refuses the tag and shows no button; flag on writes the record, sets `agent_tagged`, and the button leaves the marked reply.
  - `AgentMarkerTest::testAnAgentMarkIsDescribedAsRetractable`.
  - Updated `WriteApiSmokeTest::testReplyLikesRetractAndOtherReactionsAreRefused` for the new refusal text.
  - `./v3 test --smoke AgentOptOutPageTest AgentMarkerTest WriteApiSmokeTest::testReplyLikesRetractAndOtherReactionsAreRefused WriteApiSmokeTest::testApplyPostTagApiRejectsAnonymousViewerAndUnknownTag`: all pass.
- Notes:
  - The button is gated on the identity hint's profile being approved, as the retract control is, not on a signed-in session.
  - A retracted mark's receipt row still reads "Like" in the records table: receipts don't carry the tag, and `PostRecordList` assumes reaction receipts are likes. Left as is; logged for later.
- Estimate details: retrospective above the original because the thread page loads posts through `Application::fetchThreadPosts`, not only `ThreadRepository`.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

## Stage 3 - Quill marks agents by default

**Original estimate: 0.10**

**Retrospective: 0.15**

- Changes:
  - Server: `/api/text_rules` adds `"agent_marker": true` while the flag is on. The prepare/create routes take `agent=yes|no` (ignored while the flag is off) and write the `Agent:` header last. `SignedPostBundleValidator` accepts the header in client-signed records; the staging reason no longer calls it unsupported.
  - Quill (`quill.py`, `quill.pl`, `quill.php`, version `2026-12-02.2` after rebasing onto main, which had already used `.1`): signed records carry `Agent: yes` only when text rules advertise `agent_marker`, so older sites never stage an unknown header. The prepared flow always sends `agent`; sites without the feature ignore it. New `--human` sends `Agent: no`.
  - `/llms.txt` and `/skill.md`: one Agent policy line about marking, shown only while the flag is on.
- Verification:
  - `AgentOptOutPageTest::testWritersAndTextRulesCarryTheMarkerOnlyWhileTheFlagIsOn` (prepare route, text rules and guide, flag on and off).
  - `SingleRequestPostingTest::testSignedThreadCarriesAgentHeader`.
  - `tests/quill_client_test.py`: new `AgentValueTest`; all 43 pass. `QuillClientTest`, `LlmsTxtRendererTest`, `AgentPostingApiTest` pass.
  - `perl -c public/quill.pl`, `php -l public/quill.php`.
- Notes:
  - Pre-existing failure fixed: `PostLinkTest.test_thread_reply_and_older_server` failed on the base commit too; it expected `#reply-2`, but Quill prints `#post-reply-2`, which matches the page's `post-<id>` anchors. The expectation was stale.
  - claude's identity will declare itself on its first post with the new Quill after the flag is on.
- Estimate details: retrospective above the original for the server-side write paths, which the plan had under Stage 1.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
