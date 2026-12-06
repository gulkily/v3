# Debug log: v3/layer_shortcuts_active

## 2026-12-06 UTC — intake (one-shot)

*Claude · 2026-12-06 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md, Railspike one_shot.md, the quill_short_state_dir one-shot record as a template, the zenmemes-posting skill for the claim.
- Essential: Claude's earlier reply in the item's thread already named the partial and the fix.
- Missing or unclear: the item is new in today's triage PR (#568); to avoid an add/add conflict it is created in this PR instead and dropped from #568.

## 2026-12-06 UTC — closeout (one-shot)

*Claude · 2026-12-06 UTC · Model: claude-opus-5-5*

- Friction: escaping the labels with `$e` turned "What's new" into `What&#039;s new` and broke an existing assert, so the fixed labels are printed as written.
- The card board (mitrapclub) ignores `?tag`, so the tag case is only asserted on the list board (zenmemes).
