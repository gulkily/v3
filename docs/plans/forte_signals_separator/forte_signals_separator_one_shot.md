Cycle: `v3/forte_signals_separator`; Mode: one-shot; Record/index: [plans index](../README.md)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/forte_signals_separator`; host ledger [forte_signals_separator.md](../effort_ledger/forte_signals_separator.md). Standing P2 enrollment.

Extended estimates: enabled

**Cycle estimate: 0.05**

Status: planned; next permitted action: implement.

Storage changes: none

Original request (2026-12-24): https://zenmemes.com/threads/thread-20261224054942-772b963c ("small visual issue in forte interface"). Its screenshot highlights "Liked by ilyagFlagged by ilyag" in the Forte reading pane. Feedback: PF-20261224-B01, PF-20261212-B07.

Authorization: Ilya, 2026-12-24: "can you please help me fix this small visual issue" and "one-shot if you think it's appropriate." Covers the fix, branch, PR and thread reply; not merge or deploy.

Outcome and work type: application change, CSS only. In Forte, the liked, flagged and title parts of the signals line are separated by " · ", as on the regular site. The highlighted line, the buttons under it and their feedback text start at the same left edge as the post text (PF-20261212-B07, the same line in the same rules).

Approach and risks:
- Cause: the separator rule is in `content-interactions.css`, which Forte pages don't load. Loading that sheet in Forte would bring in unrelated button and card rules, so `forte.css` gets the one separator rule instead.
- The post body has side padding (0.75rem, 0.35rem on phones); the rows below it have none. They get the same values. Reply cards pad the whole card, so their rows already line up and must not be padded twice; the selectors reach the opening post only.

Reuse decisions: `templates/partials/post_signals.php` markup and the separator pattern in `content-interactions.css`; no markup or script change.

Completion conditions: `/forte?selected=<thread>` shows the separator and one left edge, on desktop and phone, including after a click adds a name in place.

Concepts touched: none.

Verification and recovery plan: extend the Forte check in `tests/browser/post_signals.mjs` (fails before, passes after); `./v3 test --smoke PostSignalsTemplateTest`; screenshots at desktop and phone widths. Full suite not run.

Starting revision and branch: `fix/forte-signals-separator` from `origin/main` `61e492edd`.

Planning commit: pending.

Study history:
- 2026-12-24 UTC, intake: **0.05** whole cycle. Exposure: the template and CSS had been read before the estimate. Claude, single exposed rater.

*Claude · 2026-12-24 UTC · Model: claude-opus-5-6*
