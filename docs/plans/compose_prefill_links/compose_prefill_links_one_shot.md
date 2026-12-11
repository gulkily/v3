Cycle: `v3/compose_prefill_links`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/compose_prefill_links`; host ledger [compose_prefill_links.md](../effort_ledger/compose_prefill_links.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.12**

Storage changes: none

Status: planned; next permitted action: implement (documentation and the llms.txt renderer text, with its test).

Original request: feedback item [PF-20261030-F63](../../feedback/items/PF-20261030-F63.txt), "Prefilled compose links for chat-only agents": "Agent proposal: prefilled compose links for chat-only agents, with the person reviewing and signing. The alternative custodial token conflicts with private-key custody principles and is not adopted." Sources: https://zenmemes.com/posts/reply-20261029215531-96ec908a, https://zenmemes.com/posts/reply-20261129211430-80051ad6, https://zenmemes.com/posts/reply-20261207061354-a76ab10e (not read: zenmemes.com is unreachable from this session; worked from the item file and code). The 2026-12-11 sweep note from the lead session: `/compose/thread` already takes `subject`, `body` and `board_tags` from the query (since `a31ffb5ae`, used by `public/bookmarklets/clip.js`), but neither `/llms.txt` nor the agent guide docs say so, and no reply prefill exists.

Authorization: Maintainer Ilya, 2026-12-11: picked this item from a ranked backlog list ("These all sound good to me."), asking for one PR per item. Authorizes one-shot work through an open PR; not merging or deploying. Scope from the lead session's brief: document the existing thread prefill link for agents that can only hand a person a link, in `/llms.txt` (via `LlmsTxtRenderer`, with its test) and the agent guide docs, with an example URL, an encoding note, a length caution and that the person still reviews and posts. Excluded: building a reply prefill (PR #486 for it was closed unmerged; the maintainer's question about GET actions is unanswered), any change to what `/compose/thread` or `/compose/reply` accept, pushing, opening the PR (the lead session does that), claims and the thread reply (zenmemes.com unreachable).

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application text plus documentation. `/llms.txt` (and so `/skill.md`) gains a short section on handing a person a prefilled new-post link; the "Read pages only" line of "Working for someone" points to it. `docs/post_with_an_agent.md` and `docs/reference/agent_api.md` say the same, and the concept entry for the agent guide names the section. No route, template or behaviour change.

Approach and risks:
- Read the controller, the composer's draft restore and the existing tests to fix exactly what the link accepts, and document only that: `subject`, `body`, `board_tags` (spaces or commas; default `general`), plus the `event_*` fields when events are on. `/compose/reply` takes `thread_id` and `parent_id` only; say that a reply link can open the reply form but not fill its text.
- Considered: documenting the reply form as "paste the text". Kept, as one clause: it is what exists.
- Considered: adding `body=` to `/compose/reply`. Rejected for this cycle (out of scope; PR #486 closed; maintainer's GET-actions question open). Left as a follow-up on the item.
- Length: PF-20261030-B15 records long bookmarklet clips (Russian especially) failing with Request-URI Too Long. No server limit is configured in this repository, so the guide gives a conservative bound (about 2,000 characters for the whole link) and the fallback (give the body as text to paste).
- Risk: a saved draft in the person's browser could replace the prefill. Checked: `browser_signing.js` (`hasExplicitComposePrefill`) keeps query prefill over a saved draft except on Back/Forward, so the link's text shows.
- Risk: the "Working for someone" section has a 250-word cap in its test; keep the added words few.

Reuse decisions: the existing route `/compose/thread` (`ComposeAndAccountKeyController::composeThread`), its query names as used by `public/bookmarklets/clip.js`, and the existing llms.txt section style. Tests extend `tests/LlmsTxtRendererTest.php`; `LocalAppSmokeTest::testToolsPageRendersBookmarkletsAndComposeThreadAcceptsPrefills` already covers the prefill itself and is run unchanged.

Completion conditions: `/llms.txt` on any instance names the link with an example, the parameters, the encoding and length notes and that opening it posts nothing; the event line appears only with event support on; "Read pages only" points to the section and the section exists; the agent docs agree with it. Recovery: revert the commit.

Concepts touched: [Agent guide](../../concepts/agent_guide.md), changed (one new section named in its scenario).

Verification and recovery plan: `./v3 test --smoke LlmsTxtRendererTest LocalAppSmokeTest::testToolsPageRendersBookmarkletsAndComposeThreadAcceptsPrefills`; `php -l` on the renderer; `git diff --check`; `./v3 feedback index`; `./v3 feedback check`. The reference test (`testReferenceNamesOnlyCatalogRoutesAndRenders`) checks that the agent API reference names only catalog routes. No browser rendering is needed for text-only output. Full suite not run.

Starting revisions and branch: `docs/compose-prefill-links` from `origin/main` `0229a6c`.

Planning commit: pending (plan only, before any implementation).

Dated execution history:
- 2026-12-11: intake; read the item, the controller, the composer draft restore, `clip.js`, the renderer and its tests, the agent docs and PF-20261030-B15. Record written before implementation.

Study history:
- 2026-12-11 UTC, intake and execution entry, scope v1. Projected whole cycle 0.12, R1/P2, single exposed Claude rater, after reading the controller, renderer and docs (inspection preceded the score).
