> **Feature plan:** [Step 1](./basic_first_welcome_step1_solution_assessment.md) · [Step 2](./basic_first_welcome_step2_feature_description.md) · [Step 3](./basic_first_welcome_step3_development_plan.md) · [Step 4](./basic_first_welcome_step4_implementation_summary.md)

# Step 2: Feature Description — The welcome page

Cycle: `v3/basic_first_welcome`; Mode: staged. Item 9 of the [basic-first epic](../basic_first_checklist.md).
Debug mode: enabled — [debug log](./basic_first_welcome_debug_log.md)
Effort study: `railspike-effort` / `v3/basic_first_welcome`; host ledger [basic_first_welcome.md](../effort_ledger/basic_first_welcome.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.55** (reaffirmed)
Storage changes: none
Status: Step 2 approved 2026-12-26 ("approved step 2")
Mockup: [Welcome page mockup](https://claude.ai/artifact/Xey2psrHHwre6zz9CcSc1q), private to the maintainer; plain HTML, five situations

## Problem

The home page breaks in IE6 and says nothing about it. In any browser, a visitor cannot tell whether the site, their browser or their sign-in is at fault when something is wrong.

## User stories

- As a visitor, I want the first page to confirm that everything works, so that I trust the site.
- As a visitor with a problem, I want to see which part fails, so that I know what to do or report.
- As a person using IE6, I want a page that works and tells me where I stand, so that I don't face a broken site.
- As a member, I want my sign-in refreshed at the door, so that it works when I start reading or posting.
- As an operator, I want one flag for this, so that I can turn it on or off at any time.

## Core requirements

- **Same page for everyone.** With the flag on, a plain `/` shows the welcome page in every browser. It is plain HTML and reads well with no styles or scripts.
- **Four checks, in order:** connection, browser, site, session. Each shows its result when it finishes. The first failure in an old browser is the last thing its scripts do.
- **Enter is pressed once.** The page waits for Enter. A cookie remembers it, and later visits to `/` go on to `/home/`.
- **Every page at `/` has a word address.** `/welcome/` and `/home/` work whether the flag is on or off.
- **Nothing that uses `/` today breaks.** An address such as `/?view=…`, the feed at `/`, and a site's own choice of home page keep working.

## Delivery scope

- Work type: application change.
- Included: the page, its checks, session refresh, the two addresses, the cookie, the flag (off by default), the header link to `/home/`, and the word-address rule in `PRINCIPLES.md`.
- Not included: thread pages and other pages in IE6, and turning the flag on for a live site.

## Completion boundary

- Entry: a person opens the site's bare address.
- Outcome: they see the results, press Enter and reach the full home page. The next visit goes there directly.
- Recovery: a failed check names the part that failed, with Details to copy. "Full site" is always there as a plain link. Turning the flag off restores today's `/`.
- Release: merged with the flag off. The maintainer turns it on after the IE6 check.

## Known environment: IE6

- Entry: the maintainer's IE6 VM opens the site over plain HTTP.
- Expected: the welcome, "Connection works", and "A version for this browser is under construction", with no script error.
- Next action for the visitor: follow "Full site" or "Browser check".
- Evidence: a screenshot from the VM. A test in a modern browser does not count. IE7 and IE8 each get the same check.

## Risks

1. **IE6 stops on a script error before it shows the message.** Impact: the MVP fails. Earliest check: the page alone in the IE6 VM, before anything else is built. Mitigation: the first script uses only what IE6 knows, and later scripts load only after the browser check passes.
2. **High-traffic mode keeps showing the old `/`.** The web server sends a saved copy before v3 runs, so the flag alone changes nothing. Mitigation: changing the flag refreshes the saved copies. Check it with high-traffic mode on.
3. **Session refresh expects the full page.** `private_site_auth.js` reads details that only the full layout prints. Check this early in Step 3. Mitigation: build it last; if it needs a rewrite, it becomes its own cycle.
4. **The installed app starts at `/`** and returns to the last page read from there. Impact: a slower or wrong launch. See the open question.

## Shared component inventory

| Existing | Decision |
| --- | --- |
| `DiagnosticsPage.php`, `templates/diagnostics.php` | Follow the pattern: plain HTML, answered without the database. |
| `public/assets/diagnostics.js` | Reuse its old-engine style and its `key: value` Details. |
| `/api/version` | Reuse for the site check. |
| `/api/auth_status`, `private_site_auth.js`, `key_bootstrap.js` | Reuse for the session check and refresh. |
| Home page choice in `Application.php` | Reuse at `/home/`, so each site keeps its own home page. |
| `HighTrafficRoute.php` | Extend with the two addresses. |
| `FeatureFlagRegistry.php` | Add `basic_first`. |

New: one page template and one small script. No existing page runs without the full layout and also signs the visitor in.

## User flow

1. A visitor opens `/`.
2. The page shows the welcome and "Connection works".
3. The browser, site and session checks report in turn.
4. The visitor presses Enter and reaches `/home/`.
5. Next time, `/` takes them straight to `/home/`.

## Success criteria

- In the IE6 VM, `/` shows the message with no script error.
- In a current browser, all four checks report within two seconds on a normal connection.
- A member whose session has expired but whose key is saved is signed in when they press Enter.
- During a database rebuild, the page still loads, and the site check says the site is busy.
- With scripts off, the page shows the welcome and working links, and no claim that was not checked.
- With the flag off, `/` is unchanged.

## Open question

Does the installed app open on the welcome page too? Kept open by the maintainer on 2026-12-26. This cycle does not change the app's start address. With the flag on, an installed app would therefore show the page once, until Enter. Decide before turning the flag on for zenmemes.com.

## Concepts touched

- New: welcome page. Changed: [high-traffic mode](../../concepts/high_traffic_mode.md), [feature flags](../../concepts/feature_flags.md).
- Used unchanged: [viewer session](../../concepts/viewer_session.md), [Browser check](../../concepts/browser_check.md), [failure details](../../concepts/failure_details.md).

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
