# Reply Retry details

## Scope and authority

2026-12-30 UTC. Ilya asked “let's start by making the retry button output a short summary and details expando of why #4 happened”. One-shot application change on fix/reply-retry-details from main 24bc97aafb0388fea22d42a9b88078c0fb633536. Related [bare card work](../reply_bare_card/reply_bare_card_one_shot.md). No matching feedback item found. No changes to submission, server, automatic retries, deployment or merging.

## Plan and acceptance

Extend public/assets/browser_signing.js to preserve the failing step of the thread read, bound the wait and distinguish a missing card from an HTTP failure. Extend the existing accessible status and Retry in public/assets/reply_continuation.js with native closed Details and Copy per CONTRIBUTING.md. Keep diagnostics local and omit content, credentials and URLs. In both inline and dedicated views, repeated failures must replace stale details and successful recovery must replace the placeholder without resending. Exercise tests/browser/reply_full_card.mjs or isolated Chromium equivalents including a frame. Check syntax and smoke tests where available.

## Study history

2026-12-30 UTC intake after source inspection. v3/reply_retry_details v1 / R1 / P2, exposed single rater ChatGPT, projected total 0.15. No pristine estimate.

— ChatGPT · 2026-12-30 UTC

## Execution and review

2026-12-30 UTC. Planning commit fdfe92bed310fb249f48dbde5d956f4b5bb96be3. Implemented per plan with a 15 second limit per thread read and clipboard selection fallback. Each Retry replaces the previous report. The report includes frame context, timing, response status, redirect and read count. The server response body is deliberately excluded. No schema or deployment changes.

Node syntax checks passed on both assets and the browser test. Isolated Node harness with stub DOM, thread responses and standalone/embedded window flags passed network failure, Copy, 503, absent card twice, malformed card, disclosure reset and successful replacement. Added browser coverage for failure followed by 503 and recovery. Chromium launcher target missing. Clone failed and the GitHub connector supplied individual files, so ./v3 smoke and PHP checks unavailable. Full suite not run. Actual iframe, themes, browser clipboard, timeout, roles and production incident unverified. Reviewed scope against the planning commit. No change to posting or storage. Completion commit includes this record. Production acceptance pending.

2026-12-30 UTC implementation checkpoint v1 / R1 / P2 projected total 0.15 unchanged, same exposed rater.

— ChatGPT · 2026-12-30 UTC
