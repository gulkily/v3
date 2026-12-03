# www redirect flag

Cycle: `v3/www_redirect`; Mode: one-shot; Record/index: this file, [plans index](../README.md)

Debug mode: enabled (project marker `.railspike_debug_on`)

Effort study: `railspike-effort`, protocol P2, reference R1; [host ledger](../effort_ledger/www_redirect.md). Standing P2 enrollment.

Extended estimates: disabled (one approach, no stages)

**Cycle estimate: 0.08 (execution entry; intake missing, see Study history)**

Status: plan written; next permitted action: implement.

## Original request

Maintainer, 2026-12-03, in a chat about jetlaghq.com. He first asked for the DreamHost panel setting that redirects `www` automatically. The panel no longer has one; DreamHost's help page says to use `.htaccess`. He then wrote: "thanks, can you please add a feature flag for this in v3 and make a pr".

## Authorization

The request above covers one new feature flag that redirects the `www.` host to the bare domain, with tests and documentation, pushed as an open PR. It does not cover the opposite direction (bare domain to `www`), editing `public/.htaccess`, changing any site's settings, or deploying.

Direction is an assumption: the chat showed both directions and he did not pick one. `www` to bare is taken because v3's sites are addressed without `www` (zenmemes.com, jetlaghq.com). The PR says so.

## Outcome and work type

Application change. With `FORUM_WWW_REDIRECT_ENABLED` on, a GET or HEAD request that reaches PHP on a host starting with `www.` is answered with a 301 to the same path and query on the bare host, same scheme. Off by default; an operator turns it on at Tools → Feature Flags.

Why a site wants it: the session cookie is `__Host-`-prefixed and browser keys live in per-origin storage, so `www.example.com` and `example.com` are two separate sign-ins to the same board.

## Approach and risks

A small pure helper returns the target address or null; `FrontController::handleRequest` calls it right after the flags are loaded, before any cache or page work.

- PHP, not `.htaccess`: the server keeps a local edit to `public/.htaccess`, and a flag has to be switchable from the browser. Cost: requests Apache answers without PHP are not redirected (plain files in `assets/`, high-traffic static pages, directly served images). Those carry no session, and the next PHP-served click redirects. Recorded as a limit, not fixed here.
- Risk: the bare domain does not reach this site, so turning the flag on sends `www` visitors nowhere. Mitigation: the flag description says to check the bare domain first; the redirect is sent with `Cache-Control: no-cache`, so turning the flag off takes effect at once; `FORUM_WWW_REDIRECT_ENABLED=false` in the environment overrides the site setting.
- Risk: redirecting a POST drops its body. Mitigation: only GET and HEAD are redirected.
- Risk: a crafted Host header or request target produces an open redirect. Mitigation: the target host is the request's own host minus `www.`, limited to hostname characters; the request target must start with a single `/`.
- The instance probe, client downloads, docs and wait-page previews are answered before the flags load and stay as they are.

## Reuse decisions

- Flag: `FeatureFlagRegistry` definition, `siteMutable`, group `ACCESS`, appended to that group in `PRESENTATION_ORDER` (CONTRIBUTING.md, Feature flag presentation order). No new settings surface.
- Scheme: `ViewerSessionCookie::requestIsHttps()`, the existing HTTPS check.
- Host cleaning: the same character class `Application` and `RouteServices` use for `HTTP_HOST`.
- Redirect headers: same shape as the existing high-traffic alias redirect in `FrontController` (301 plus `Cache-Control: no-cache`).
- New: `ForumRewrite\Host\WwwRedirect`, one static function. Nothing existing decides a host-level redirect.
- Tests: `ImportHttpServer` and `ImportTestWorkspace`, as `ImageServingTest` uses them.

## Completion conditions

- Flag on: `GET http://www.<host>/threads/?page=2` answers 301 with `Location: http://<host>/threads/?page=2`. Flag off, bare host, or POST: no redirect.
- The flag shows once on the Feature Flags page under Access.
- Recovery: turn the flag off, or set `FORUM_WWW_REDIRECT_ENABLED=false`.
- Release: PR open; the maintainer merges, deploys and turns the flag on per site. Production acceptance (jetlaghq.com) is his.

## Concepts touched

- [feature flags](../../concepts/feature_flags.md): used; unchanged.
- www redirect: proposed new entry `docs/concepts/www_redirect.md`.

## Verification and recovery plan

- Unit: `WwwRedirectTest` for the helper (hosts, ports, scheme, bad input).
- End to end: a PHP server with the flag on and off, requested with a `www.` Host header.
- `./v3 test --smoke WwwRedirectTest FeatureFlagEvaluatorTest`. Full suite not run.
- Not applicable: themes and nav icons (no UI beyond one row on the existing flags page).
- Unverified by this cycle: Apache on DreamHost and the real jetlaghq.com DNS. No feedback item in `docs/feedback/items/` matches this change.

## Starting revisions and branch

Branch `feat/www-redirect` from `origin/main` at `4fb7af04`.

Planning commit: pending.

## Dated execution history

- 2026-12-03: record written.

## Study history

- Intake: missing. The front controller, `.htaccess` and flag registry were read before any estimate was written; not reconstructed.
- 2026-12-03 execution entry **0.08**, scope v1, R1, P2. Single exposed Claude rater. Not hours.

## Enhancement requests

None.

*— Claude · 2026-12-03 UTC · Model: claude-fable-5-2*
