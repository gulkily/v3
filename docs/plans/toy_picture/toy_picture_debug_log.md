# toy_picture debug log

## 2026-12-29T04:20Z — one-shot closeout
Attribution: Claude (claude-fable-5-2)

**Necessary/useful instructions**
- `one_shot.md`, planning commit before implementation: the plan waited on `main` for approval, then the branch started from it. Retain.
- `AGENTS.md`, resolve material risks first: the composer's missing Attach image button was checked before anything depended on it. Retain.
- `AGENTS.md`, pages final on first paint: led to `toy-can` and the remembered-name rule. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- "One-shot with approval" is not in `one_shot.md`. The plan went to `main` before the feature branch existed, which the workflow's step 4 (branch before plan) doesn't describe.
- The one-shot workflow says to hold ledger updates for the completion commit, while `AGENTS.md` asks for the ledger to index each checkpoint. Followed the workflow.
