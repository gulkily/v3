# Debug log: v3/layer_failure_details

## 2026-12-09 UTC — intake (one-shot)

*Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md, CONTRIBUTING.md (Error messages and diagnostics), Railspike one_shot.md, the layer_pi_outline one-shot record as a template.
- Essential: the pasted report itself; `Version: unavailable` traced to the `app-version` meta being behind the app-version notification flag.
- Missing or unclear: no feedback item matches; the reporter's actual failure cause can't be replayed from here.

## 2026-12-09 UTC — closeout (one-shot)

*Claude · 2026-12-09 UTC · Model: claude-opus-5-5*

- Friction: `tests/browser/layer_switch.mjs` imports `playwright-core` but the repo has no package.json; ran it with a local, untracked `node_modules/playwright-core` symlink.
- The probe goes through Playwright's route, so the abort case reports `TypeError: Failed to fetch`, and the 404 case reports the status, which is what a real browser would show.
