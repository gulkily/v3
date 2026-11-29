# ie6_hidden_fallback Railspike debug log

## 2026-11-29 UTC — closeout (one-shot)

- Instructions read: AGENTS.md, Railspike one-shot workflow, existing one-shot record and ledger for format.
- Cause found from the screenshot: IE6 ignores `hidden` and attribute selectors; `<details>` panel always open and absolutely positioned over the nav.
- Pollyanna reference: hides with inline `style="display:none"`; light mode strips scripts/styles server-side (route.php).
- Smoke run 1: one failure caused by this change (test helper did not strip the new block); fixed. Run 2: 498/498.
- Not verified: actual IE6 rendering (no VM access).
