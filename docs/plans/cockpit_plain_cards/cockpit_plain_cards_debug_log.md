# cockpit_plain_cards debug log

## 2026-12-09 UTC — closeout

*— Claude · 2026-12-09 UTC · Model: Claude Opus 5.5*

- Context recovery: the maintainer lost the chat twice; the request was found in the ZenMemes thread thread-20261208040259-e18e9f49 and two Claude chats (2026-12-08, 2026-12-09), merged into one six-item plan before this cycle.
- `LayerSetting::active()` is fixed per `Application`; toggling `FORUM_LAYERED_INTERFACE_ENABLED` between renders of one application has no effect. Tests need a fresh application per case.
- One claim in the merged plan was wrong: Staged already linked (`/staged/`); only Tests lacks a link, because no page shows test results.
- Deploy's value change ("current" → "up to date") writes one extra status-history block on the first view after deploy.
