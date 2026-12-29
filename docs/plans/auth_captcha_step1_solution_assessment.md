> **Feature plan:** [Step 1](./auth_captcha_step1_solution_assessment.md) · [Step 2](./auth_captcha_step2_feature_description.md) · [Step 3](./auth_captcha_step3_development_plan.md) · [Step 4](./auth_captcha_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / v3/auth_captcha, standing P2 enrollment, [ledger](effort_ledger/auth_captcha.md)
Extended estimates: enabled
**Cycle estimate: 0.90**
Storage changes: none
Status: Step 1 written 2026-12-29, awaiting approval

# Auth CAPTCHA

## Original Query

> can you please familiarize yourself with basic http auth setup like in pollyanna and make a plan to add it as an optional feature flag here. we can title it auth captcha, or something similar. the captcha is to log in with admin/admin

## Understood intent

Give operators a reversible way to reduce automated traffic before it consumes PHP workers. The public answer deters simple crawlers. Anyone can automate it.

## Problem

The December 28 logs showed PHP worker shortages and heavy traffic to documentation, while ordinary visitors still need to read, vote and reply.

Feedback: No matching item found. [PF-20261111-F21](../feedback/items/PF-20261111-F21.txt) covers robots.txt. Write contention and optimistic feedback remain separate.

## What Pollyanna does

Pollyanna [defaults the switch off](https://github.com/gulkily/pollyanna/blob/cc01ff97329d0d477896b1baea994fc9dc4e22bb/default/template/perl/setup.pl). Its [page generator](https://github.com/gulkily/pollyanna/blob/cc01ff97329d0d477896b1baea994fc9dc4e22bb/default/template/perl/pages.pl#L892-L941) prepares a configurable 401 response and installs [Apache Basic Auth](https://github.com/gulkily/pollyanna/blob/cc01ff97329d0d477896b1baea994fc9dc4e22bb/default/template/htaccess/htaccess_htpasswd.template). Its [visitor guide](https://github.com/gulkily/pollyanna/blob/cc01ff97329d0d477896b1baea994fc9dc4e22bb/default/theme/yavista/template/html/page/pollyanna/instance.html#L52) suggests admin/admin. Leave its optional cookie shortcut out of v3.

## Shared behavior

Add **Auth CAPTCHA** under Tools → Feature Flags → Access and identity. Default `FORUM_AUTH_CAPTCHA_ENABLED` to off. Use existing signed changes and environment precedence.

Visitors enter `admin` in both fields of the browser prompt. Correct answers reopen the original destination, including deep links. The answer grants no identity, approval or operator rights. Keep all existing access and signature checks.

[Browsers can hide the prompt hint](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/WWW-Authenticate#realm). Explain both fields in the challenge and on a self-contained 401 page with Retry after cancellation. Verify that first-time visitors can discover the answer on phone and desktop. Never request a personal password.

## Option A — Challenge page visits

**Estimate: 0.90**

Storage changes: none

Have Apache challenge HTML page reads before serving cached or dynamic pages, including the board, threads, composer, Docs and Forte. Keep assets, APIs, submissions, downloads, agent discovery and robots.txt on their existing paths.

- A crawler stopping at the first page never discovers its scripts. An open composer can still submit when the operator flips the flag.
- Direct API and asset traffic can continue. The main uncertainty is preserving fast cached reads when browsers resend credentials.

## Option B — Challenge the whole site

**Estimate: 1.15**

Storage changes: none

Apply Pollyanna’s site-wide approach to every network request except the challenge help and essential host checks. Include scripts, APIs, downloads and writes.

- Covers clients that request expensive endpoints directly.
- Quill, imports, background sync and existing tabs could receive a 401 mid-operation. Supporting those clients and testing draft recovery drive the extra work.

## Recommendation

Choose **A** as one releasable slice on supported Apache hosts. Measure changes in PHP worker failures, page requests and successful submissions. The gate cannot shorten a vote’s write lock.

First prove two conditions on an isolated [Apache host](https://httpd.apache.org/docs/2.4/howto/auth.html). Verify the host allows Basic Auth. Then demonstrate a cached thread and its assets still reach Apache directly after login.

Today [Apache](../../public/.htaccess), [HighTrafficMode](../../src/ForumRewrite/Host/HighTrafficMode.php) and [FrontController](../../src/ForumRewrite/Host/FrontController.php) exclude requests carrying Authorization from shared cache hits. Preserve that rule for unrelated credentials and private content. Check browsers that [reuse credentials](https://www.rfc-editor.org/rfc/rfc7617.html#section-2.2) even after disable.

Verify correct, wrong and canceled attempts, JavaScript off, offline copies, signed-in members, private boards, deploy and cache restore. Never cache the challenge as content. Confirm exactly one post, reply and vote after retry.

If setup fails, keep prior routing and show recovery details. Provide a shell override if Tools is unreachable. Confirm disabling restores ordinary access without clearing drafts. No dependency additions or live rollout proposed.

## Concepts touched

Proposed: Auth CAPTCHA. Extend [feature flags](../concepts/feature_flags.md) and [high-traffic mode](../concepts/high_traffic_mode.md). Keep [viewer sessions](../concepts/viewer_session.md) unchanged. Option B also affects [agent posting](../concepts/agent_posting_client.md).

## Study checkpoints

Intake: 2026-12-29 UTC, v3/auth_captcha v1, e008f16dd, R1/P2, 0.75. Optional shared prompt, retry, safe disable and verification across public paths. Single exposed Codex rater after the performance diagnosis and feedback search, before inspecting Pollyanna. All three R1 hashes verified.

Step 1: 2026-12-29 UTC, same baseline, rater and references, v2/A 0.90, alternative v2/B 1.15. Page coverage clarified. Cache exclusions and host recovery raised the projection. Approval and acceptance pending.

*— Codex · 2026-12-29 UTC*
