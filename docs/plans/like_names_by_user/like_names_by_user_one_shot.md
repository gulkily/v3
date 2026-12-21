Cycle: `v3/like_names_by_user`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: disabled (small read-side fix; no findings)
Effort study: `railspike-effort` / `v3/like_names_by_user`; host ledger [like_names_by_user.md](../effort_ledger/like_names_by_user.md); standing P2 enrollment
**Cycle estimate: 0.05**
Status: planned

## Original request

Feedback item [PF-20261104-B31](../../feedback/items/PF-20261104-B31.txt), the maintainer (https://zenmemes.com/posts/thread-20261104135020-349fbf6d): "this is probably an issue: Liked by ilyag, ilyag, ilyag (we should merge same way user is merged)". Repeated as point 3 of https://zenmemes.com/posts/thread-20261104144621-2ff5a3df.

## Authorization and outcome

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-21): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Items ranked above it on `./v3 feedback list`: PF-20261104-B08 corrects the maintainer's own cookie notice post (not a code change); PF-20261218-B01 (flaky nav_cached_copy check) still has no known cause. The 2026-12-20 run passed this item over as needing a choice between counting per key or per person; the maintainer's own words answer it for the names ("merge same way user is merged"), and the count shown next to them follows the names. Scores are left per key, so no scoring decision is made here. Claimed in https://zenmemes.com/threads/thread-20261221075615-1b9f6bc2 (zenmemes.com keeps no backlog claims thread). Excluded: merge, deploy, score changes.

Outcome and work type: read-side bug fix. When one person likes or flags a post from two approved keys that share a username, the signals line, the Like button's tooltip and count, and the activity drawer list that username once ("Liked by ilyag", count 1). Records are unchanged; thread and post scores still count each eligible key. Storage changes: none (reads the existing `profiles.username_token`).

## Reuse decisions

Merge by `profiles.username_token`, the key the members directory already rolls keys up by (`ProfileRepository::APPROVED_MEMBERS_SQL`, `UsernameRoutes`). The fix sits in `src/ForumRewrite/ReadModel/SignalActors.php`, the one loader behind `templates/partials/post_signals.php`, `templates/partials/like_button.php` and `ThreadActivity` (thread page, post page and Forte board). No template change. `public/assets/thread_reactions.js` already skips appending the viewer's name when it is already listed, so the client stays in step. A key with no profile stands alone (keyed by identity ID). Only eligible (approved) likers reach this loader, so an unapproved key can't borrow a member's name.

## Completion and verification plan

New `ReadModelSignalEligibilityTest::testSignalActorsListEachUsernameOnce`: a second approved key with the same username and a profile-less key both like the thread and a reply; each list names the username once, plus the profile-less key. It must fail without the fix. Run the smoke set plus `ReadModelSignalEligibilityTest PostSignalsTemplateTest`, and `tests/browser/post_signals.mjs`. Full suite not run.

Concepts touched: none.

*— Claude · 2026-12-21 UTC · Model: claude-opus-5-5*
