# Remove the wrong IE6 blocker note

Cycle: `v3/ie6_refusal_note`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [ie6_refusal_note](../effort_ledger/ie6_refusal_note.md)

**Cycle estimate: 0.05**

Storage changes: none

Status: implemented and committed; next permitted action: maintainer review.

Original request (maintainer, voice, 2026-12-28): "IE6 is not refused. I have no trouble browsing with IE6. It's just layout bugs." Asked whether to remove the line from the checklist: "Yes, you can remove it, please."

Authorization: that reply, carried to an open PR. Excluded: merge, any code change.

Outcome and work type: documentation. The basic-first checklist no longer says zenmemes.com blocks the IE6 check.

Approach: remove the blocker line under item 9 of [the checklist](../basic_first_checklist.md). The [browser_check_old_browsers record](../browser_check_old_browsers/browser_check_old_browsers_one_shot.md) points to that line; keep its dated history and add a correction.

Reuse decisions: none needed. Concepts touched: none. Feedback items: none.

Verification and recovery plan: search the docs for the claim; no runtime checks apply. Recovery: revert the commit.

Starting revision and branch: `docs/ie6-refusal-note` from `origin/main` `ae3458f`.

Planning commit: `ac81bec`.

Outcome: the checklist line is removed and the earlier record carries a correction.

Verification: the claim remains only in that record's dated history, next to its correction. No tests run; documentation only.

Commit/merge/publication status: PR follows; not merged.

*— Claude · 2026-12-29 UTC · Model: Claude Opus 5.6*
