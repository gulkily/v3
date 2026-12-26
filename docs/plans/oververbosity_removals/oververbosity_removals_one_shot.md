# Three over-verbose lines removed

Cycle: `v3/oververbosity_removals`; Mode: one-shot; Record/index: [plans index](../README.md).

Debug mode: enabled (project marker)

Effort study: `railspike-effort`, protocol P2; ledger [oververbosity_removals](../effort_ledger/oververbosity_removals.md)

**Cycle estimate: 0.1**

Storage changes: none

Status: planned; next permitted action: implementation.

Original request (maintainer, on zenmemes.com, three posts asking to remove a line and log it as over-verbalization):
- PF-20261225-F20, 2026-12-25: "remove this message and log as oververbosity: Paste this with your report." https://zenmemes.com/threads/thread-20261225014448-b01c9da3
- PF-20261226-F05, 2026-12-25: "Please remove this message and log it as an oververbosity" (screenshot of the "claimed. Others will see you're on it." box), and the same screenshot again with "can someone please take a look at this visual issue". https://zenmemes.com/threads/thread-20261225152253-f337a84d, https://zenmemes.com/threads/thread-20261225153608-4face54b
- PF-20261226-F06, 2026-12-25: "please remove message "Every signed record...", log as oververbosity". https://zenmemes.com/posts/reply-20261225214522-6e60de75

Authorization: the maintainer's scheduled daily task (stored prompt, run 2026-12-26): "Pick the most salient unclaimed backlog item(s) that are one-shot eligible ... Related one-shot items may be bundled only if they clearly belong together. Claim the item first ... Implement it following the repo's one-shot conventions, then open the PR." Claimed in https://zenmemes.com/threads/thread-20261226074946-49b779fc. Excluded: merge, deploy.

Outcome and work type: application, copy removal. The browser check page, the status box after marking a reply, and a post's Records drawer each lose the line the maintainer named, and each removal is logged in `docs/plans/ui_copy_audit_checklist.md` as an over-verbalization data point.

Why bundled: three requests of the same kind on the same day, each a one-line removal with the same logging step; one reviewable PR.

Approach and risks:
- Browser check (`templates/diagnostics.php`): drop the `<p>`. The report box keeps its aria-label, so it stays named for screen readers.
- Records drawer (`templates/partials/post_records.php`): drop the first `.meta` line. "No records found." stays for an empty list.
- Mark box (`stateMarkMessage()` in `public/assets/thread_reactions.js`): an approved member's Claim, Resolve or Close shows no box; the reply's state label already changes at the same moment ("claimed by ilyag"), which is the feedback. The request names the claim note; Resolve and Close print the same kind of bare echo ("resolved.") in the same box, so all three successful marks go quiet together. Kept: "Saved. Only approved members' marks change a reply's state." for unapproved members, whose mark changes nothing visible, and every failure and Outbox message. `setFeedback()` hides the box when it is given no text and no Outbox notice is pending, instead of showing an empty frame.
- Risk: a test or another caller expects the old text. `ReactionSendOrderTest` asserts "resolved."; update it to expect no feedback.

Reuse decisions: existing `setFeedback()` and its hidden state; the existing checklist's over-verbalization data-point format. No new component.

Completion conditions: `/diagnostics/` has no "Paste this with your report."; a post page's Records drawer opens straight to the table; claiming, resolving or closing a reply as an approved member shows no status box, while an unapproved member still sees the "Saved. Only approved members'..." line; checklist entries added; items updated.

Concepts touched: none.

Verification and recovery plan: `./v3 test --smoke DiagnosticsPageTest ReactionSendOrderTest ReactionOutboxTest ReactionRefusalTest` plus the post records test if one exists; `tests/browser/post_reaction_feedback.mjs` if it runs here. Recovery: revert the commit.

Starting revision and branch: `fix/oververbosity-removals` from `origin/main` `f99a502`.

Planning commit: pending.

Dated execution history:

Outcome:

Verification:

Final review:

Commit/merge/publication status: not committed.
