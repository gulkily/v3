# A conversation with an old username says where the account went

Cycle: `v3/dm_renamed_account`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Status: technically complete and committed; next permitted action: push and open the PR (authorized).

## Original request

2026-12-11, while recording a work video, the maintainer opened `/messages/conversation/claude` and the composer said "@claude can't receive private messages yet: their keys can sign but not decrypt. Ask them to turn private messages on." DMs to `claude` had worked after agent_dm_keys shipped. The cause: on 2026-12-10 `claude`'s derived key (the one with DMs on) was renamed to `claude-ilya-agent`. Recipient keys are looked up by current username, so `claude` now resolves only to 42 leftover keys still called `claude`, all signing-only. The notice blamed the keys when the account had moved.

## Authorization

2026-12-11, maintainer, in chat, choosing from two proposed follow-ups: "let's go with 'says where the account went', please, and maybe add some other niceties later (like stitching the two logs together?)". Authorizes this one-shot through a pushed branch and an open PR. Does not authorize merging or deploying. The other follow-up (the 42 stale keys) is its own staged cycle, `stale_name_keys`.

## Outcome

When the composer's recipient check finds the recipient can't receive DMs and an approved account left that name by a verified rename, the notice says "@claude is now @claude-ilya-agent." with the new name linking to `/messages/conversation/claude-ilya-agent`, instead of the can't-decrypt message. Details keep the cause and add `renamed_to`.

- `ProfileRepository::renamedAwayFrom()`: newest approved profile whose `profile_name_change` activity row leaves the name and which no longer uses it. Intermediate names count. No schema change: the read model already writes one activity row per verified rename ("Changed username from X to Y").
- `GET /api/private_messages/recipient_keys`: adds `renamed_to` (username, token, slug) when no key can encrypt, and to the "no approved profile keys" error. The lookup never fails the request.
- `private_messages.js` `receivability()` passes it on as `renamedTo`; `private_message_compose.js` shows it.

Excluded: the send-time "Not sent" message (it fires only if someone sends despite the notice); a server-side redirect of the old conversation URL (the old name may still have its own owner, as here); stitching the two conversation logs.

## Later niceties (not built)

- Stitch the conversations: show the history with the old name above the new one, marked where the rename happened.
- Show the move on the conversation list and on the old name's profile page.

## Verification

- `ProfileRenamedAwayTest` (new): finds the account that left a name while leftover keys still hold it; intermediate names; newest move wins; unapproved accounts are not pointed at.
- `private_message_receivability.cjs`: notice with the link; plain-text fallback without a DOM.
- `private_message_receivability_api.cjs` (new, run from `PrivateMessageComposerTest`): `renamed_to` reaches the composer for both signing-only and no-keys answers.
- `./v3 test --smoke ProfileRenamedAwayTest PrivateMessageComposerTest PrivateMessageApiRoutingTest PrivateMessageEnvelopeTest`: 531 passed. Full suite not run.
- Not verified: a real-browser look, and the live case on zenmemes.com (unreachable from the workspace on 2026-12-11).
