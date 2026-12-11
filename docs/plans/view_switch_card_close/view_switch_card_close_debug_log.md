# Debug log: v3/view_switch_card_close

## 2026-12-10 UTC — intake and closeout (one-shot)

*Claude · 2026-12-10 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- AGENTS.md implementation standards ("identify the canonical components to reuse"): looking for a shared row before adding Close found `button-row button-row-natural`, which kept the card short without new CSS. Retain.
- CONTRIBUTING.md "Error messages and diagnostics" (short message, no internals, Details for the step): settled the wording question (no `/layer.css` in the message; the Details already name it). Retain.
- shared standards ("replay that condition or explicitly report it unverified"): the browser test could not run; the record names what was not seen instead of counting a stub-DOM harness as UI verification. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- AGENTS.md "Navigation icons": no navigation destination changed.
- thread_to_pr.md step 7 and backlog_to_pr.md claims: zenmemes.com unreachable and posting excluded by the brief.

Uncertain assessments:
- CONTRIBUTING.md asks for UI verification notes in `ui_copy_audit_checklist.md` "for copy cleanup"; this is a failure-card fix rather than a copy audit, so the notes went in the record. Unclear which the maintainer prefers for mixed copy-and-control changes.
