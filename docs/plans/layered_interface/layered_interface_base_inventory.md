# Layered interface: mitrapclub inventory

Ilya assigns each item a layer: base (no class, always shown), beginner (shown until "I already know this stuff") or advanced (behind the π). Decided Dec 4: no beginner tips for now; the bubble column stays empty until they come back. Items come from the live nav, board page (/threads/) and thread page, Dec 4, 2026. More pages and ported items may be added later.

| # | Where | Item | Layer | Explanation bubble |
|---|---|---|---|---|
| 1 | Header | Reload button | advanced | no |
| 2 | Nav | Board | advanced | |
| 3 | Nav | Recent | advanced | |
| 4 | Nav | Calendar | base | |
| 5 | Nav | Gallery (the home page) | base | |
| 6 | Nav | Music (tracks queue) | base | |
| 7 | Nav | About | beginner | |
| 8 | Nav | Users (rename to "Crew" on mitrapclub; covers people and agents) | base | |
| 9 | Nav | Account | | |
| 10 | Nav | Messages | | |
| 11 | Nav | Invite | | |
| 12 | Header | Palette colour buttons (Green, Amber, Cyan, White, Purple, Gray) | | |
| 13 | Header | Theme menu (▾ and the theme list) | | |
| 14 | Board | Tags link | | |
| 15 | Board | View: All / Liked | | |
| 16 | Board | Sort: Newest / Oldest / Top | | |
| 17 | Board | Composer: text box and Post | | |
| 18 | Board | Composer: … More actions (Attach image, Post anonymously, Save to Outbox, Discard draft) | | |
| 19 | Board | Composer: Options (Markdown, Theme) | | |
| 20 | Board | Composer: Posting as guest · Choose a name | | |
| 21 | Board | Composer: Remove unsupported characters (appears when needed) | | |
| 22 | Board | Thread row: author name link | | |
| 23 | Board | Thread row: media link (YouTube ↗) and Play / Close | | |
| 24 | Board | View query footer button | | |
| 25 | Thread | Tag links (#rapclub) | | |
| 26 | Thread | Author byline link to the key profile | | |
| 27 | Thread | Like | | |
| 28 | Thread | Reply | | |
| 29 | Thread | … More actions: Flag | | |
| 30 | Thread | # permalink | | |
| 31 | Thread | Activity drawer (records) | | |
| 32 | Thread | Reply composer (same parts as the board composer) | | |
| 33 | Footer | Status bar (Page 1, Sec 1, REC TRK EXT OVR) | | |
| 34 | Footer | π (new; always shown) | | |

## Notes

- Grouping (Ilya, Dec 4): when several controls share a layer and sit inside one container, mark the container, not each control. Stage 2 applies this when it adds the classes.
- Scope (Ilya, Dec 4): the layered interface is a feature flag any site can turn on (off by default). This inventory is the **default** layer assignment for every site; per-site assignments come later. Copy changes such as Users → "Crew" are mitrapclub only.
