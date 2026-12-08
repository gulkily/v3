# mitrapclub_about_file debug log

## 2026-12-07 UTC — one-shot closeout

*— Claude · 2026-12-07 UTC · Model: claude-opus-5-5*

### Necessary/useful instructions
- AGENTS.md "Human-readable formats": pointed to `Key: value` plain text rather than JSON or Markdown front matter; `resources/tour.txt` gave a ready precedent.
- AGENTS.md reuse rule: led to copying `TourFile`'s shape instead of inventing a new format.

### Redundant/unnecessary instructions
- No supported findings.

### Inapplicable instructions
- Navigation icons, read-model schema checkpoints: nothing in nav or storage changed.

### Uncertain assessments
- Paragraphs stay trusted inline HTML (as before) rather than Markdown; a human editor needs `<strong>`/`<a>` tags. Markdown would be friendlier but adds a renderer dependency on the About path.
