Cycle: `v3/support_thread_tag`; Mode: one-shot; Record/index: [this record](./support_thread_tag_one_shot.md), [plans index](../README.md)

Debug mode: enabled ([debug log](./support_thread_tag_debug_log.md))

Effort study: `railspike-effort` / `v3/support_thread_tag`; ledger `../effort_ledger/support_thread_tag.md` (written at completion). Standing P2 enrollment. Parent: [pledges_checklist.md](../pledges_checklist.md), follow-up to cycle 13 (`sponsor_wall`).

Extended estimates: enabled

**Cycle estimate: 0.20**

Status: implemented and verified 2026-12-02 on `feat/support-thread-tag` from `3a43219`; planning commit `d3d2028`; completion commit pending (this record's own commit); next permitted action: PR.

# One-shot: Choose the support thread with a tag

## Original request

The maintainer, 2026-12-02, after learning that `/support/` needs a code change (`supportThread` in the site profile): "how to do this from web ui?", then "can we allow the thread to be defined with a tag? newest tag wins? only operator can set?"

## Authorization

The request states the rule (tag, newest wins, operator only) and asks for it. Mode chosen: one-shot, because the approach is given and the change is small and bounded. No push, merge or deploy is implied; a PR follows the project's usual practice.

## Outcome and work type

Application change. An operator puts the `#support-wall` tag on a thread from the web UI (in the opening post or in any reply, which already makes a thread label), and `/support/` draws that thread. When several threads carry the tag, the one an operator tagged most recently wins. A tag from anyone else is ignored. ~~When an operator removes the tag (`-#support-wall`, the existing label removal), that thread drops out~~ (corrected below: there is no label removal). The profile's `supportThread` stays as the fallback when no thread is tagged.

Tag name: `support-wall`, not `support`, so tagging a help thread `#support` can't move the wall. Open to change.

## Approach

- New `ForumRewrite\Support\SupportThread::resolve(string $repositoryRoot, ?string $databasePath): ?string`:
  1. Candidate threads: `threads` rows whose `thread_labels_json` contains `support-wall` (the effective labels the tag pages already use), not retracted.
  2. For each candidate, its label records (`ThreadLabelFileIndex::paths`, parsed with `ThreadLabelRecordParser`). The thread counts when its latest `add` of `support-wall` by an active operator (`ApprovalPolicy::isActiveOperator`) is newer than any operator `remove`. Its time is that add's `Created-At`.
  3. The candidate with the newest time wins. None: `SiteProfileRegistry::supportThread()`.
- Every place that read `SiteProfileRegistry::supportThread()` reads the resolver instead: the `/support/` route, the return path after posting (`resolveComposeReplyReturnTo`), and the thread page's "Open the wall" link (through a `supportThreadId` closure on `TemplateRenderer`, like `operatorFingerprints`). The result is memoized per request.

Reuse: thread labels from hashtags (`ThreadLabels`, existing write path), effective labels (`threads.thread_labels_json`), label file index and parser, operator check. No new record type, no schema change, no flag.

Concepts touched: [support wall](../../concepts/support_wall.md) (how the thread is chosen).

No matching item in `docs/feedback/items/`.

## Risks

- **Cost on every page.** Impact: the thread page link asks for the support thread on each render. Early validation: count queries in the test. Mitigation: one indexed query for candidates (usually zero or one), files read only for those, and memoized per request.
- **Stale link on a baked thread page.** Impact: when the tag moves to another thread, the old thread's saved page keeps "Open the wall" until it's rebuilt. Mitigation: accepted and noted in the concept; `/support/` itself renders live and is always right.
- **The read model is behind.** Impact: `ThreadLabelFileIndex::paths` returns null when the read model is missing or behind HEAD. Mitigation: fall back to the profile value for that request.

## Completion and recovery

- Entry: an operator posts `#support-wall` in a thread with `goal: 50 squares` from the web UI.
- Outcome: `/support/` draws that thread; a non-operator's tag is ignored; a newer operator tag on another thread wins; an operator's `-#support-wall` hands it back to the previous one; with no tag, the profile value (or not found).
- Recovery: none needed beyond removing or re-adding the tag.

## Verification plan

- `SupportPageTest`: operator tag picks the thread; member tag ignored; newest of two operator tags wins; operator removal falls back; no tag falls back to the profile; the thread page's link follows the tag; posting from `/support/` still returns there for a tagged thread.
- Smoke set plus `SupportPageTest`, `SupportWallTest`, `PledgeCampaignTest`. The full suite is not run.

## Study snapshots

- Intake: **0.20** after reading the thread label records, `ThreadLabels`, `ThreadLabelFileIndex`, the tag page query and where `supportThread()` is read. Baseline `origin/main` at `3a43219`; R1, P2; Claude single exposed rater (claude-opus-5-5), 2026-12-02 UTC. R1 hashes not re-verified.

## Implementation record — 2026-12-02

- Changes:
  - New `ForumRewrite\Support\SupportThread::resolve()`. Candidates come from `threads.thread_labels_json`; label files come from `ThreadLabelFileIndex::paths()`, or straight from `records/thread-labels/` when the read model is behind HEAD. A candidate counts by its newest `add` of `support-wall` from an active operator whose source post isn't retracted, and the newest wins. Otherwise `SiteProfileRegistry::supportThread()` is used. The result is memoized per process by repository HEAD, with `forget()` for tests.
  - The `/support/` route (`Application`), the return path (`ComposeAndAccountKeyController::resolveComposeReplyReturnTo`) and the thread page link (a `supportThreadId` closure on `TemplateRenderer`, like `operatorFingerprints`) all use the resolver.
  - [Support wall](../../concepts/support_wall.md) concept: how the thread is chosen.
- Correction: thread label records only support `Operation: add` (V1; `ReactionRecordParser`). There is no `-#tag` removal, so "untagging" means retracting the post that added the tag, and the resolver skips tags whose source post is retracted. The planned removal case was dropped. It isn't covered by a test, because retraction needs a signed request the test environment doesn't make; the check is a single query on `posts.retracted_at`.
- Verification:
  - New `SupportPageTest::testAnOperatorsSupportWallTagChoosesTheThreadAndTheNewestWins`: with no tag, not found. After an operator's tag-only reply `#support-wall` (the web UI path), `/support/` draws that thread. A newer tag by a non-operator changes nothing. A newer operator tag on another thread wins, and that thread's page shows "Open the wall" while the first doesn't. With a profile thread also set, the tag still wins.
  - `./v3 test --smoke SupportPageTest SupportWallTest PledgeCampaignTest GuestbookPageTest`: 541 of 541 pass. The full suite was not run. `git diff --check` is clean.
  - The first smoke run failed this test (alone it passed). Under the smoke set the hand-committed label wasn't in the read model when the page rendered. The test now rebuilds the read model after committing records by hand, as the browser fixtures do. That gap is why the resolver also reads label files directly when the index is behind.
- Outcome: technically complete. PR pending. Release: an operator posts `#support-wall` in the support thread on zenmemes.com after deploy.

## Study snapshots (closeout)

- Retrospective: **0.25** against intake 0.20. Over for the read-model lag, the label-removal correction and the smoke-only failure. R1, P2; Claude single exposed rater (claude-opus-5-5), 2026-12-02 UTC. Maintainer comfortable-fit judgment pending.

*— Claude · 2026-12-02 UTC · Model: Claude Opus 5.5*
