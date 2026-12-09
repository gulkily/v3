# Layered interface: mitrapclub inventory

Ilya assigns each item a layer: base (no class, always shown), beginner (shown until "I already know this stuff") or advanced (behind the π). Decided Dec 4: no beginner tips for now; the bubble column stays empty until they come back. Items come from the live nav, board page (/threads/) and thread page, Dec 4, 2026. More pages and ported items may be added later.

| # | Where | Item | Layer | Explanation bubble |
|---|---|---|---|---|
| 1 | Header | Reload button | base (dialog_pi, Dec 8: header extras are base while there is no global π) | no |
| 2 | Nav | Board | base (moved from advanced Dec 4: without it a phone visitor could not reach the composer; [layer_board_base](../layer_board_base/layer_board_base_one_shot.md)) | |
| 3 | Nav | Recent | base (dialog_pi, Dec 8) | |
| 4 | Nav | Calendar | base | |
| 5 | Nav | Gallery (the home page) | base | |
| 6 | Nav | Music (tracks queue) | base | |
| 7 | Nav | About | beginner | |
| 8 | Nav | Users (rename to "Crew" on mitrapclub; covers people and agents) | base | |
| 9 | Nav | Account | base | |
| 10 | Nav | Messages | base | |
| 11 | Nav | Invite | base | |
| 12 | Header | Palette colour buttons (Green, Amber, Cyan, White, Purple, Gray) | base (dialog_pi, Dec 8) | |
| 13 | Header | Theme menu (▾ and the theme list) | base (dialog_pi, Dec 8) | |
| 14 | Board | Tags link | advanced (one mark for the whole board control cluster, 14–16) | |
| 15 | Board | View: All / Liked | advanced (cluster) | |
| 16 | Board | Sort: Newest / Oldest / Top | advanced (cluster) | |
| 16a | Board | NEW: beginner shortcuts — plain links to what people usually want from the sorts (wording to decide) | beginner | |
| 17 | Board | Composer: text box and Post | base | |
| 18 | Board | Composer: … More actions (Attach image, Post anonymously, Save to Outbox, Discard draft) | base (already tucked behind …) | |
| 19 | Board | Composer: Options (Markdown, Theme) | base (as is, already folded) | |
| 20 | Board | Composer: Posting as guest · Choose a name | base | |
| 21 | Board | Composer: Remove unsupported characters (appears when needed) | base (Ilya: horrible, but the user needs to know when the server will not take emoji or Unicode) | |
| 22 | Board | Thread row: author name link | base | |
| 23 | Board | Thread row: media link (YouTube ↗) and Play / Close | base | |
| 24 | Board | View query footer button | advanced | |
| 25 | Thread | Tag links (#rapclub) | base (all tag links) | |
| 26 | Thread | Author byline link to the key profile | base | |
| 27 | Thread | Like | base | |
| 28 | Thread | Reply (per-post link for nested replies) | advanced | |
| 29 | Thread | … More actions: Flag (keep the name "Flag" for now) | base | |
| 30 | Thread | # permalink (goes to the item page, /posts/<id>; item page inventory next) | base | |
| 31 | Thread | Activity drawer (records) | advanced | |
| 32 | Thread | Reply composer (same parts as the board composer) | base | |
| 33 | Footer | Status bar (Page 1, Sec 1, REC TRK EXT OVR) | base (part of the theme; hidden by default, shown only by Word 97 and Midnight) | |
| 34 | Footer | π (new; always shown) | removed (dialog_pi, Dec 8): each main dialog has its own π instead | |
| 35 | Item page | Heading "Post <id>" | advanced (whole top section 35–37 is one mark; stays at the top of the page) | |
| 36 | Item page | Link back to the thread | advanced (top section) | |
| 37 | Item page | Source details: record file, commit, signature and public key links | advanced (top section) | |
| 36a | Item page | NEW: plain "back to thread" link outside the top section | base | |
| 38 | Item page | Records drawer (and its "source" links) | advanced | |

Item page (/posts/<id>) also repeats items 25–30 (tags, byline, Like, Reply, Flag, #); they take the same layers as on the thread page.

## Notes

- Grouping (Ilya, Dec 4): when several controls share a layer and sit inside one container, mark the container, not each control. Stage 2 applies this when it adds the classes.
- Scope (Ilya, Dec 4): the layered interface is a feature flag any site can turn on (off by default). This inventory is the **default** layer assignment for every site; per-site assignments come later. Copy changes such as Users → "Crew" are mitrapclub only.
- Local expand (Ilya, Dec 4, from Pollyanna): a dialog with commonly used but advanced options gets its own expander that opens only that dialog, without switching the whole site to advanced, and is not remembered: the next page load starts closed again. Existing collapsed menus like … More actions already work this way.
- Future layer idea (Ilya, Dec 4): a "no numbers" layer that hides vote, like and reply counts (maybe dates), like the demetricator sites. Related backlog item: [Hide Numbers Focus Toggle](../backlog/hide_numbers_focus_toggle_step1_solution_assessment.md). Later, not this cycle.
- For later (Ilya, Dec 4): base components can carry their own advanced details. Example: a media row (item 23) could show the full URL, duration and similar details only in advanced mode. Possibly part of demetrication, or a nested advanced layer. Not decided.
- Item 21 follow-up idea (Ilya, Dec 4): if someone sends a post with characters the server can't take, don't block it; save it and put it in a holding queue instead, so nothing gets stuck. Fits v3's accept-and-stage principle and the existing staged submissions.
- Beginner shortcuts wording (Ilya, Dec 4): keep "What's new" and "Most liked" for now.
- Pinned idea (Ilya, Dec 4): an "MIT mode" and a "Harvard mode" for the Rap Club site. Just for fun; not designed.

## Pi expansion follow-up — 2026-12-06

The [approved expansion plan](../pi_button_expansion/pi_button_expansion_step3_development_plan.md) adds automatic opening for Activity, Records, bootstrap public-key details, completed Post analysis, and Rap Club Subscribe. Only explicit public-information disclosures participate. Menus, editors, secret reveals, media, folded replies, and diagnostic Details retain their deliberate behavior. Beginner remains independent.

Rap Club advanced additions: Gallery dimensions/author/date/source context; Music author/source link with existing date; Calendar titles/state and subscription; Crew approved profile identifiers/evidence links; About available record/backup/contribution/agent destinations. No new information is added to Account, Messages, or Tools. Without scripts, π reveals the advanced layer and native disclosures open manually.

## Per-dialog π — 2026-12-08

[dialog_pi](../dialog_pi/dialog_pi_step3_development_plan.md) replaces the corner π with a π on each page's main dialog (Board, Gallery, Music, Calendar, Crew, About, Recent, tag pages, thread and item pages). Each shows only its own dialog's advanced parts and starts off on every page load. Header extras (items 1, 3, 12, 13) are base. Board rows gain one more line (tags, last activity, score), and every query-built list has View query in its π layer.
