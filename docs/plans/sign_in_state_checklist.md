# Sign-in state checklist

Coordination record for one outcome: a member's sign-in and approval hold, on every visit, and when they do not, the site shows why. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by the maintainer on 2026-12-03. Approver: the maintainer; no delegation.

Background: [problem definition](sign_in_readout/sign_in_state_problem_definition.md). Written by one-shot [sign_in_state_epic](sign_in_state_epic/sign_in_state_epic_one_shot.md).

## Resume here

Next: item 1 `sign_in_readout`, waiting on the maintainer to deploy and open `/account/sign-in/` on his iPhone. Then item 2 `sign_in_history` (one-shot lean), not started, no branch yet; start from a fresh `origin/main`. Item 3 `profile_pending_pills` can run at any time. Last session: 2026-12-03.

## The problem in one paragraph

Six places answer "who is this browser, and is it approved?": the session, the name hint cookie, the browser's key, the browser's remembered approval, the key's approval on the server, and saved page copies. They may disagree. One person collects many keys (87 for `ilyag` on 2026-12-02), and approval is per key. So approval seems to come and go.

## Reuse inventory

Read at `4fb7af04`. Each item re-checks its own part before planning.

- `src/ForumRewrite/Session/ViewerSessions.php`, `ViewerSessionStore.php`, `ViewerSessionCookie.php`: the session; one cookie per scheme, host-only.
- `src/ForumRewrite/Application.php`, `resolveViewerProfileFromIdentityHint()` and `profileForIdentityHint()`: how pages pick a viewer, and where the name hint enters.
- `public/assets/member_approval.js`: the browser's remembered approval and its 30-minute back-off.
- `public/assets/private_site_auth.js`: signs a stored key in again, on Account (`data-auth-in-place`) and on pages marked `data-public-auth-resume`.
- `src/ForumRewrite/Http/KeyBootstrapApiController.php`: a session vouching for a new key; once per session, same browser, https.
- `public/assets/nav_cached_copy.js`, `public/service_worker.js`: saved page copies; cleared when the key changes, not when the session does.
- `src/ForumRewrite/Http/SignInReadoutController.php`, `public/assets/sign_in_readout.js`: Sign-in check (item 1).
- `src/ForumRewrite/ReadModel/AuthoredContentRepository.php`, `visibleIdentityPage()`: the key page's lists (item 3).
- `docs/reference/authentication_modes.md`: the written rules for all of the above.

## Items

- [x] **1. `sign_in_readout`** (one-shot; estimate 0.30) — Sign-in check at `/account/sign-in/` shows the six answers, names disagreements and gives a report to copy. [Record](sign_in_readout/sign_in_readout_one_shot.md)
  - Status: built · PR [#537](https://github.com/gulkily/v3/pull/537) · merged 2026-12-03 · deployed: not recorded · checked: pending (maintainer, iPhone) · accepted: no
  - Known limit: it catches a dropped session only when it is the first page opened afterwards. Account and most other pages sign the stored key in again first. Item 2 removes this limit.
- [ ] **2. `sign_in_history`** (one-shot lean; estimate 0.25) — The browser keeps a short log on the device: each time a page restores a session, a key is made, replaced or bootstrapped, or the remembered approval changes, with the time, the address and the page. Sign-in check shows the log and adds it to the report. Nothing is sent to the server unless the member pastes the report.
  - Status: not started
- [ ] **3. `profile_pending_pills`** (one-shot lean; estimate 0.10) — A key's page (`/profiles/<key>`) shows Pending on every thread and post, even for an approved key, because its lists read `posts` without approval. Make the rows carry the author's approval and username. Independent of the rest.
  - Status: not started
- [ ] **4. `one_address`** (staged lean; estimate 0.30) — The site answers on `http` and `https`, with and without `www`, with no redirect. Each address has its own key and session. Send `www` to the bare address. Decide what an `http` visit does when the browser already has a key on `https`. Needs open questions 1, 2 and 4.
  - Status: not started
- [ ] **5. `viewer_one_answer`** (staged lean; estimate 0.50) — Pages stop describing the viewer from the unproven name hint. Every page tells the browser what the server just decided, so the remembered approval cannot go stale.
  - Status: not started
- MVP line: items 1–5.
- [ ] **6. `saved_copies_follow_session`** (staged lean; estimate 0.35) — A saved page copy drawn for another sign-in state is not shown. Covers the navbar copies and the installed app's instant launch.
  - Status: not started
- [ ] **7. `fewer_new_keys`** (staged; estimate 0.60, low confidence) — Decided from what items 1 and 2 collect: where new keys come from and how often. Candidates: a more forgiving key bootstrap, asking the browser to keep its storage, and the larger question below.
  - Status: not started

## Decisions so far

- The readout came first and as a one-shot, at the maintainer's request (2026-12-03).
- The draft Step 1 of `v3/sign_in_state` was never approved. Its option B is this checklist; it is not in the repository.
- HTTP stays a choice, never forced to HTTPS (earlier decision, `https_nudge`). Item 4 works inside that.
- No change to how approval works before item 7 is planned.

## Open questions

1. Is `www.zenmemes.com` answering without a redirect intended? (item 4)
2. Production sends a second `Cache-Control: max-age=600` header and `Expires` on pages. It is not in the repository's `public/.htaccess`. Where does it come from? (items 4 and 6)
3. After reloading a key's page, the Pending pills were reported gone. Is the address the same before and after? (item 3)
4. Which address and which browser were the recent `ilyag` keys made in? Items 1 and 2 should answer this. (items 4 and 7)
5. Should the history in item 2 be offered to every visitor or only on Sign-in check? (item 2)

## Later, not planned

- Approval belongs to the member, not the key: one approval, keys as devices. Reverses choices in `private_key_access` and `session_key_bootstrap`. Revisit when item 7 is planned.
- `PF-20261111-F30`: transfer a session to another browser.
- A server-side count of sign-in restores per day on the operator cockpit.
