# users_recent_first debug log

## 2026-11-28T23:45Z — one-shot closeout

- Found: the bootstrap anchor is a visible `posts` row authored by the key, so `activityBoundsByUsernameToken()` already counted it; post/thread counts exclude it (`ReadModelBuilder` skips `identity`-tagged posts). The bottom-of-list placement came from the count-based default order alone.
- Found: the Identities tab built each key's latest activity from `AuthoredContentRepository::visiblePosts()`, which leaves the anchor out, hence "No posts".
- Pre-existing failure: `tests/browser/users_profile.mjs` timed out waiting for "Approved user browser-member." on the base commit; PF-20261128-F01 changed approval to keep the row with an Approved chip. Test updated.
- Browser-test detail: right after approval the approver ranks above the new member because the approval record is newer than the bootstrap; the assertion allows the top two.
