# Choose a body format when posting with Quill

Cycle: v3/quill_body_format, one-shot, [plans](../README.md)
Debug mode: enabled
Effort study: railspike-effort, standing enrollment R1/P2, [ledger](../effort_ledger/quill_body_format.md)
Storage changes: none
**Cycle estimate: 0.3**

Status: approved for implementation through PR. No merge, deployment or live posts.
Request: “approved, please take it all the way to pr with one-shot” following review of the Markdown option plan.
Branch: feat/quill_body_format from 1db88b9.

## Approved plan and baseline update

Add --markdown and --body-format markdown|plain to thread and reply in public/quill.py, quill.php and quill.pl. Never infer from filenames. Since draft 835c31a, main added --format. Keep it and reuse its option validation, operation.txt Body-Format field, canonical record builder (user post only), protocol discovery and prepared field map. Signed defaults remain plain, prepared defaults remain site-controlled. Verify explicit prepared headers before signing. Reject conflicting choices and resume/replace overrides before network access. Preserve staged choices, early resume metadata and exact signed retry bytes. Older operations without a choice retain default behavior. Leave drafts recoverable on mismatch.

Update help, versions, docs/reference/agent_api.md and [agent posting client](../../concepts/agent_posting_client.md). Reuse [post body formatting](../../concepts/post_body_formatting.md). No server, schema, DM, trouble report, renderer, existing post editing or dependency changes.

Acceptance: use tests/QuillClientTest.php against local HTTP servers across clients and protocols. Check explicit choices, defaults, get_post and rendering, bootstrap isolation, image and event flows, invalid input, interrupted preparation, signed retry, legacy resume and staged replacement. Run smoke plus QuillClientTest, Python client tests, syntax checks and diff check. Main risks are port drift and silent fallback. Roll back by reverting client changes.

## Study history

2026-12-15 UTC, Codex, exposed intake v1 0.3 after inspection at 835c31a. Execution v2 0.3 reaffirmed at 1db88b9. Same outcome and recovery with upstream --format reuse. Frozen references not reverified.
