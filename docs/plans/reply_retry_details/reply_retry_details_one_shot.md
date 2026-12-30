# Reply Retry details

## Scope and authority

2026-12-30 UTC. Ilya asked “let's start by making the retry button output a short summary and details expando of why #4 happened”. One-shot application change on fix/reply-retry-details from main 24bc97aafb0388fea22d42a9b88078c0fb633536. Related [bare card work](../reply_bare_card/reply_bare_card_one_shot.md). No matching feedback item found. No changes to submission, server, automatic retries, deployment or merging.

## Plan and acceptance

Extend public/assets/browser_signing.js to preserve the failing step of the thread read, bound the wait and distinguish a missing card from an HTTP failure. Extend the existing accessible status and Retry in public/assets/reply_continuation.js with native closed Details and Copy per CONTRIBUTING.md. Keep diagnostics local and omit content, credentials and URLs. In both inline and dedicated views, repeated failures must replace stale details and successful recovery must replace the placeholder without resending. Exercise tests/browser/reply_full_card.mjs or isolated Chromium equivalents including a frame. Check syntax and smoke tests where available.

## Study history

2026-12-30 UTC intake after source inspection. v3/reply_retry_details v1 / R1 / P2, exposed single rater ChatGPT, projected total 0.15. No pristine estimate.

— ChatGPT · 2026-12-30 UTC
