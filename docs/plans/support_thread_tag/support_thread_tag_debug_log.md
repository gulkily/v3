# Railspike debug log — support_thread_tag

## 2026-12-02 UTC — one-shot closeout

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*

**Necessary/useful instructions**
- `one_shot.md`, Planning commit gate: committing the plan first left the label-removal correction visible as a dated correction rather than a silent rewrite. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only scope rules.

**Uncertain assessments**
- The plan named a label removal (`-#tag`) without checking the record parser, which only allows `add`. Suggest the one-shot record's approach section check each named existing mechanism exists before naming it.
- The smoke-only failure came from a read model that wasn't refreshed after a hand-made commit in that worker; not investigated further, since writes on the site go through the write service.
