# Discovery lead stops before Markdown tables and code

Cycle: `v3/discovery_lead_markdown_blocks`; Mode: one-shot; Record/index: this file, [plans index](../README.md), [ledger](../effort_ledger/discovery_lead_markdown_blocks.md)
Debug mode: enabled (project marker `.railspike_debug_on`)
Effort study: `railspike-effort`, R1, P2
Extended estimates: disabled
**Cycle estimate: 0.05**
Status: planned; next permitted action: implement and verify within the outcome below

Storage changes: none

Original request: after the first discoveries were switched to Markdown, Ilya asked: "posts render markdown fine, you just have to mark them as markdown? or do you mean on the frontpage? in that case, please one-shot a fix." (2026-12-14)

Authorization: Ilya, 2026-12-14, a one-shot fix for the front page's rendering of Markdown discoveries. Excluded: other Discoveries epic items, the welcome card, the earlier-discoveries rows, and PF-20261214-F03 (more to engage with below the first items).

Outcome and work type: application. On `/` with the discoveries home page on, the newest discovery's opening text no longer shows a Markdown table or code block as run-together words. Today `openingText()` flattens the whole body with `PostText::plainPreview()`, so the table in [thread-20261214145339-2d3d4bc5](https://zenmemes.com/threads/thread-20261214145339-2d3d4bc5) reads "Thread Page Text Page gz Text gz" and then the rows joined into one paragraph.

Approach and risks: for a Markdown body, the opening text stops before the first block that is a table, a fenced code block or an indented code block. The blocks kept still pass through `plainPreview()`, and "Read the thread" leads to the full post. Plain-text bodies are unchanged. Rendering the lead as Markdown instead was not chosen: cutting rendered HTML at a length limit risks broken markup, and the lead is an excerpt by design (Step 2). Risk: a discovery that opens with a table gets no opening text, only its title and link. That is acceptable for an excerpt and is covered by a test.

Reuse decisions: change `DiscoveriesPageController::openingText()` (`src/ForumRewrite/Http/DiscoveriesPageController.php`) only; keep `PostText::plainPreview()` (`src/ForumRewrite/Support/PostText.php`) as the inline cleaner and the template `templates/pages/discoveries.php` unchanged. No new component.

Completion conditions: through the ordinary entry (`/` on a discoveries site with the flag on), a Markdown lead with a paragraph, then a table, then more paragraphs, shows only the first paragraph; a plain-text lead shows what it showed before. The production check comes after Ilya deploys.

Concepts touched: `docs/concepts/discoveries_page.md` (used unchanged; "opening paragraphs" still describes it).

Verification and recovery plan: unit tests in `DiscoveriesHomeTest` for a Markdown lead (stops before a table, before a fence, a table first) and the existing plain-text test; smoke set plus `DiscoveriesHomeTest DiscoveriesTest`. Render `/` locally with a Markdown discovery to check the HTML. The full suite is not run (Ilya runs it). Not applicable: read-model schema, render definitions, navigation icons, themes (no markup or CSS change).

Starting revisions and branch: `origin/main` `e8a345e`; branch `fix/discovery-lead-markdown-blocks`.
Planning commit: pending.

Feedback: none matches; PF-20261214-F03 is related but separate.

Study history:
- 2026-12-14 intake **0.05**, after reading the controller, template and `plainPreview()` (prior exposure: built the parent cycle `v3/front_page_discoveries`). Single exposed Claude rater.
- 2026-12-14 execution entry: **0.05** reaffirmed.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
