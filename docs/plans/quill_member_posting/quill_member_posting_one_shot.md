Cycle: `v3/quill_member_posting`; Mode: one-shot; Record: this file; Index: [plans index](../README.md)
Debug mode: enabled (project marker); no separate log
Effort study: `railspike-effort` / `v3/quill_member_posting` — [cycle ledger](../effort_ledger/quill_member_posting.md); standing enrollment under protocol P2
Extended estimates: enabled (no work units)
**Cycle estimate: 0.35**
Status: implemented and verified locally; PR to open; merge and deploy need the maintainer

## Original request and authorization

Maintainer, 2026-12-02, while planning `connect_agent`: "After the invite is completed, the agent should be able to post right away, right? Or does Quill also need to be updated for that? Yes, please write step 1". Claude answered that Quill's `thread` and `reply` never sign in, so a members-only site refuses them. The approved `connect_agent` Step 1 (Option A, commit `7c098d6d`) recommends splitting this out as its own cycle, run first; the maintainer approved Steps 1-3 of that plan. This record is that cycle. Covers a branch, commits, push and an open PR; not merge or deploy.

No matching feedback item (searched `docs/feedback/items/` for members-only Quill posting).

## Outcome

On a members-only site, a member's agent posts with the ordinary `thread`/`reply` command. When a write request is denied (403, `access_denied`), Quill signs in once with the write's own key, keeps the session cookie in memory for that run only, and sends the same request again (a denied request wrote nothing, so repeating it cannot duplicate). A key that is not an approved member is still refused, with the work kept, and the sign-in line says so. Same behavior in quill.py, quill.pl and quill.php.

## Approach and reuse

`request`/`Request`/`request()` become thin wrappers over the old single request (`one_request`/`OneRequest`/`oneRequest`) that use a per-run member session set by `new_post`/`NewPost`/`newPost` and `resume_post`/`ResumePost`/`resumePost`. Sign-in is the existing `sign_in`/`SignIn`/`signIn`; no new routes, records or files; the cookie never touches disk. Reads during the write (registration check, readback) use the same session. If sign-in itself fails, the original denial is returned and reported as before.

## Verification

- `./v3 test --smoke QuillClientTest AgentPostingApiTest`: 520 run, 520 passed. `QuillClientTest::testJoinRedeemsAnInviteLinkOnAMembersOnlySite` now continues after `join`: the new member's `thread` succeeds with "Signed in: this site is members-only" and its record is in the repository; a registered key that is not a member gets "not an approved member yet" and a rejected write. Run for quill.py, quill.pl and quill.php.
- `python3 -I tests/quill_client_test.py`: OK.
- `./v3 test --smoke LlmsTxtRendererTest`: 516 passed (llms.txt and `agent_api.md` now describe the sign-in).
- Not replayed against jetlaghq.com (would post to production). Full suite not run.

## Concepts touched

Quill session (new: per-run sign-in on a members-only denial). No inventory change.

## Study history

- Intake and closeout, 2026-12-02: estimate **0.35** from the approved `connect_agent` Step 1 (written after source inspection); retrospective **0.25** (the wrapper kept each client's change small). Single exposed Claude rater; R1/P2.

*Claude (claude-opus-5-5), 2026-12-02*
