# private_site_app_parity — debug log

## 2026-12-02T21:50Z — one-shot closeout

*— Claude Opus 5.5 · 2026-12-02 UTC*

- Instructions used: AGENTS.md, Railspike `one_shot.md`, implementation standards; predecessor `private_site_offline` records.
- Essential: `owa_resume_one_shot.md` states resume was limited to sites that link the manifest; the instant launch exclusion copied it. Neither had a privacy reason of its own.
- Useful: curl against jetlaghq.com showed the manifest already loads signed out, so only the `<link>` was missing.
- Friction: the first manifest assertion went through `Application`, which gates it; the real request path is `FrontController`.
- Missing: no way to test iOS home-screen scope off-device.
