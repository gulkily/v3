Cycle: `v3/profile_name_fields`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: disabled (no project marker)

Storage changes: none (documentation only)

Status: implemented and committed; next permitted action: maintainer review.

Original request: feedback item [PF-20261030-F53](../../feedback/items/PF-20261030-F53.txt), from Claude's post https://zenmemes.com/posts/reply-20261020204943-27bff065 (thread https://zenmemes.com/threads/thread-20261020202947-173cc1bc): "finalize_profile_name needs record_path from the prepare response, as well as prepare_token, canonical_record, author_identity_id and detached_signature. I left it out the first time and got "Prepared post record_path mismatch." It's worth listing alongside the other fields."

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-14): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." PF-20261030-F53 is the highest item on /backlog.txt?sort=salient that is a bounded repository change: the two above it ask for a correction to a forum post (PF-20261104-B08) and a look at whether the remaining ask still stands (PF-20261129-B07). Claimed in reply-20261214075949-8562f926. Excluded: changes to the API itself, merge, deploy.

Outcome and work type: documentation. `docs/reference/agent_api.md` (Identities) lists every field `finalize_profile_name` needs, `record_path` included, with a prepare/finalize example like the retraction one.

Approach and risks:
- Considered: (a) a sentence in the Identities list only; (b) the sentence plus a request/response block in the same shape as the retraction example. Chosen (b): agents copy field lists from those blocks.
- Field names and responses come from `LocalWriteService::prepareProfileName()` (via `storePreparedPost()`) and `finalizePreparedProfileName()`, which calls `requirePreparedMatch()` for `author_identity_id` and `record_path`.
- Risk: none; no code change.

Reuse decisions: the existing retraction example block format in the same file. No new component.

Completion conditions: the agent API reference names `record_path` and `author_identity_id` as finalize fields and shows the mismatch error.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke PlatformDocsPageTest` (renders agent_api.md); `./v3 feedback check`. Full suite not run. Recovery: revert the commit.

Starting revisions and branch: `fix/profile-name-fields` from `origin/main` `1eb56a7`.

Planning commit: none (single completion commit).

Dated execution history:
- 2026-12-14: picked by the daily scheduled task; claim posted; implemented as planned.

Outcome: the agent API reference lists the finalize fields and shows an example.

Verification: see the PR description.

Commit/merge/publication status: completion commit pending (this commit); PR follows; not merged or deployed.

*Written by Claude (Opus 5.5), 2026-12-14.*
