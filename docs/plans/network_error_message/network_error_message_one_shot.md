# Plain words when a request gets no answer

Cycle: `v3/network_error_message`; Mode: one-shot; Record/index: [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`); [debug log](network_error_message_debug_log.md)

Effort study: `railspike-effort` / `v3/network_error_message`; host ledger [network_error_message.md](../effort_ledger/network_error_message.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.3**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (the lead session), then maintainer review.

Original request: feedback item [PF-20261104-F64](../../feedback/items/PF-20261104-F64.txt), "Actionable network-error message": "“Network error attempting to fetch resource” is not helpful to an end user. Improve the failure feedback and next action." The item notes that the source does not name the operation, so no cause is invented. Also the raw-"Load failed" part of [PF-20261111-B07](../../feedback/items/PF-20261111-B07.txt) ("Like is slow and can fail with Load failed"). Sources were not read: zenmemes.com is unreachable from this container.

Authorization: Maintainer Ilya, 2026-12-11: picked this item from a ranked backlog list ("These all sound good to me."), asking for one PR per item. Authorizes one-shot work through an open PR; not merging or deploying. Excluded by the lead's brief: B07's slowness and lost likes (B07 stays open with a note), pushing and opening the PR (the lead does that), claims and thread replies, read-model changes, dependencies.

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application change (failure copy). When a request on a page gets no answer, the status line says "Couldn't reach the server. Check your connection and try again." (or "The server took too long to answer. Try again." for a timeout) instead of the browser's own words ("Load failed", "Failed to fetch", "NetworkError when attempting to fetch resource."). The browser's words stay in a closed Details disclosure with Copy, naming the step. Any other message, including every server message, shows as before.

Approach and risks:
- One recognizer in the existing failure helper (`ForumFailureDetails.network`), matching the browsers' no-answer wording whole (so "Image load failed for x.jpg" or a server's text never matches), plus AbortError and TimeoutError, and following `error.cause`. `message(error, fallback)` returns the plain words and next step, or the error's own message. `networkDetails(node, error, fields)` shows Details for a network failure after a status line and removes them once that line changes or is hidden, so success paths need no cleanup code.
- Wording follows what the site already says for the same failure: the composer ("Couldn't reach the server. Your text is still here…", `browser_signing.js`) and Like ("Couldn't reach the server." in `thread_reactions.js`). The lead's example said "site"; "server" was kept so one failure reads the same everywhere.
- `failure_details.js` was loaded on three pages only. It is now loaded on every page by both layouts (`TemplateRenderer::renderLayout` and `renderStandalonePage`), first among page scripts and de-duplicated, so call sites can rely on it. Cost: one small cached script per page. The offline cache picks it up because the worker caches every script a cached page names.
- Considered: keeping each call site's change local with a `window.ForumFailureDetails &&` guard. Rejected: the guard would leave raw words on most pages, which is the reported problem.
- Risk: a call site whose own catch also sees non-network errors. `message` passes those through unchanged, so the only behaviour change is for the matched wording.

Reuse decisions: extended `public/assets/failure_details.js` (the project's failure pattern, concept [Failure details](../../concepts/failure_details.md)) rather than adding a helper; `show`/`clear`/`text` reused for the Details. `thread_reactions.js` now takes its "Couldn't reach the server." / "The server took too long to answer." from the helper (`network(error, true)`, since its catch only wraps fetch) and keeps its own Details and Outbox wording. `browser_signing.js` username rename uses its own existing `technicalDetails` disclosure. The composer's `isConnectionFailure` in `browser_signing.js` already gives plain words and was left alone.

Call sites changed (each showed `error.message` raw after a fetch): `feature_flags.js` (flag save, attribution cutoff), `high_traffic_control.js`, `fastmod.js`, `testing_self_approval.js`, `pending_approvals.js` (row and profile approval), `sqlite_viewer.js` (database load), `tag_unlocks_edit.js` (preview and save), `offline_reader.js` (snapshot load), `event_when.js` (fill date and time), `browser_signing.js` (rename). Left as they are: `outbox_compose.js` and `outbox.js` (device storage, not fetch), `offline_health.js` (a diagnostics page that shows raw errors on purpose), `local_message_pull.js` (talks to the local relay with its own Connect recovery), `key_backup_ui.js` (local work), `image_upload.js`/`audio_upload.js` (their states already carry their own messages).

Completion conditions: a fetch that gets no answer on any of the changed status lines, and on Like, shows the plain message with a next step and Details with the browser's words; server messages are unchanged; `failure_details.js` loads once on every page before page scripts; tests below pass; F64 `blocked` pending deploy; B07 stays open with a dated note.

Concepts touched: [Failure details](../../concepts/failure_details.md), changed (network recognizer, `message`, `networkDetails`; loaded on every page). Entry updated.

Verification and recovery plan: node-run tests of the helper (recognized wording, pass-through, Details that clear when the line changes), a renderer test that both layouts load the helper once before page scripts, the existing Like tests for "Load failed" plus a new timeout case, and the tests of the other touched files. The reported condition (a real browser losing the connection) cannot be replayed here: no headless browser. Recovery for the person is the next step in the message (check the connection, try again); Like still keeps the reaction in the Outbox.

Starting revisions and branch: `0229a6c2db46d9b17a79be8950752abe77891da7`, `fix/network-error-message`.

Planning commit: none. The lead's brief and [thread to pull request, step 4a](../../agents/thread_to_pr.md#4a-one-shot-route) ask for one completion commit containing the change, this record, the index link and the item updates; this record is in that commit.

## Dated execution history

- 2026-12-11: read the brief, AGENTS.md, CONTRIBUTING error rule, Railspike one-shot. Intake score recorded after the lead's starting points but before reading the call sites.
- 2026-12-11: found `thread_reactions.js` already turns the Like "Load failed" into "Couldn't reach the server." with Details and an Outbox resend, so B07's raw-message part was already met on main; this cycle moves that wording into the shared helper and adds a timeout test.
- 2026-12-11: `failure_details.js` was loaded on three pages; added it to both layouts instead of each controller's script list.
- 2026-12-11 (correction, pre-existing failure): `FeatureFlagsBehaviorTest::testPresentationOrderCoversEveryFlagOnceInItsAssignedGroup` and `::testRenderedOrderIgnoresRegistryInputOrder` failed on unmodified main: `FORUM_DEPLOY_PREBUILD_ENABLED` was registered but missing from `FeatureFlagRegistry::PRESENTATION_ORDER`. Added it after Deploy prompt in Forum experience, its registry neighbour. Fixed per the project rule on failing tests.

## Verification and closeout

- `./v3 test --smoke FailureDetailsTest ReactionOutboxTest ReactionSendOrderTest ForteBoardReaderTest BrowserSigningNormalizationTest FeatureFlagsBehaviorTest SqliteQueryCatalogTest AccountKeyPageHooksTest AppNavigationPlacementTest FastNavigationLayoutTest PrivateMessageFeatureFlagTest`: 646 of 646 passed. The full suite was not run.
- `node --check` on every changed script.
- Not verified: a real browser or device losing its connection; how the Details look under each status line in each theme (no headless browser here). The Details use the existing `failure-details` markup already shown on the messaging pages.
- `./v3 feedback check`: 493 items, 0 problems (45 pre-existing review notices). `./v3 feedback index` regenerated `docs/feedback/README.md`.

Outcome: delivered as bounded. Follow-ups: move `browser_signing.js`'s `isConnectionFailure` and `thread_reactions.js`'s own Details onto the helper; a JSON parse error from an HTML error page (Safari: "The string did not match the expected pattern.") still shows raw on pages that call `response.json()`, which is a different failure and was not touched.

Commit/merge/publication status: completion commit on `fix/network-error-message` (hash reported to the lead; a record cannot hold its own hash). Not pushed, not merged, not deployed.

*— Claude · 2026-12-11 UTC · Model: claude-opus-5-5*
