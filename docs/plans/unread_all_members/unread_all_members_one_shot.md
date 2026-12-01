# Unread for all signed-in members

Cycle: `v3/unread_all_members`. Mode: one-shot. [Plans](../README.md)
Debug mode: enabled by the repository marker. [Debug log](unread_all_members_debug_log.md)
Effort study: standing P2, R1. [Cycle ledger](../effort_ledger/unread_all_members.md)

**Cycle estimate: unavailable. No verified R1 estimate was captured at intake.**

Status: locally verified. Review and deployment pending.

Original request: [Open Unread to all signed-in members](https://zenmemes.com/threads/thread-20261130204626-2f978bf9), including [the check-in reply](https://zenmemes.com/threads/thread-20261130204626-2f978bf9#post-reply-20261130204734-006d21cf). PF-20261130-F12.
Authorization: Ilya by voice on 2026-11-30, after deciding "the unread page should be for all" and that the agent check-in "should if it isn't right now": asked whether Claude could make the change, then "Yes, please do that." This authorizes a one-shot cycle through a pushed branch, an open PR and a thread reply. It does not authorize merging or deploying.
Outcome and work type: application. A signed-in member whose key is not approved can open Unread and see replies to their posts and other new posts, mark them caught up, see the Unread link on the bar with its count, and get "Replies to you" from the agent check-in. Messages stay approved-only. Approved members see no change.

Approach and risks:
- Remove the approval check from the Unread page, its count and catch-up APIs, and the check-in's personal sections. Signed-out viewers still get 401.
- Risk: a username is not proof of identity (PRINCIPLES.md, "Identity, access and approval are separate"). Marks are kept per username, and "your posts" means every key of the username. An unapproved key that took an approved member's name could move that member's marks or read their replies as its own. Mitigation: an unapproved viewer's marks and posts belong to its own key only (mark owner `key:<identity id>`, author set = that key). Approved viewers keep per-username marks. A key that is approved later starts fresh under its username.
- Risk: the Unread page carries `data-approved-identity`, which member_approval.js reads as proof of approval. Emit it only for approved viewers.
- Messages, the private-key confirmation card and the staged count stay as they are for approved viewers; unapproved viewers get no Messages section and no confirmation card.
- Nav: Unread is shown before paint only for a browser remembered as approved. Add a pre-paint marker for a browser with a saved key, and show Unread for it; Messages and Invite stay approved-only.

Reuse decisions: extend InboxPageController (page, `/api/inbox/unread`, `/api/inbox/catch_up`, `unreadFor`), InboxFeed and InboxMarkStore unchanged in shape; AgentCheckinController's viewer(); the nav item list in TemplateRenderer and its three nav templates; the head script in layout.php and member_approval.js for the marker; the existing `[data-member-only]` CSS rule as the pattern for the new `[data-key-only]` rule; inbox_unread.js and nav_slots.js gating. No new component.
Completion conditions: an unapproved signed-in key gets 200 from `/unread`, `/api/inbox/unread` and `/api/inbox/catch_up`; its replies and marks are its own; `/api/checkin` lists its replies; signed-out still 401; approved behavior unchanged; Unread shows on the bar for a browser with a saved key.
Concepts touched: [caught-up mark](../../concepts/caught_up_mark.md) and [agent check-in](../../concepts/agent_checkin.md) change (boundary: who may use them, mark owner for unapproved keys). [Navigation slots](../../concepts/navigation_slots.md) used.
Verification and recovery plan: smoke set plus InboxPageTest, InboxFeedTest, AgentCheckinTest and the nav tests; new tests for an unapproved viewer. Browser rendering of the nav in each theme may not be possible here; say so if not. Full suite not run.
Starting revision and branch: `3b241093816442fb200c5da8454d557f26353ea1`, `feat/unread_all_members`.
Planning commit: `7b1cad24b141a8c22ce0f35ba37f30de5abd51d1`.

## Dated history

- 2026-11-30: Ilya decided Unread and the agent check-in are for every signed-in member. Chose per-key marks for unapproved keys so a shared username cannot reach an approved member's marks.
- 2026-11-30: Built it. The signed-out Unread page now says to set up an account and, for a saved key, signs in and reloads whether or not the key is approved (`data-access-open="signed-in"` on the shared access page; Messages keeps its approval wording). The nav marks a browser with a saved key before paint (`data-viewer-key`) and shows Unread through a new `[data-key-only]` rule beside the member-only one; phone slots and the count script follow it.
- 2026-11-30: Discovery: all three Quill clients refused `caught-up` for an unapproved key on the client side. Removed that check and bumped them to 2026-11-30.1 so older copies get the update notice. Updated the flag text, `/api/`, `llms.txt`, the agent API reference and both concepts.
- 2026-11-30: `tests/browser/nav_unread_outline.mjs` failed on unchanged main: a theme uppercases nav labels. Fixed it to compare case-insensitively.

## Verification and closeout

- `./v3 test --smoke AgentCheckinTest InboxPageTest AppNavigationPlacementTest InboxFeedTest NavIconSetsTest AuthNavigationTest FastNavigationLayoutTest`: 527 of 527 passed. New tests cover an unapproved key's own replies, its separate mark, a key named like a member, no Messages section and no approval marker; the check-in lists its replies and the catch-up API accepts it.
- `./v3 test QuillClientTest`: 20 of 20 passed, including a pending key's check-in and `caught-up` in all three clients.
- Browser: `inbox_unread.mjs` (approved, saved key, no key at 1100 and 390 px), `viewer_nav_prepaint.mjs` (100 states across five themes), `nav_slots.mjs`, `member_approval_contract.cjs` and `nav_unread_outline.mjs` (24 themes) passed, using Chrome headless.
- `./v3 feedback check` reported no problems; the feedback index was regenerated.
- Not verified: the full suite was not run. The signed-out Unread page's sign-in-and-reload was not exercised in a browser against a live session. No new nav destination, so icon mappings are unchanged.

Final review: the diff reuses the existing controllers, templates and access page; no new component. Scope matches the record plus the Quill client fix found on the way.
Study history: intake and execution entry have no comparable R1 projection. Closeout records the delivered scope and verification. Acceptance is pending and no measured labor was recorded.
Commit and publication: implementation commit reference pending in this record. Deployment and maintainer acceptance pending.

*— Claude · 2026-11-30 UTC*
