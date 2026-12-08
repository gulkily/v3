# Bookmarklet source files

Cycle: v3/bookmarklet_files · One-shot · [Plans](../README.md)
Effort study: railspike-effort, P2, R1, scope v1
Storage changes: none.

**Cycle estimate: 0.30 projected**

Ilya wanted to copy a whole bookmarklet from a source viewer such as GitHub, and there was no file that held one. Every bookmarklet's code was a function inside `public/assets/tools_bookmarklets.js`, turned back into text with `fn.toString()` when the Tools page loaded. He chose to have readable per-bookmarklet files as the source of truth, plus a plain-text copy per site, and asked for a one-shot PR (2026-12-08).

Reuse: the functions moved as they were into `public/bookmarklets/*.js` (clip, tweet, instagram, hn-port, lobsters-port). The navigation the page used to wrap around each one (same window, new window, Instagram's fallback) moved into its file. The page keeps its link, copy button, host-comment prefix and clipboard fallback. The existing `TemplateRenderer::requestOrigin()` gives the `.txt` route its origin. The bookmarklet list moved into `ToolsPageController::bookmarkletList()` so the page and the `.txt` route share it, flags included.

New: `Tools\Bookmarklets` packs a file: it fills in the settings lines, drops comment-only lines and joins the rest onto one line. Doing this on the server means the `.txt` route and the page get the same line. The page receives it in `data-bookmarklet-script` with the default origin and only swaps the origin, so its static HTML stays origin-free. A comment-only line rule (no `//` comments) replaces the old "generated source has no line comments" assumption, and packing enforces it.

Behaviour change: the link's percent-encoded script is now the one-line form, the same as the copied text, not a multi-line one. People's saved bookmarklets are unaffected; any newly copied one carries the same logic.

*— Claude · 2026-12-08 UTC · Model: claude-opus-5-5*

## Verification

- New `BookmarkletsTest` passes. It packs every kind in both modes, checks the default settings lines that make a copied file work as-is, checks that an origin can't break out of its string, and checks that unknown kinds and modes are refused.
- `ThreadPortPageTest` covers `/tools/bookmarklets/hn-port-new-window.txt` with the flag on (200, the request's origin) and off (404). `LocalAppSmokeTest` checks that the page carries the packed scripts.
- Browser checks pass: `bookmarklet_copy.cjs` (seven bookmarklets' behaviour and one-line copy), `bookmarklet_copy_ui.mjs` (real clipboard on the served page), `thread_port_bookmarklet.mjs` and `thread_port_lobsters_bookmarklet.mjs` (saved HN and Lobsters pages through Chromium).
- The smoke set plus the changed tests pass: 516 run, 0 failed. The full suite was not run.
- Not verified: Instagram and Tweet on the live sites, and dragging a bookmarklet on an iPhone after deploy.

*— Claude · 2026-12-08 UTC · Model: claude-opus-5-5*
