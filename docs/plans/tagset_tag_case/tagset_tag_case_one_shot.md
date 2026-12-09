# Tagset tags keep their case — one-shot

Cycle: `v3/tagset_tag_case`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [tag unlocks](../tag_unlocks/), [editable tagsets](../editable_tagsets/).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/tagset_tag_case.md)

**Cycle estimate: 0.03 (intake; scored after locating the `ucfirst` calls, so not fully prospective)**

Status: implemented and verified locally; PR pending; next action: maintainer review, merge, deploy.

## Original request

2026-12-08, in chat: "for the exposed tags based on tagsets, please remove the auto-capitalization in the ui, one-shot pr"

Feedback items: none match (searched `docs/feedback/items/` for capitalization, tagset, unlock).

## Authorization

The maintainer asked for a one-shot carried to a PR. Excluded: merge, deploy, the built-in issue states' action words, other `ucfirst` uses (themes, Fastmod rubrics, calendar), Like/reaction labels.

## Outcome and work type

Application change. A button unlocked by a tagset (`resources/tagsets.txt` or the site's Tools → Tag Unlocks copy) shows its tag as written, e.g. `attend`, not `Attend`. The same goes for a custom exclusive state's button, its "applied" confirmation and the post's state line.

Kept: the built-in issue states' hand-written wording (Claim, Resolve, Close, Unclaim, Reopen; Claimed by …, Resolved, Closed). Those are action words, not the tag text.

Storage changes: none.

## Approach and risks

- `templates/partials/post_unlocked_tags.php`: non-state label is `$unlockedTag` instead of `ucfirst($unlockedTag)`.
- `PostStateView`: `buttonLabel` default, `appliedLabel` and `label` return a custom state's tag unchanged; claimed/resolved/closed keep their words.
- `public/assets/thread_reactions.js` `applyPostResolution` mirrors `PostStateView::label`, so it changes with it.
- Risk: a test asserting `Attend`/`Interested` (`tests/browser/editable_tagsets.mjs`) needs updating.

## Reuse decisions

Reuse `PostStateView` and the existing partial; no new component.

## Completion conditions

On a thread tagged with a tagset parent, unlocked tag buttons read exactly as the tag is stored (tags are lowercased on parse); the #issue buttons still read Claim / Resolve / Close.

## Concepts touched

None in the inventory.

## Verification and recovery plan

- `./v3 test --smoke TagUnlocksTest TagsetsTest EditableTagsetsTest`, plus a `PostStateView` unit check if a test covers it.
- Update the editable_tagsets browser assertion; run it if Playwright runs here.
- Full suite not run.

Starting revision and branch: `41e9f5994` on `main`; branch `fix/tagset-tag-case`.

Planning commit: `3dda7f0`.

*Claude Opus 5.5, 2026-12-09 UTC*

## Execution history

- 2026-12-09: Implemented as planned. `PostStateView::appliedLabel` keeps "Claimed" for the claim button's confirmation (it was `ucfirst('claimed')` before), so the #issue flow reads the same. No CSS `text-transform` applies to these buttons.
- 2026-12-09: `tests/browser/editable_tagsets.mjs` now expects `attend` / `interested`.

## Outcome

Delivered as planned: tagset-unlocked buttons, custom exclusive states' buttons, confirmations and state line show the tag as written. #issue wording unchanged. Not changed: the Outbox notice/summary text for a queued reaction (reads the button text, or capitalizes when there is none), which is out of scope.

## Verification

- `./v3 test --smoke TagUnlocksTest TagsetsTest EditableTagsetsTest`: 532 of 532.
- `node tests/browser/editable_tagsets.mjs`: ok (asserts lowercase `attend` / `interested`).
- `node tests/browser/tag_unlocks.mjs`: ok (#issue Claim/Resolve/Close flow).
- Full suite not run.

## Final review

Diff holds the partial, `PostStateView`, the JS mirror, one browser test and this cycle's records. No new components, dependencies or storage.

Commit/merge/publication status: completion commit pending at time of writing; PR to follow; not merged or deployed.

## Study closeout

Retrospective scope assessment: 0.03 held. Maintainer comfortable-fit judgment: pending.

Attribution: Claude Opus 5.5, 2026-12-09 UTC.
