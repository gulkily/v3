Cycle: `v3/tag_unlock_labels`; Mode: one-shot; Record/index: [plans index](../README.md). Follows [`v3/tagset_labels`](../tagset_labels/tagset_labels_step4_implementation_summary.md) (PR #612).

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort` / `v3/tag_unlock_labels`; host ledger [tag_unlock_labels.md](../effort_ledger/tag_unlock_labels.md). Standing P2 enrollment.

Extended estimates: enabled. No alternatives or work units, so no unit estimates.

**Cycle estimate: 0.08**

Storage changes: none

Status: implemented and committed; next permitted action: push and PR (another session), then maintainer review.

Original request: feedback item [PF-20261210-B07](../../feedback/items/PF-20261210-B07.txt), "Tag Unlocks labels read backwards": "i still think this looks backwards" (screenshot of a tagset label shown as `claimed -> claim`). Claude's analysis (reply-20261210051819-a0f32ef4): the page prints each label as `tag → word`, which reads as if the tag is renamed; a press goes the other way (press claim, the post gets #claimed). Suggested: `Claim -> #claimed`; the `Labels:` line in `resources/tagsets.txt` stays. Sources: https://zenmemes.com/threads/thread-20261210045932-fea645a8, https://zenmemes.com/posts/reply-20261210051819-a0f32ef4.

Authorization: the maintainer (Ilya) picked this item from a ranked backlog list on 2026-12-10 and asked for each pick to be taken to a PR. Scope: how Tag Unlocks prints a labelled tag, in the saved rules list and in the editor's preview; the tests that assert it; this record, the index, ledger, debug log and the item. Excluded: the `Labels: tag=word` format and its parsing, the thread buttons, merge, deploy, pushing and opening the PR (another session does that), the thread reply.

Claim: not posted; zenmemes.com unreachable from this session.

Outcome and work type: application change (UI copy). On Tools → Tag Unlocks, a labelled tag reads in the direction of a press: `claim → #claimed` (the button word, then the tag it adds), on the "What unlocks what" list and in the editor's preview. Unlabelled tags (`open`) read as before. The button word is printed as written in `Labels:`, the way the thread button shows it (lowercase on the shipped rules).

Approach and risks:
- Reorder inside the existing chip: the soft-ink `tag-unlocks-label` span now holds `claim →` and comes first; the tag follows with a `#`, like the `#issue` parent at the start of the line. Same classes, so the existing CSS and theme checks still apply.
- Considered: `Claim → #claimed` with a capital. Rejected: the thread button shows the word as written ("claim"), and the page should show the same word.
- Considered: "claim adds #claimed" in words. Rejected: longer, and the arrow is already the page's vocabulary.
- Risk: none to data; display only. The chip gets a few characters longer; the editor's browser test checks the chips fit in every theme.

Reuse decisions: the existing chip markup and classes in `templates/pages/tag_unlocks.php` and `public/assets/tag_unlocks_edit.js` (`tag-unlocks-tag`, `tag-unlocks-label`, styled in `public/assets/tools.css`); no new CSS. Tests: `TagUnlocksTest::testToolsPageListsTagsetsAndMarkedPosts` and `tests/browser/editable_tagsets.mjs` already assert the old text and are updated.

Completion conditions: on `/tools/tag-unlocks/` with the shipped tagsets, the list shows `claim → #claimed`, `resolve → #resolved`, `close → #closed` and plain `open`; the editor preview of a `Labels: attend=going` block shows `going → #attend`. Recovery: revert the commit.

Concepts touched: [Tagset](../../concepts/tagset.md), used unchanged (display only).

Verification and recovery plan: `./v3 test --smoke TagUnlocksTest EditableTagsetsTest`, `php -l` on the template, `node --check` on the script, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`. `node tests/browser/editable_tagsets.mjs` covers the preview and the theme fit check, if a Chromium is available here. The reported condition is the rendered text, replayed by rendering the page. Full suite not run.

Starting revisions and branch: `fix/tag-unlock-labels` from `origin/main` `756ed5a`.

Planning commit: `95d7235` (plan only, before any implementation).

Dated execution history:
- 2026-12-10: intake; record written and committed before implementation (95d7235).
- 2026-12-10: implemented as planned. The template prints `<span class="tag-unlocks-label">claim → </span>#claimed` inside the same `tag-unlocks-tag` chip; the editor script builds the same order (label span inserted before the `#tag` text). `TagUnlocksTest` asserts the new markup for all three shipped labels; `tests/browser/editable_tagsets.mjs` now expects `going → #attend` in the preview and the saved list.
- 2026-12-10: searched for other places that print a label with its tag (templates, assets, docs): only these two. The thread buttons print the word alone and are unchanged.

Study history:
- 2026-12-10 UTC, intake and execution entry, scope v1. Projected whole cycle 0.08, R1/P2, single exposed Claude rater, after reading both printing places, the tests that assert them and the tagset_labels Step 4 summary (inspection preceded the score).
- 2026-12-10 UTC, closeout. Retrospective 0.08; delivered as scoped, no revisions or split. Active work time not measured. Maintainer fit judgment pending.

Outcome: Tag Unlocks' "What unlocks what" list and the editor's preview show `claim → #claimed`, `resolve → #resolved`, `close → #closed` (and `going → #attend` for a custom label); unlabelled tags such as `open` are unchanged. The `Labels:` format, parsing and thread buttons are unchanged.

Verification:
- `./v3 test --smoke TagUnlocksTest EditableTagsetsTest`: 524 run, 524 passed, including the updated `TagUnlocksTest::testToolsPageListsTagsetsAndMarkedPosts`.
- `php -l templates/pages/tag_unlocks.php`, `node --check` on `tag_unlocks_edit.js` and `editable_tagsets.mjs`, `git diff --check`, `./v3 feedback check`, `./v3 feedback index`.
- Not verified: `node tests/browser/editable_tagsets.mjs` (the preview text and its theme and phone/desktop fit checks) did not run: this session has `playwright-core` but no Chromium, and installing one was out of scope. The preview's new order is covered only by the script change and `node --check`; the rendered page by the PHP test. No screenshots. Full suite not run.

Final review: diff limited to the two printing places, the two tests that assert the text, this record, the index, ledger, debug log and the item. No CSS, dependency, schema or deployment change.

Commit/merge/publication status: planning commit 95d7235; completion commit pending at the time of writing (see the PR); not pushed, merged or deployed.

Attribution: Claude, 2026-12-10 UTC.
