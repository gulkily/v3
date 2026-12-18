# reader_online_preview Railspike debug log

## 2026-12-18 UTC — one-shot closeout
*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Debug state: enabled by repository marker `.railspike_debug_on`.

### Necessary/useful instructions
- Maintainer rule "fix pre-existing failing tests": led to repeated runs that exposed a real product timing issue (the 150 ms resume limit), not only a test problem. Retain.

### Uncertain assessments
- How to apply that rule to a flaky check whose cause sits outside the change (nav_cached_copy). Filed as a backlog item with evidence instead of growing the PR; flagged to the maintainer.
