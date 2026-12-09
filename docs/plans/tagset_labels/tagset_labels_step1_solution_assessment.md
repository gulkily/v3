> **Feature plan:** [Step 1](./tagset_labels_step1_solution_assessment.md) · [Step 2](./tagset_labels_step2_feature_description.md) · [Step 3](./tagset_labels_step3_development_plan.md) · [Step 4](./tagset_labels_step4_implementation_summary.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/tagset_labels`; [cycle ledger](../effort_ledger/tagset_labels.md). Standing P2 enrollment; follow-up to `v3/tag_unlocks`, `v3/editable_tagsets`, `v3/tagset_tag_case` and `v3/issue_state_lowercase`.

Extended estimates: enabled

**Cycle estimate: 0.40**

## Original Query

The idea, from Claude's earlier message: "Move the wording into tagsets.txt, with an optional line in the #issue block giving each tag's button word. The code would then have no hardcoded words for #issue, and any custom tagset could name its own buttons. The names claimed, resolved and closed would still drive folding and claims in code. This is bigger and would make a good small Railspike cycle."

Ilya: "i love this idea, is it one-shot or railspike?"

Ilya's answers to Claude's five points, then the request:

- On "It changes a file format. tagsets.txt follows a schema (tagsets-v1) …": make v2, older installs ignore what they don't understand.
- On "We need a syntax. It could be one line like Labels: claimed=claim, resolved=resolve, closed=close …": this is fine, not sure if claim=claimed vs claimed=claim?
- On "open has two button words. It reads "unclaim" on a claimed post and "reopen" on a resolved or closed one …": don't keep it in code, what does open do?
- On "The Tag Unlocks editor needs updates …": agree.
- On "Its scope. It could also cover the "claimed by NAME" wording and the Tag Unlocks page headings …": i think we can rip this out for now.

Please write Step 1.

## Understood Intent

Button words for unlocked tags come from the tagsets file, not from `PostStateView.php` and `thread_reactions.js`. "Rip this out for now" is read as: "claimed by NAME" and the Tag Unlocks page headings stay as they are, outside this cycle. This builds on PR #609 (lowercase #issue words), which should merge first.

## What `open` does

Tapping it writes an ordinary post reaction tagged `#open`. `PostResolution.php` takes the latest mark from an approved key; when that mark is `open`, the post has no state. So "unclaim" and "reopen" are the same action, worded by the state it clears. `open` is the one tag name the read model treats as "no state".

## Problem

Button words for unlocked tags are fixed in two copies of code, so an operator can't name them and a custom tagset can't have verbs.

## Shared across options

- `Schema: tagsets-v2`. A v2 install reads v1 and v2 files. From v2 on, `Tagsets::check()` reports an unknown key as a warning in the preview, not an error, and the parser skips it.
- An install that predates v2 rejects a v2 site record and falls back to its shipped rules, showing the error on Tag Unlocks. Deployed code can't learn the new rule retroactively.
- `tagsets_change_record_v1.md` keeps its headers; its body points at the v2 format.
- A tag with no label shows as written.

## Option A — a `Labels:` line, tag first

**Estimate: 0.40**

Each block may carry `Labels: claimed=claim, resolved=resolve, closed=close, open=reopen`. The stored tag comes first, like every other `Key: value` line, and reads "claimed shows as claim". `open` gets one word in every state.

- Pro: the line you already approved; easy to scan.
- Pro: removes every hardcoded #issue word.
- Con: a claimed post shows "reopen", not "unclaim", unless the shipped word is neutral (for example "release").

## Option B — Option A plus a word per state cleared

**Estimate: 0.50**

As Option A, but `open` may name the state it clears: `open=reopen, open/claimed=unclaim`. Keeps today's wording exactly.

- Pro: no visible change on zenmemes.com.
- Con: a second syntax that only `open` uses; more to validate and explain.

## Option C — the label beside each tag

**Estimate: 0.45**

`Unlocks: claimed (claim), resolved (resolve), closed (close), open (reopen)`. No separate line, so a label can't name a tag that isn't unlocked, and there's no direction question.

- Pro: one place to edit each tag.
- Con: changes the `Unlocks:` syntax; longer lines.

## Recommendation

Option A, with tag first. The left side matches what is stored and tapped. For `open`, ship one neutral word for #issue; pick it in Step 2. If "unclaim" matters, Option B adds it later without breaking A's files.

This is one vertical slice: the parser, the editor preview and validation, the partial and the script reading the word from the page, the shipped file and the concept docs.

Out of scope: "claimed by NAME", Tag Unlocks headings, and the folding and claim rules tied to `claimed`, `resolved`, `closed` and `open` in code.

## Approval

Approved Step 1 with Option A, 2026-12-09 (Ilya).

## Concepts touched

- [Tagset](../../concepts/tagset.md): changed (labels, v2).
- [Site tagsets record](../../concepts/site_tagsets_record.md): changed (body may be v2).

## Study checkpoint

`v3/tagset_labels`, Step 1 handoff, 2026-12-09 UTC, Claude rater, projected total **0.40** for Option A; options 0.40 / 0.50 / 0.45, non-additive. Scope v1 from `efebb5c` on `main`, assuming PR #609 merged (it merged before approval); reference R1. Intake not pristine: Claude read `Tagsets.php`, `PostStateView.php` and `PostResolution.php` before scoring. Single exposed rater.

## Enhancement Requests

- "What does open do?" Answered above; no scope change.

*— Claude · 2026-12-09 UTC*
