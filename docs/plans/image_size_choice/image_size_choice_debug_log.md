# Image size choice debug log

## 2026-12-02T08:30:00Z · one-shot closeout
*Claude · 2026-12-02 UTC · Model: claude-opus-5-5*

### Necessary/useful instructions
- One-shot planning commit gate: writing the record first pinned the three choices and the 10% rule before code, which kept the UI from growing a fourth option or an explanation line. Retain.
- AGENTS.md UI copy rule (remove rather than add text): led to dropping the KiB figure from the status line when the size row shows sizes, instead of repeating it. Retain.

### Redundant/unnecessary instructions
No supported findings.

### Inapplicable instructions
- Navigation icon updates: no navigation destination changed.
- Migration and deployment dependencies: browser assets only.

### Uncertain assessments
- The planning commit was first made with a `Feedback:` trailer and amended before it was pushed or recorded, because AGENTS.md ties the trailer to a commit that also updates the item file. Whether a planning commit should ever carry the trailer is not spelled out.
- Safari (WebKit) was not run; the JPEG path is the one Safari already uses for JPEG sources.
