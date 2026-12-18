# owa_launch_bound — debug log

## 2026-12-18T01:05Z — closeout

*— Claude · 2026-12-18 UTC · Model: claude-opus-5-5*

- Instructions used: AGENTS.md (one-shot, first-paint rule, error timeouts, tests, schema callout, effort study), `docs/railspike/docs/workflow/one_shot.md`, the `owa_instant_launch` record as the shape. Essential: the first-paint rule (the worker picks the card before delivery) and "every step that can stall has a timeout".
- Diagnosis came from a screen recording: about 11 s black, then 20+ s white. Black matched the resume redirect to a non-reader page (unbounded); white matched a body trickling after headers (the old race only covered headers).
- Friction: the predecessor's fix looked complete in its own tests because they only covered reader routes and headers-only stalls; the reported failure needed a non-reader route and a trickling body to replay.
- Friction: a rebuilt `Response` is type `default`, so `keepable` has to be decided before the body is read.
- Friction: an apostrophe in a single-quoted PHP flag description broke every PHP test; caught by the first related test run.
- Friction: navigation preload (fast navigation) sends its own request on the reload; the check measures time to open instead of request counts.
- Missing: a way to measure live launch timing from the workspace (zenmemes.com unreachable through the session proxy).
- Open: real-iPhone check on a poor connection.
