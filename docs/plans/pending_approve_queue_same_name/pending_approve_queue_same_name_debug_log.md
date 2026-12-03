# Debug log: v3/pending_approve_queue_same_name

## 2026-12-02 UTC — closeout (one-shot)

*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md (one-shot, follow-ups on a new branch from origin/main, tests, feedback notes), Railspike one_shot.md.
- Essential: reading `ApprovalPolicy::evaluate` and `ApprovalAcceptance::validate` together: the count is in the signed context hash, which ruled out ignoring it at finalize.
- Missing or unclear: nothing documents which approval-context fields are review-relevant versus bookkeeping; the first diagnosis (guest account classification) was wrong until the maintainer questioned it. A short note in the approval concept doc on what the context covers would have helped.
- Friction: none beyond that.
