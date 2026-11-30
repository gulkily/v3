# Agent response options off by default on new instances

Cycle: `v3/agent_responses_default_off`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Related: [JetLAG HQ site](../jetlag_site/jetlag_site_one_shot.md) (prompted the change).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./agent_responses_default_off_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/agent_responses_default_off.md)

Extended estimates: disabled

**Cycle estimate: 0.20 (intake)**

Status: implemented and verified locally; PR pending; next permitted action: maintainer review.

## Original request

2026-11-29, in chat, after flag recommendations for the JetLAG HQ instance: "please make agent response options off by default on new instances"

Feedback items: none match (searched `docs/feedback/items/` for agent repl, agent response, AGENT_RESPONSE).

## Authorization

Explicit request with a clear boundary: change defaults so a new instance starts with agent responses off. This record authorizes the change through an open PR. Excluded: changing the behaviour of existing instances that already pin these values, removing the features, LLM conversation recording/UI flags, merge and deployment.

## Outcome and work type

Application change. The three private flags in the registry's DEDALUS group default to off:

- `DEDALUS_AGENT_REPLIES_ENABLED` (legacy suggested agent replies): on → off
- `DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED` (legacy automatic agent replies): on → off (the private-config template already defaulted it to off; the registry disagreed)
- `AGENT_RESPONSE_REQUESTS_ENABLED` (readers request an agent response): on → off

Both default sources change together: `FeatureFlagRegistry` (used when nothing is set) and `PrivateConfigSchema` (written into a new `secrets.php` by `./v3 private-config`). `docs/examples/secrets.php.example` and the production runbook follow.

Allowed paths: those three files plus the runbook, tests that assert these defaults, this folder, the plans index and the ledger.

## Approach and risks

- "New instances" boundary: `./v3 private-config` writes every template key explicitly, so an instance whose `secrets.php` came from it already pins `true` for replies and requests and keeps them. Risk: an instance with a hand-written `secrets.php` that omits these keys, or no file, falls to the new default and loses agent responses on deploy. Mitigation: note in the PR and runbook how to check (`./v3 private-config view` shows `(file)` vs `(default)`) and how to pin them on.
- Tests that exercise agent replies may rely on the old defaults; they get explicit settings rather than weakening assertions.

## Reuse decisions

Existing flag definitions and schema entries; no new flag, setting or UI.

## Completion conditions

With no private value set, the three flags evaluate off and the Tools → Feature Flags page shows them off; a newly written private config has them `false`; an existing file with `true` still evaluates on. Release condition: an open PR.

Concepts touched: none.

## Verification and recovery plan

`./v3 test --smoke FeatureFlagEvaluatorTest PrivateConfigCommandTest LocalAppSmokeTest WriteApiSmokeTest` plus any test found depending on the old default. Full suite not run. Recovery: revert the defaults, or pin the keys to `true` in an instance's `secrets.php`.

Starting revisions and branch: `origin/main` `c694f4194`; branch `feat/agent-responses-default-off`.

Planning commit: `923fa77f3` (record, debug log and index only).

## Dated execution history

- 2026-11-29: record written; planning commit `923fa77f3`.
- 2026-11-29: defaults set to false in `FeatureFlagRegistry` (all three) and `PrivateConfigSchema` (replies and requests; automatic was already false there). `docs/examples/secrets.php.example` and the production runbook's Automatic Agent Replies section updated, including how to check whether an instance pins the values.
- 2026-11-29, discovery: 37 `WriteApiSmokeTest` tests exercise agent replies and relied on the old default (all passed on `origin/main`: 428/428 for the four classes). Rather than set flags in each test, the class turns both on in its constructor and restores the previous values in its destructor (the runner makes one instance per class, so this scopes the setting to the class). Three `finally` blocks that cleared a flag now set it back to `true`, so a later test in the class is not left with the new default.
- 2026-11-29: `FeatureFlagEvaluatorTest::testDefaultsMatchExistingSiteFlags` now expects off. `PrivateConfigCommandTest::testPrivateConfigRefreshTemplatePreservesValuesAndAddsComments` now checks both sides of the boundary: a file that pins `DEDALUS_AGENT_REPLIES_ENABLED => true` keeps it after refresh-template, and a file without `AGENT_RESPONSE_REQUESTS_ENABLED` gets `false`.

## Verification

- `./v3 test --smoke FeatureFlagEvaluatorTest PrivateConfigCommandTest LocalAppSmokeTest WriteApiSmokeTest`: 732 run, 732 passed.
- Other classes that touch agent replies: `./v3 test AgentReplyGenerationTest ApplicationServerTimingTest ExchangeDependenciesTest OpenAiCompatibleStructuredChatProviderTest ScriptureTaskLauncherTest SqliteLlmExchangeStoreTest AgentReplyCommandTest AgentReplyTaskTest AgentResponseGeneratorTest AgentResponseTaskTest ScriptureSourceTest ScriptureVerifiedReplyTest TaskQueueWorkerTest`: 81 run, 81 passed.
- Full suite not run.
- Not verified: production instances' private config. zenmemes.com keeps agent responses only if its `secrets.php` pins them; check with `./v3 private-config view` before or right after deploying.

## Outcome

Delivered: new instances start with legacy agent replies, automatic replies and reader agent-response requests off; private configs that pin values keep them. Recovery: pin the keys to `true` in `secrets.php`, or revert this change.

Commit/merge/publication status: completion commit pending at writing; PR to follow.

## Study history

- 2026-11-29 UTC, intake: **0.20**. Claude, single exposed rater.
- 2026-11-29 UTC, closeout: scope unchanged; test rework larger than expected; assessment **0.25**. Maintainer judgment pending; measured time unknown.

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5
