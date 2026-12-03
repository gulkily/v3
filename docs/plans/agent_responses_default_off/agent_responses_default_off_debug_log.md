# agent_responses_default_off debug log

## 2026-11-29 UTC — one-shot intake

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5

- Instructions read: AGENTS.md, docs/railspike/docs/workflow/one_shot.md.
- Discovery: private flag defaults live in two places (FeatureFlagRegistry and PrivateConfigSchema) and already disagreed for DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED (registry true, template false).

## 2026-11-29 UTC — closeout

Attribution: Claude · 2026-11-29 UTC · Model: claude-opus-5-5

- Used: AGENTS.md test subset; ran the base (stash) to confirm all 37 failures were caused by this change.
- Missing: the test runner has no per-class setUp/tearDown; used constructor/destructor, which depends on the runner creating one instance per class. A documented class hook would be cleaner.
