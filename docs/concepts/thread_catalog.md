# Thread catalog

Purpose: Let a newcomer's agent find the few threads that matter to its person, without the site knowing anything about the person.
Scenario: Someone tells their agent to look at zenmemes.com. From "First visit" in `/llms.txt` the agent fetches `/discover.txt`: up to 100 threads as `Key: value` blocks with title, opening words, tags, replies and score. It compares them with what it already knows about its person, opens the likely ones, and brings back two worth reading and one where they could add something.
Rules: The default list (`show=reads`) needs a title, and an opening post of 280 characters or a ported discussion. It leaves out events already over and threads tagged #meta, #issue, #bug or #feature. Tags alone were not enough: on zenmemes.com in December 2026 most recent site requests and tests had no tag, but also no title. `show=all` lists every thread the board lists. The same list goes to everyone.
Boundary: The site does no judging: no AI summaries, embeddings, interest profiles or stored salience score (maintainer, 2026-12-25). It uses only fields the read model already has. `/api/list_index` stays the complete, fixed-format index.
Search: `/api/search?q=` answers in the same blocks from the board's own search ([query](../../src/ForumRewrite/ReadModel/ThreadSearchPage.php)), for one subject at a time. Its words reach the site; the catalog's reader sends none.
Sources: [selection](../../src/ForumRewrite/ReadModel/ThreadCatalog.php), [text](../../src/ForumRewrite/Support/ThreadCatalogText.php), [route](../../src/ForumRewrite/Http/ApiTextController.php) (`discover`), [tests](../../tests/ThreadCatalogTest.php), [plan](../plans/discover_catalog/discover_catalog_one_shot.md).
Related: [agent guide](agent_guide.md).

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
