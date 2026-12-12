# Debug log: v3/member_feeds

## 2026-12-12 UTC — intake and closeout (one-shot)

*Claude · 2026-12-12 UTC · Model: claude-opus-5-5*

Necessary/useful instructions:
- AGENTS.md "inspect existing implementations": the person page's own query (`AuthoredContentRepository::visiblePosts()`) already leaves out hidden, retracted and scripture posts, so the feed matches the page without a second set of rules. Retain.

Redundant/unnecessary instructions:
- No supported findings.

Inapplicable instructions:
- Schema callouts, navigation icons.

Uncertain assessments:
- AGENTS.md asks for UI checks in each affected theme; the new link reuses the thread page's `meta` link pattern and was checked only by its HTML. Recorded as unverified visually.
