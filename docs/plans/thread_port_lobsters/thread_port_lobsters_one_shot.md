# Thread port from Lobsters

Cycle: v3/thread_port_lobsters · One-shot · [Plans](../README.md)
Debug mode: enabled by repository marker (`.railspike_debug_on`)
Effort study: railspike-effort / `v3/thread_port_lobsters`, P2, R1, scope v1; host ledger [thread_port_lobsters.md](../effort_ledger/thread_port_lobsters.md)
Extended estimates: enabled (no alternatives or work units to estimate)

**Cycle estimate: 0.35 projected**

Status: planned; next permitted action: implementation after the planning commit.

Original request (Ilya, 2026-12-02, Claude in Chrome side panel, while reading a Lobsters thread): "let's make a thread port for lobsters, please".

Authorization: that request, after Claude proposed using thread_port to bring the Lobsters thread over and noted that only HN is supported. It authorizes a one-shot carried to an open PR. It does not authorize a deploy, merges, or posting the thread on zenmemes.com. Follows up `v3/thread_port`'s boundary, which named other sites as the later cycle `v3/thread_port_sites`; this cycle covers only Lobsters. No feedback item matches (searched `docs/feedback/items/` for Lobsters, Tildes and thread port).

Outcome and work type: application. A member taps a **Port Lobsters** bookmarklet on a lobste.rs story page and gets the same held preview and one-commit port that Port HN gives, nested, with bylines like "alice on Lobsters" linking to the original. Selecting text in a comment ports that comment and its replies.

## Approach and risks

- Port file: a second format, `lobsters-v1`, in the same `PortFile` reader. The format names the site, and the site decides the item ID shape, the item addresses and the thread link. `hn-v1` files, held ports and older bookmarklets keep working unchanged.
- Addresses: Lobsters stories are `https://lobste.rs/s/<short id>`, comments `https://lobste.rs/c/<short id>` (both are Lobsters' own short links). `PortFile::itemAddress` becomes an instance method so a port knows its site; the root is the story when its ID is the thread link's ID.
- `PortedSource::siteLabel` accepts both address shapes and returns "Lobsters". Bylines, the read model and rebuilds need no other change; no schema change.
- Bookmarklet: `lobstersPortSubmit` beside `hnPortSubmit`, synchronous DOM reading like the HN one, so the new-window mode still opens from the tap. It reads the main story's `li#comments-<id>` subtree; nesting comes from each `div.comment`'s enclosing `li.comments_subtree`. Times come from `time[data-at-unix]` (Lobsters prints its visible times in US Central time; the Unix attribute avoids converting them). Score from the story's `.upvoter`, comment count from `.comments_label`.
- Theme: the Ochre default stays HN only (it was made for HN readers in `v3/hn_theme`). Lobsters ports get the site's normal theme.
- Wording: preview, expired message, flag description and `/llms.txt` stop saying Hacker News where the site can be Lobsters.
- Risks: Lobsters markup changes (mitigated by a fixture copied from current markup and a clear alert when nothing is found); merged stories show several stories' comments on one page (only the main story's comments are ported; noted in the concept); a comment's visible time is its last edit time, so `Created-At` may be the edit time.

Reuse decisions: `PortFile`/`PortItem`, `HeldPortStore`, `PortPageController`, `templates/pages/port.php`, `LocalWriteService::createPortedThread`, `PortedSource`, `TemplateRenderer::renderAuthorHtml`, the bookmarklet `block()` writer and form submit pattern, `bookmarkletScript`, and `ToolsPageController::bookmarklets` listing. No new component beyond the Lobsters reader function, which can't share HN's DOM reading.

Completion conditions: Tools → Bookmarklets lists Port Lobsters (both modes) while `FORUM_THREAD_PORT_ENABLED` is on; on a Lobsters story page it sends a `lobsters-v1` file that previews and ports with every parent pair, Lobsters bylines and links; a selection ports that subtree; a non-Lobsters page alerts and sends nothing; a repeat port returns the existing thread; HN ports behave as before. Recovery is the existing rollback and Try again.

Concepts touched: [Ported thread](../../concepts/ported_thread.md) (changed: second site and format).

Verification and recovery plan: `./v3 test --smoke` plus `ThreadPortRecordTest`, `ThreadPortWriteTest`, `ThreadPortPageTest`, `LlmsTxtRendererTest`; the HN bookmarklet browser check unchanged and a new Lobsters one on a synthetic fixture; an ad-hoc run of the bookmarklet on the real thread Ilya had open (read-only, not committed). Production replay on iPhone Safari needs Ilya's deploy and stays pending.

Starting revision and branch: `origin/main` `ac0b76e7c`, branch `thread-port-lobsters`.
Planning commit: pending.

## Study

Intake: missed. The 0.35 projection was made after reading the thread_port code and Lobsters' markup, so it is exposed. Execution entry: 0.35 reaffirmed before implementation. Single rater (Claude).

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
