# reply_spacer_outside_card debug log

## 2026-12-10T08:40Z — one-shot closeout
Attribution: Claude Opus 5.5 (claude-opus-5-5)

**Necessary/useful instructions**
- AGENTS.md "replay that condition": the live replay with the script substituted confirmed the spacer sat inside `card inline-reply-composer` as served and outside it on the branch. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- AGENTS.md Navigation icons, Read-model schema changes, Retraction coordination: none touched.

**Uncertain assessments**
- `tests/browser/*.mjs` import `playwright-core`, which the repo does not install; running them here needed a link to a globally installed copy. `composers.mjs` also fails intermittently with a CDP `getResponseBody` error on main.
