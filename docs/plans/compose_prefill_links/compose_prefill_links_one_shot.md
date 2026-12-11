Cycle: `v3/compose_prefill_links`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/compose_prefill_links`; host ledger [compose_prefill_links.md](../effort_ledger/compose_prefill_links.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.12**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (the lead session), then maintainer review. The item stays in-progress: reply prefill is not built.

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

Planning commit: `4265d3fc0` (plan only, before any implementation).

Dated execution history:
- 2026-12-11: intake; read the item, the controller, the composer draft restore, `clip.js`, the renderer and its tests, the agent docs and PF-20261030-B15. Record written and committed before implementation (`4265d3fc0`).
- 2026-12-11: implemented as planned. `LlmsTxtRenderer::prefilledLinkLines()` adds "Prefilled post links" after "Tags and the Prompts page": an example link, the fields (the event fields only with `FORUM_EVENT_SUPPORT_ENABLED`), percent-encoding (`%20`, `%0A`, `%26`, `%23`, `%2B`; the query goes through `parse_str`, so a bare `+` is a space), a 2,000-character bound with the fallback of giving the body as text, and that `/compose/reply` opens the form but fills no text. "Read pages only" in "Working for someone" points to it on open and members-only sites.
- 2026-12-11: discovery, correction. The first pointer wording pushed "Working for someone" to 255 words, over the test's 250 cap; shortened (dropped "for your human" from the open-site line) to 249.
- 2026-12-11: docs. `docs/post_with_an_agent.md` gains "Without a shell" (the For people line on a text-only chat points to it); `docs/reference/agent_api.md` gains "Prefilled post links" (form-data parsing, the B15 length failure, that link values win over a saved draft, reply has no text prefill); the concept entry for the agent guide names the section and the renderer method.
- 2026-12-11: incident. A `git stash` / `git stash pop` (to count words on `main`) collided with another worker's stash in the shared repository: this worktree received fix/retracted-byline's `templates/pages/compose_reply.php` change and lost its own. Own changes restored from their dangling stash commit (`bb86e186`); the foreign file reset here. The other worktree's lost change is in dangling commit `ff0df1d2`; left for the lead to restore, since this cycle may not touch other worktrees.
- 2026-12-11: follow-up, not built: reply text prefill (`/compose/reply?...&body=`), pending the maintainer's answer on GET actions (PR #486 closed). Recorded on the item, which stays in-progress.

Study history:
- 2026-12-11 UTC, intake and execution entry, scope v1. Projected whole cycle 0.12, R1/P2, single exposed Claude rater, after reading the controller, renderer and docs (inspection preceded the score).
- 2026-12-11 UTC, closeout. Retrospective 0.12; delivered as scoped, one wording correction for the word cap, no split. Active work time not measured. Maintainer fit judgment pending.

Outcome: `/llms.txt` and `/skill.md` document the prefilled new-post link an agent without a shell can hand its human, with an example, the fields, encoding, a length bound and the reply limitation; the agent guide docs say the same. No route, template or behaviour change. Not done: a reply text prefill (follow-up on PF-20261030-F63).

Verification:
- `./v3 test --smoke LlmsTxtRendererTest PlatformDocsPageTest LocalAppSmokeTest::testToolsPageRendersBookmarkletsAndComposeThreadAcceptsPrefills`: 546 run, 546 passed. The new `LlmsTxtRendererTest::testPrefilledPostLinkIsDocumentedAndFillsTheComposer` renders the documented example link through `Application` and checks the subject, body (with its line breaks) and tags in the composer. An earlier run of the same command (before the word-cap fix) also showed `LocalAppSmokeTest::testApplicationRendersTextApisAndRss` failing once; it passed alone and in the next full smoke run, so it reads as a collision with the other workers running tests at the same time.
- `php -l` on the renderer and the test, `git diff --check`, `./v3 feedback index`, `./v3 feedback check` (0 problems).
- Not verified: a real browser opening the link (the draft-restore order was read in `browser_signing.js`, not run; no headless browser here); the real server's URL length limit (none is configured in this repository; the 2,000 figure is a conservative bound, not a measurement); the source threads (zenmemes.com unreachable). Full suite not run.

Final review: diff limited to the renderer, its test, the two agent docs, the concept entry, this record, its debug log, the index, the ledger and the item. No dependency, schema, route or template change.

Commit/merge/publication status: planning commit `4265d3fc0`; completion commit pending at the time of writing; not pushed, merged or deployed.

Attribution: Claude, 2026-12-11 UTC.
