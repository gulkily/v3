# Debug log: v3/retracted_byline

## 2026-12-11 UTC — intake and closeout (one-shot)

*Claude · 2026-12-11 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- AGENTS.md implementation standards ("inspect existing implementations", affected shared consumers): searching every place a retracted post is drawn found four beyond the two the lead named (both paned views, the reply composer, and the thread page's same-author runs, which would otherwise place the author's byline under or around the placeholder). Retain.
- AGENTS.md retraction coordination (read the handoff): kept the fix to display; the retraction record, receipt and read model are untouched, as the handoff's "durable record" direction asks. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- thread_to_pr.md step 7 and backlog_to_pr.md claims: zenmemes.com unreachable and posting excluded by the brief.

Uncertain assessments:
- CONTRIBUTING.md UI verification (phone and desktop, themes): the change only removes a line and attributes; bubblegum's window title (reads `data-author`, falls back to a heading) and thermal's heat colours (fall back to the neutral rule without `data-heat`) were checked by reading their code only. Left as a named limitation.

Process incident:
- Running "test fails without the change" by `git stash` collided with another worker: worktrees share one stash stack, so this session's pop took another worktree's uncommitted work and that worktree's pop took this one's. Recovered without touching the other worktree: its work was saved as a patch outside the repository and reported to the lead; this branch's change was re-applied from a read-only diff. Use `git diff > patch` and `git checkout` instead of `git stash` when several worktrees run at once.
