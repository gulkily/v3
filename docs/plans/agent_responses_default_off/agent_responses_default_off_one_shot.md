# Agent response options off by default on new instances

Cycle: `v3/agent_responses_default_off`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Related: [JetLAG HQ site](../jetlag_site/jetlag_site_one_shot.md) (prompted the change).

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](./agent_responses_default_off_debug_log.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/agent_responses_default_off.md)

Extended estimates: disabled

**Cycle estimate: 0.20 (intake)**

Status: planned; next permitted action: implementation on `feat/agent-responses-default-off`.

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

Planning commit: pending.

## Dated execution history

- 2026-11-29: record written.

## Study history

- 2026-11-29 UTC, intake: **0.20**. Claude, single exposed rater.

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5
