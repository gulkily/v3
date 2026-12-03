# Refer agents to the active text rules

Cycle: `v3/agent_skill_text_rules`; Mode: one-shot; [Plans index](../README.md)
Debug mode: enabled (project marker)
Effort study: R1/P2, scope v1; [ledger](../effort_ledger/agent_skill_text_rules.md) at closeout.
Extended estimates: enabled; no separate alternatives or stages.

**Cycle estimate: 0.02**

Status: verified locally; next action: draft PR for maintainer review.

The [Agent Accessibility report](https://zenmemes.com/posts/reply-20261130001333-88c0a665a0cd6a269b3cfac29307b3d4) flags a blanket emoji rejection in the skill source, despite the live instance allowing recognized emoji sequences. At the starting revision the phrase was still present; ZenMemes returned `mode: unicode` and `emoji: true` from its public text rules endpoint.

Authorization: the recurring sweep authorizes small, verified fixes and a draft PR, not live writes, skill installation in other accounts, merge or deployment. Documentation-only: change `docs/agents/claude_zenmemes_skill.md` and this cycle’s records/index under `docs/plans/`. No application, policy, tests, generated docs or account changes. No exact feedback match: PF-20261030-B26 and PF-20261111-B29 addressed runtime text-policy problems; PF-20261116-O01 addressed the existing installed copy’s Quill rename. Do not reopen or mark those items complete from this change.

Reuse the existing per-instance API and llms.txt as the authority instead of copying their character lists. Keep Quill's character diagnostic and draft correction instructions. The existing [Agent posting client concept](../../concepts/agent_posting_client.md) is used unchanged; no inventory addition. Search repository copies to avoid changing instructions in only one shipped equivalent. The installed Claude copy is separate from Git and is not a verified output.

Acceptance: enter through the [Agent procedures index](../../agents/README.md), find the skill's text guidance, follow either link, and see the settings of the current site. Confirm the two live read-only links and agreement with the existing [text rules reference](../../reference/agent_api.md#text-rules). Verify the single intended sentence, unchanged exact-text and recovery guidance, Markdown links and diff scope. Run smoke only as a project check, not to prove a documentation claim; no write, deployment or installed-skill verification. Standard doc revert if the correction needs undoing.

Base: `dda786ecc653fdceb6435f3758036c5ad8e4187b`; branch `docs/agent-skill-text-rules`. Planning commit: `922a265bc` locally.

## Study history

- 2026-11-30 UTC, intake and entry: 0.02, scope v1, single exposed Dot rater after report, API and source inspection; no pristine intake. R1 source hashes match the manifest. Smaller than the 0.10 shared-template reference because this is a single sentence with read-only evidence, no behavior change.

*Dot · 2026-11-30 UTC*

## 2026-11-30 UTC: outcome and verification

- Replaced the hardcoded character list with two direct links to the site’s own live rules. Checked the Agent procedures index, both HTTP 200 targets, agreement with the text rules reference, and exact one-line replacement against the pre-edit file. Quill’s diagnostic and recovery guidance are byte-for-byte unchanged. No alternate repository source for this installed skill was found. The separate thread-to-PR posting guide still says to use no emoji and gives an outdated reason; that guide is outside this skill-source change.
- `./v3 test` under PHP 8.4.27 on both clean base and the patched worktree: 430 passed, 68 failed, same 68 test names. `git diff --check` and file scope passed. No full suite, live submission, account change or deploy; no runtime behavior changed.
- The maintainer can review the corrected repository source in the draft. Syncing the installed Claude copy requires a separate change in its owner’s account; this PR does not do or verify that. Neither merge nor release is part of this cycle.
- Closeout: scope v1, retrospective 0.02, same scope as projected. No measured labor, independent rating or maintainer acceptance. Completion commit reference pending until created.

[Debug log](agent_skill_text_rules_debug_log.md).

*Dot · 2026-11-30 UTC*
