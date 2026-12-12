# Debug log: v3/compose_prefill_links

## 2026-12-11 UTC — intake and closeout (one-shot)

*Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- Lead brief ("Verify the prefill parameters by reading the controller and its tests; document only what exists"): reading `browser_signing.js` as well showed that query prefill wins over a saved draft, which the docs can now state; the controller also takes `event_*` fields, documented only where event support is on. Retain.
- `LlmsTxtRendererTest` 250-word cap on "Working for someone": forced the pointer to the new section down to a few words. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- thread_to_pr.md step 7 and backlog_to_pr.md claims: zenmemes.com unreachable and posting excluded by the brief.
- CONTRIBUTING.md UI verification: no page markup changed.

Uncertain assessments:
- Worktrees share one Git stash. A `git stash` / `git stash pop` used to compare word counts against `main` popped another worker's stash (fix/retracted-byline's `templates/pages/compose_reply.php` change) into this worktree. This worktree's own changes were recovered from their dangling stash commit and the foreign change was removed from here, but the other worktree lost it (recoverable from dangling commit `ff0df1d2`). Reported to the lead. A note for parallel work: compare against `git show HEAD:path`, never the stash.
