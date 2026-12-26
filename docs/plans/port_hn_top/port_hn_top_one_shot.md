# Port HN top: top-level comments and up to two replies each — one-shot

Cycle: `v3/port_hn_top`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](port_hn_top_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/port_hn_top`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/port_hn_top.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)
Storage changes: none.

**Cycle estimate: 0.10**

Status: implemented; PR open. Next: merge and deploy, on the maintainer's word.

## Request and authorization

Ilya, 2026-12-26: "can we please make a new bookmarklet that ports only the top-level comments and top 1-2 replies from each top-level comment from an hn thread?" A bounded request to build; one-shot is the repository default. No matching feedback item (nearest: PF-20261104-F50, the original HN port).

## Outcome

**Port HN top** beside Port HN on Tools → Bookmarklets, in both window modes and as `/tools/bookmarklets/hn-port-top.txt`. It sends the story, every top-level comment on the page, and the first two direct replies to each, in Hacker News's own order.

- Replies to replies are left out.
- A deleted or flagged reply with no author or text does not use up one of the two places. A deleted top-level comment stays when one of its replies is kept, since the reply needs its parent, and is otherwise left out.
- From a comment's own page, or with a selection, that comment is the root and its direct replies count as top-level.
- The 500-comment limit applies to what is sent, so larger threads fit. Port HN's over-limit message names Port HN top.

## Reuse decisions

- `public/bookmarklets/hn-port.js` already reads the page, so it gains a `KIND` setting (`all` or `top`), as `clip.js` has for its three bookmarklets. A second file would copy the whole reader.
- `Tools\Bookmarklets::SOURCES` already maps several kinds to one file; `ToolsPageController::bookmarkletList()` lists it under the same `FORUM_THREAD_PORT_ENABLED` flag.
- Port file `hn-v1`, `/port`, the preview and re-porting are unchanged. The preview already shows the number to port beside Hacker News's own count. Porting the full thread later adds the rest under the right parents, because items match by `Ported-From`.

## Risks and verification

- Dropping a comment whose reply is kept would make the server refuse the port: replies are kept only at depth 1 under a kept parent, checked by parsing every sent file with `PortFile`.
- Port HN itself must not change: its existing browser check stays as it is.
- Checks: `thread_port_bookmarklet.mjs` in Chromium (both kinds), `BookmarkletsTest`, `ThreadPortPageTest`, smoke set. Not checkable here: live Hacker News pages in the maintainer's browser and iPhone.

Concepts touched: [Ported thread](../../concepts/ported_thread.md) and [Bookmarklets](../../concepts/bookmarklets.md), both changed.
Branch: `port-hn-top` from main `8ebb0d6`. Planning commit: `aa4362f`.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

## Study history

2026-12-26; scope v1; reference R1. Claude, single exposed rater. Intake **0.10**. Closeout retrospective **0.10**. Maintainer judgment pending.

## Outcome

Delivered as planned, with one correction (2026-12-26): a real 876-comment thread came to 520 with two replies each and was refused, so when two don't fit it sends one each, within the "1-2" requested. `hn-port.js` has the `KIND` setting and one filter that runs before the existing nesting and size checks. Its repeated indent lookup became one helper. A saved Port HN bookmarklet keeps working as it is.

## Verification

- `tests/browser/thread_port_bookmarklet.mjs` passes in Chromium: the existing Port HN cases unchanged, and for Port HN top a story page (third replies, deeper replies, deleted parents and replies), a comment's own page, a selection, and a 607-comment page that Port HN refuses.
- `./v3 test --smoke BookmarkletsTest ThreadPortPageTest`: 541 run, 541 passed. Full suite not run.
- Two real Hacker News pages, fetched 2026-12-26 and served to Chromium: 8863 (71 comments) and one with 876, results in the PR.
- Not checked: the bookmarklet tapped on the live site, an iPhone, production after deploy. A thread that Hacker News splits over several pages sends only the page on screen, as Port HN does.

Final diff reviewed for scope and duplication. Implementation commit: recorded in Git.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
