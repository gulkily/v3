# What differs between HTTP and HTTPS

Cycle: `v3/http_https_limits`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled — [debug log](./http_https_limits_debug_log.md)
Effort study: `railspike-effort`, protocol P2, reference R1; [cycle ledger](../effort_ledger/http_https_limits.md)
Extended estimates: disabled
**Cycle estimate: 0.12**
Storage changes: none
Status: page written 2026-12-29; next: the maintainer reviews and merges

Original request (2026-12-28, by voice): "As a side quest, could you please document all the limitations that we currently place on HTTP versus HTTPS clients?"

Authorization: the request above. Documentation only. Merge stays with the maintainer.
Outcome and work type: documentation. One new reference page, `docs/reference/http_and_https.md`, for maintainers and agents. Allowed files: that page, `README.md` (its index line) and this cycle's records. No application change.
Approach and risks: search the code for every use of the scheme and of browser features that need a secure page; check the features in a real browser. Risk: a limit is missed or overstated. Mitigation: each line names its source, and says whether v3 or the browser sets it. `localhost` counts as secure, so the check uses another host name.
Reuse decisions: link to `openpgp.md` and `authentication_modes.md` for their own subjects instead of repeating them.
Completion conditions: a reader can tell what works over each scheme, who decides it and where it is in the code. Correction: edit the page.
Concepts touched: none changed. Used: viewer session, kept page copies, push subscription.
Verification and recovery plan: check links, sources and `git diff --check`; run the browser comparison. Runtime, theme and deployment checks do not apply.
Starting revision: `bfaa634`. Branch: `docs/http-and-https`.
Feedback items: none matches. Related: PF-20261208-F01 (images over HTTP), PF-20261030-F47 (offer HTTPS on HTTP).

Planning commit: `bfd12a9`

Execution history: 2026-12-29, page written. Found six Copy buttons that do nothing over HTTP. Recorded on the page; not fixed, because this cycle is documentation only.

Study history: 2026-12-29, intake and entry **0.12**. Single exposed Claude rater; the code was searched before rating.

2026-12-29: closeout **0.12**, unchanged. Maintainer acceptance pending.

Outcome: the reference page and its README line. Limitation: Safari, Firefox and the cookie rule between schemes were not tested.

Verification: browser comparison in desktop Chrome, passed; live answers over both schemes, passed; links, anchors and named files, passed; `git diff --check`, passed. Smoke and full test suites not run: no application change.

Final review: only the allowed files changed.

*— Claude · 2026-12-29 UTC · Model: claude-opus-5-6*
