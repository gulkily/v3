# Homepage cache reliability debug log

## 2026-12-28 UTC — paused after initial diagnosis

— ChatGPT, 2026-12-28 UTC

### Necessary/useful instructions
- Shared implementation standards, before dependent work: inspecting the existing routes and publication safeguards established that high-traffic mode already accepts cookies. Retain; prevents an unnecessary or unsafe alternative cache path.
- Verification and final review: separate public dummy-cookie hit from authenticated device acceptance. Retain.
- One-shot planning commit gate: preserved the diagnosis and scope before dependent implementation. Retain.

### Redundant/unnecessary instructions
No supported findings.

### Inapplicable instructions
- Schema approval and release/deploy checks: no storage or application changes; production restoration still requires operator evidence and approval.
- Runtime tests blocked in this environment, not inapplicable to subsequent code changes.

### Uncertain assessments
- Status reports a recent successful cache hit, but the reason for earlier live rendering and cron access-log warning remain unknown. No change to withdrawal behavior justified.


## 2026-12-28 UTC — naming slice implemented, verification blocked

— ChatGPT, 2026-12-28 UTC

### Necessary/useful instructions
- Shared standards, preserve canonical components and verify affected consumers: reuse the existing switch, CLI handler, status rules, tests, and concept/runbook. Retain.
- Scope revisions: the committed v2 clarification explicitly prevents always-on serving or changes to normal mode. Retain.
- Recovery/acceptance evidence: distinguish dispatcher argument parity from executing PHP or testing a signed-in browser. Retain.

### Redundant/unnecessary instructions
No supported findings.

### Inapplicable instructions
- Schema/dependency approval: no storage or dependency changes.

### Uncertain assessments
- Exact live-render fallback cause remains unverified; no publication changes made. PHP runtime missing, browser acceptance pending.

## 2026-12-29 EST — bounded homepage prewarming

— ChatGPT

- Necessary: preserve withdrawal precedence and publication locks; public Operations evidence now confirms effective mode off after withdrawal, not the initiating event.
- Necessary: commit the revised plan before implementation, isolate scope from normal serving, test limited budget and disabled behavior.
- Inapplicable: schema and dependency changes, production release; none performed.
- Uncertain: actual runtime verification blocked by missing PHP; cron health and initiating withdrawal still require operator evidence. No acceptance claimed.
