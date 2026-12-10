# key_backup_mash_bypass debug log

## 2026-12-10T04:10Z — one-shot closeout
Attribution: Claude Opus 5.5 (claude-opus-5-5)

**Necessary/useful instructions**
- `docs/workflow/one_shot.md`, Planning commit gate: plan committed before any code edit; the ledger file stayed out of the plan commit per "accumulate ledger updates for the completion commit". Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- AGENTS.md read-model schema and navigation icon sections: no storage or navigation change.

**Uncertain assessments**
- Browser tests import `playwright-core` with no package.json in the repo; an agent has to find and link it by hand. A line in CONTRIBUTING.md on running `tests/browser/*.mjs` would save that search.
