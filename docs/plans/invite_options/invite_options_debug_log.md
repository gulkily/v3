# Debug log: v3/invite_options

## 2026-12-07 UTC — intake and closeout (one-shot)

*Claude · 2026-12-07 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md, Railspike one_shot.md, the layer_shortcuts_active record as a template, the multi_redemption_invites Step 4 summary for the signed limit.
- Essential: `Max-Redemptions` is signed at issuance and the API already took `max_redemptions`; only the browser form lacked a control.
- Friction: no package-lock.json, so `npm ci` refuses; `npm install --no-save` was needed for playwright-core. Theme previews need `data-theme` on the root as well as the stylesheet swap.
- Found while testing: a pending (lost-response) invite would have shown the newly typed count on re-check; fixed by carrying the signed count.
