# Thread catalog for a first visit — one-shot

Cycle: `v3/discover_catalog`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled
Effort study: `railspike-effort` / `v3/discover_catalog`; host ledger [discover_catalog.md](../effort_ledger/discover_catalog.md); standing P2 enrollment
**Cycle estimate: 0.15**
Storage changes: none
Status: implemented; PR open (merge and deploy need the maintainer)

## Original request

The maintainer, in chat, 2026-12-25: "as a user, i want my agent to be able to find the most salient content for me on my first visit to zenmemes.com". Then: "are there small pieces of the backend we can add that would make this substantially easier?"

## Authorization and outcome

Authorization: asked "Want me to write up the catalog and llms.txt section as a one-shot, with search as a second one?", the maintainer answered "yes, please go ahead" (2026-12-25). He also agreed "100%" to leave out AI-written summaries, embeddings, interest profiles and a stored salience score: the visitor's agent does the judging. "Salient" means both worth reading and somewhere the person is needed, reading first.

Outcome (application): `GET /discover.txt` lists threads worth a newcomer's time in plain text, small enough for an agent to read whole, and `/llms.txt` has a "First visit" section that says how to use it. The site is never told what the person likes.

Excluded: `/api/search` (second one-shot, `api_search`), a `#question` tag, Quill commands, any change to `/api/list_index` (Quill checks its three columns), merge and deploy.

## Finding that shaped the design

Checked on the public read model downloaded from zenmemes.com on 2026-12-25 (2,192 listed threads). Leaving out #meta and #issue still leaves 1,569, and the newest are mostly one-line site requests, tests and bare images with no tag. Requiring a title, and either an opening post of 280 characters or a ported discussion, leaves about 400, nearly all of them real reading. So the default list uses that rule, and `show=all` lifts it.

Cost of the rule: untitled long posts are left out (126 on that copy, some of them good). They stay reachable with `show=all`.

## Approach

`/discover.txt` words, all optional: `show` (reads, all), `sort` (active, newest, top), `tag`, `not` (tags separated by commas, or none), `limit` (1–100), `page`. Unknown words are named in an `Ignored:` line instead of failing.

- `show=reads`, the default: a title, and 280 characters or a ported discussion; no event that is already over; none of #meta, #issue, #bug, #feature. Naming a `tag` lifts that tag default, so `tag=meta` works.
- Output is `Key: value` blocks like `/backlog.txt`. Empty and zero fields are left out.

## Reuse decisions

- `ThreadKeysetPage::listedRootsSql()` and `carriesTagSql()` for what may be listed and tag matching; `ThreadRepository::byId()` for rows, as board search does.
- `ThreadTitle::displayTitle()` and `PostText::plainPreview()` for the title and the opening, so image, audio and location lines stay out.
- `ApiTextController` serves it beside `list_index`. The members-only gate already refuses any route it does not name.
- New: `ReadModel/ThreadCatalog` (words and query) and `Support/ThreadCatalogText` (blocks). `BacklogText` is tied to feedback items, and `list_index` has a fixed format with clients.

## Risks

- A thread can be hidden from the default list by a tag anyone may add. Same reach as tag pages; `show=all` still lists it.
- Agents distrust pages that give them orders (PF-20261210-F05), so the new section describes instead of instructing.

## Verification plan

New `ThreadCatalogTest` (rule, tags, sort, paging, ignored words, unlisted threads, members-only refusal) and `LlmsTxtRendererTest` cases. Smoke set plus those and `ApiRouteCatalogTest`. Run the route on the downloaded zenmemes.com copy and read the result. Full suite not run.

Related items: [PF-20261030-F04](../../feedback/items/PF-20261030-F04.txt) asks for last activity in the API; the catalog gives it per thread, but not the post feed, so the item stays open.

Concepts touched: thread catalog (new entry), [agent guide](../../concepts/agent_guide.md) (changed).

Starting revision: `c87696d`, branch `feat/discover-catalog`. Planning commit: `e45a35f`.

## Execution history

- 2026-12-25: built as planned. Added while building, within scope: `Event-Date`, `Event-Location` and `Ported-From` lines, and a "Thread catalog" link under More in llms.txt, which also shows on sites without agent access. Setup-Version is unchanged: the section is for first visits and offers a set-up agent nothing new to choose.

## Verification

- `./v3 test --smoke ThreadCatalogTest LlmsTxtRendererTest ApiRouteCatalogTest PlainSiteTest PlatformDocsCatalogTest`: 560 run, 560 passed.
- The catalog run on the read model downloaded from zenmemes.com (2026-12-25): 388 reads of 2,194 listed threads; the first page of 100 is 39 KB, against 171 KB for `/api/list_index`; 20 to 70 ms per request in the workspace.
- Over HTTP with the zenmemes profile and the test fixture: `/discover.txt` and the First visit section of `/llms.txt` are served; `/api/list_index` still answers.
- Not done: a real agent's first visit (needs deploy). Full suite not run.

## Outcome

Delivered as planned. Known limits: untitled long posts are only in `show=all`; the 280-character line comes from one site's data; events of a series fill several places. Next: `api_search`, then try it with a few people's agents and see whether they open at least one of the picks. If site talk still shows up, a site-profile list of extra site tags (#agenta11y, #v3 on zenmemes.com) is the next small step.

Final review: diff limited to the catalog, its docs and tests; no storage, client or `list_index` change.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
