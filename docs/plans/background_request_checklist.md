# Background request checklist

Coordination record for moving the site's own requests onto [background request](../concepts/background_request.md) (`ForumRequest.fetch`). It is not a Railspike artifact and approves no implementation. Requested by Ilya on 2026-12-14 ("make the site-wide wrapper, but only implement it in messaging stuff for now, and prepare a handoff for next"). Approver: Ilya.

## Resume here

Next: cycle `background_request_sitewide` (staged). Messages and the Unread nav moved in [navigation_abort_errors](./navigation_abort_errors/navigation_abort_errors_step4_implementation_summary.md). Inventory read at `32cc977` with `grep` for `fetch(` in `public/assets/`.

## How a script moves

- Replace `fetch(url, options)` with `ForumRequest.fetch(url, options, { kind })`. `kind: 'background'` only for requests safe to repeat that the user didn't ask for; the default is an action, never retried.
- In the `catch` that shows a failure, return early for `ForumRequest.quiet(error)`.
- A check that starts by itself (on load, focus, timer) skips starting while `ForumRequest.leaving()`.
- Keep `pagehide` handlers: they still drop late results after the page is gone.

## Items

- [x] **Messages** (`private_message_*.js` through `ForumPrivateMessageAvailability.request`) and **Unread nav** (`inbox_unread.js`) — navigation_abort_errors.

### Background checks (move first; same bug as Messages)

- [ ] `auth_navigation.js` (`/api/auth_status`), `member_approval.js` (`/api/auth_status`)
- [ ] `version_check.js`, `deploy_prompt.js` (header Deploy now check), `operator_status.js` (`/tools/status.txt`)
- [ ] `key_bootstrap.js` (`/api/key_bootstrap_status`), `sign_in_readout.js`, `pending_user_summary.js`, `audio_upload.js` and `image_upload.js` (`/api/get_profile` lookups)
- [ ] `feature_flags.js` (`/api/feature_flags/navigation`), `platform_docs.js` (`/docs/_search.json`), `post_analysis.js` (`/api/scripture_reply_status`), `event_when.js` (`/api/read_event_phrase`)
- [ ] `high_traffic.js` (`/internal/high-traffic/refresh`), `instagram_clip.js`, `media_embed_inline_player.js`

### In-page readers (reads the user asked for; background kind is safe, quiet on leaving)

- [ ] Forte: `paned_board_reader.js`, `paned_activity_reader.js`, `paned_users_reader.js`
- [ ] `file_windows.js`, `layer_switch.js`, `music_slides.js`, `source_viewer.js`, `three_taps.js` (fetch a page to show in place)

### User actions (action kind, never retried; quiet on leaving only)

- [ ] Posting and identity: `browser_signing.js` (create post/reply, identity endpoints), `outbox_sender.js`, `thread_reactions.js`, `backlog_claim.js`, `inbox_catch_up.js`, `post_analysis.js` (analyze, generate/expand agent reply)
- [ ] Tools and operator: `deploy_control.js`, `high_traffic_control.js`, `import_control.js`, `fastmod.js`, `operator_grant.js`, `key_retirement.js`, `tag_unlocks_edit.js`, `feature_flags.js` (save), `push_preferences.js`, `usage_log_page.js`, `testing_self_approval.js`
- [ ] Invites and sign-in: `invite_issuance.js`, `invite_redemption.js`, `private_site_auth.js`

### Leave alone (decide in the cycle)

- `service_worker.js` (7 calls; runs outside the page, no leaving), `offline_reader.js`, `offline_reply_context.js`, `offline_health.js`, `sqlite_viewer.js` (snapshot downloads; offline paths), `sql-wasm.js` (vendored)
- `local_relay.js`, `local_message_pull.js` (loopback `/local/` relay on local installs)

## Found along the way

- **History recovery pacing** (pre-existing, from navigation_abort_errors Stage 3): with 20 or more unreadable messages in a conversation, each looks up history recovery; the client paces those at 14 per 10 s and `findCandidate` (`private_message_history_sync.js`) waits for its turn only once, so some cards show "History synchronization could not be loaded" instead of joining the "Couldn't decrypt N messages" group. `checkUnavailable` and `checkUnavailableRecovery` in `tests/browser/private_message_list_browser.mjs` fail on `main` because of it. A 30 s wait fixed the first but made a 50-message history load take over 30 s. Needs its own cycle: batch the lookups, or treat "no turn yet" as not decrypted and retry later.
