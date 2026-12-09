# #issue state words lowercase — one-shot

Cycle: `v3/issue_state_lowercase`; Mode: one-shot; Record/index: this file, [plans index](../README.md). Precedent: [tagset tag case](../tagset_tag_case/tagset_tag_case_one_shot.md), [tag unlocks](../tag_unlocks/).

Status: implemented and verified locally; PR opened; next action: maintainer review, merge, deploy.

Storage changes: none.

## Original request

2026-12-09, in chat, after learning that PR #599 left the #issue words capitalized and that #issue is the only tagset on zenmemes.com: "ok, for now just get rid of the capitalization, unless you have ideas how to simplify this".

## Outcome

The #issue buttons, confirmations and state line are lowercase: claim, resolve, close, unclaim, reopen; "claimed by NAME", resolved, closed. Buttons stay verbs. The state line and the "applied" label are now the stored tag as written, so `PostStateView` drops its `STATE_WORDS` map and `appliedLabel` no longer special-cases claimed. Only the verb map in `buttonLabel` and "claimed by NAME" remain special.

Not changed: the Tools → Tag Unlocks section headings (Claimed / Resolved / Closed), the Outbox notice fallback that capitalizes a tag when a button has no text, the backlog's own "Claimed by" claims lines (a separate feature), and the sentence text of the claim toast ("claimed. Others will see you're on it.").

## Changes

- `src/ForumRewrite/Support/PostStateView.php`: lowercase verbs; `label()` and `appliedLabel()` return the tag.
- `public/assets/thread_reactions.js`: the mirror of the same rules.
- `templates/partials/post_card.php`: the hidden fold label placeholder.
- `tests/TagUnlocksTest.php`, `tests/browser/tag_unlocks.mjs`: expected text.
- `docs/concepts/tagset.md`: wording.

## Verification

- `./v3 test --smoke TagUnlocksTest TagsetsTest EditableTagsetsTest ReactionSendOrderTest`: all pass (the last run, TagUnlocksTest alone with the smoke set, 520 of 520).
- `node tests/browser/tag_unlocks.mjs`: ok. `node tests/browser/editable_tagsets.mjs`: ok.
- Full suite not run.

Starting revision: `efebb5c38` on `main`; branch `fix/issue-state-lowercase`.

*Claude Opus 5.5, 2026-12-09 UTC*
