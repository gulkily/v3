# Debug log: v3/feed_post_location

## 2026-12-12 UTC — intake and closeout (one-shot)

*Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- AGENTS.md "inspect existing implementations": `PostLocation::withoutLine()` already existed "for titles and excerpts", so the feed reused it rather than parsing the line again. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- Schema callouts, navigation icons, UI theme checks (no page change).

Uncertain assessments:
- The checklist item said "with a map link (or leave it out)"; leaving it out follows the page, which shows none. Choosing a map service would have been a decision for the maintainer.
