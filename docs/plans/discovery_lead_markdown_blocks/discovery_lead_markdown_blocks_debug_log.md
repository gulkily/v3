# Debug log: v3/discovery_lead_markdown_blocks

## 2026-12-14T16:20Z, closeout

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*

- Trigger: the first discoveries were posted with Quill, which has no Body-Format option, so they went out as plain text. After switching them to Markdown with `prepare_post_format`, the thread pages rendered correctly but the home page lead still showed the table as run-together words.
- Cause: `openingText()` flattened the whole body with `PostText::plainPreview()`, which turns table rows into space-separated cells and joins the rows into one paragraph.
- Wrong turn: before the switch, the Stage 7 notes said "posts don't render Markdown". That came from reading the thread page of a post stored as plain text. Corrected on branch `docs/front-page-discoveries-closeout` (`aed728f`).
- Tests: the smoke run has 5 long-standing failures on this machine (PCRE `\p` property compilation errors in `UnicodeTextPolicy`), already listed by the runner; none touch this code.
- Workflow friction: none beyond the above.
