# GitHub and Edit links on the Plans view

Cycle: `v3/plans_edit_links`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/plans_edit_links.md)

Storage changes: none

**Cycle estimate: 0.05 (intake)**

Status: implemented, verified, PR #680 opened; Revision 1 written 2026-12-14, approved 2026-12-14 ("approve") and implemented; next action: maintainer review and merge.

## Original request

2026-12-14, in chat, after weighing ways to close a stale plan from the web: "Let's just link to the GitHub file and editor for now, and don't position it as a close but as an edit, so we can make other changes too. And maybe provide very concise instructions for how to close it." Then: "Can you please one-shot this, both with approval?" Read as: one-shot, approved; "both" = a link to the file and a link to GitHub's editor.

Feedback items: none match.

## Outcome and work type

Application work on [the Plans view](../backlog_parked/backlog_parked_one_shot.md). Each plan row on `/backlog/plans` gets **GitHub** (the latest step's file) and **Edit** (GitHub's web editor for it). Under the count line there is one sentence on closing: Edit, then add `closed: <reason>` to the `Status:` line or a `Status: closed: <reason>` line under the title. The links and the sentence show only when the checkout's source repository is on GitHub (`SourceRepository`). Reuses `BacklogItemText::githubHref` (the same link the Backlog item page uses) and the row's meta line. A signed-post Close (closing without leaving the site) is left for later.

## Verification

- `./v3 test --smoke BacklogPageTest PlansOpenTest`: 549 passed. Full suite not run. The test checks both links for the first cycle and the close sentence.
- Local server screenshot at 390 px: links sit on the meta line, and the sentence wraps cleanly.

## Revision 1 (2026-12-14), awaiting approval

Maintainer feedback on PR #680: "I don't think we need 2 links. We can just have one link that says perhaps view. Also, where does the file name itself link to? Maybe that can link to GitHub."

Today the plan's name links to the site's own copy of the step (`/docs/plans/...`, the Platform Docs page). GitHub and Edit are two extra links.

Proposed: the name links to the file on GitHub, which has GitHub's pencil for editing, so one place covers both reading and changing it. A single **View** link next to the date opens the site's copy (readable without leaving the site, and it works for local installs that aren't on GitHub). GitHub and Edit go away. The close sentence becomes: "To close a plan that's done or replaced, open it on GitHub, edit it with the pencil, and add `closed: <reason>` to its `Status:` line (or a `Status: closed: <reason>` line under the title)." Where the source isn't on GitHub, the name links to the site's copy and there is no View link.

Not changed: the sentence's placement, the groups and the text list.

Estimate: 0.02. Approved 2026-12-14 ("approve"); implemented in the commit after the planning commit `1d970e8a`. Verified with `./v3 test --smoke BacklogPageTest PlansOpenTest` (549 passed; full suite not run) and a 390 px screenshot.

*— Claude · 2026-12-14 UTC · Model: Claude Opus 5.5 (claude-opus-5-5)*
