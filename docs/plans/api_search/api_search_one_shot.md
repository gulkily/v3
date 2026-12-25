# Search in plain text — one-shot

Cycle: `v3/api_search`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled
Effort study: `railspike-effort` / `v3/api_search`; host ledger [api_search.md](../effort_ledger/api_search.md); standing P2 enrollment
**Cycle estimate: 0.05**
Storage changes: none
Status: planned; next permitted action: implement

## Original request and authorization

Second half of the go-ahead recorded in [discover_catalog](../discover_catalog/discover_catalog_one_shot.md#authorization-and-outcome) (maintainer, 2026-12-25). He had asked for the same on 2026-11-26, after an agent missed a post by matching titles only: a plain-text `/api/search`, documented in llms.txt.

Outcome (application): `GET /api/search?q=<words>&page=<n>` returns what `/search` finds, as the catalog's `Key: value` blocks, and llms.txt names it.

Excluded: a `quill.py search` command and the posting skill (also in the November note; each changes a client in three languages or lives outside this repository), searching replies, merge and deploy.

## Reuse decisions

`ThreadSearchPage` unchanged, so the page and the API cannot disagree; `ThreadCatalogText` for the blocks; `ApiTextController` and `ApiRouteCatalog` for the route. Builds on branch `feat/discover-catalog`, so that PR merges first.

## Risks and verification plan

An empty search answers 400 with an `error=` line and the address to use. The members-only gate refuses the route like any it does not name. New cases in `BoardSearchTest`; smoke set plus that, `ApiRouteCatalogTest`, `LlmsTxtRendererTest`, `ThreadCatalogTest`. Run it on the downloaded zenmemes.com copy. Full suite not run.

Related items: [PF-20261203-F01](../../feedback/items/PF-20261203-F01.txt) wants roots and replies by tag; `q=#tag` gives threads only, so it stays open.

Concepts touched: [thread catalog](../../concepts/thread_catalog.md) (changed).

Starting revision: `4126aa2`, branch `feat/api-search`. Planning commit: pending.

## Execution history

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
