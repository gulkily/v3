> **Feature plan:** [Step 1](./basic_first_welcome_step1_solution_assessment.md) · [Step 2](./basic_first_welcome_step2_feature_description.md) · [Step 3](./basic_first_welcome_step3_development_plan.md) · [Step 4](./basic_first_welcome_step4_implementation_summary.md)

# Step 1: Solution Assessment — A welcome page for old browsers

Cycle: `v3/basic_first_welcome`; Mode: staged. The MVP of the [basic-first epic](../basic_first_checklist.md) (item 9).
Debug mode: enabled — [debug log](./basic_first_welcome_debug_log.md)
Effort study: `railspike-effort` / `v3/basic_first_welcome`; host ledger [basic_first_welcome.md](../effort_ledger/basic_first_welcome.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.55** (Option B, home page only, with visible checks and session refresh; earlier 0.40 without them, and 0.25 for Option A)
Storage changes: none, in every option.
Status: Step 1 revised twice 2026-12-26 (Option B, home page only, same page for every browser); awaiting approval

## Original Query

> I think done MVP is IE6 seeing a welcome page that doesn't hate it, fail to pass requirements to go into richer site, and see an under construction message.

## Understood Intent

A person opens the site in IE6. They get a plain page that works and treats them kindly. The browser is checked for what the full site needs, and it fails. The page then says that a version for this browser is under construction. Reading and posting in IE6 come later.

## Problem Statement

IE6 gets the full site today, which is unusable there, and nothing tells the visitor why.

## Shared by every option

The [revised direction](#revised-direction-2026-12-26) replaces the wording and the cookie below.

- **The check asks what the browser can do, not its name.** Proposed: it needs `document.querySelector` and `window.addEventListener`. IE8 and older should fail; IE9 and newer should pass. It does not test storage, because private windows can block storage in good browsers.
- **The page is plain HTML with no stylesheet or site script**, like `/diagnostics/`.
- **The wording is short.** Draft:

  > **Welcome to ZenMemes**
  > Your browser reached us, and this page works.
  > The full site needs a newer browser. A version for yours is under construction.
  > Try the full site anyway · Browser check

- **"Try the full site anyway" is remembered in a cookie.** A wrong result never locks anyone out.
- **It sits behind the `basic_first` flag**, off by default.

## Option A — Check on every page, separate welcome page

**Estimate: 0.25**

Driver: one small check in both layouts, plus one page. Uncertainty: how IE6 behaves when it leaves a page while loading it.

A small script comes first in the head of every page. A browser that fails goes to `/welcome/`. Any other browser stays where it is.

- Pro: it works from any address, including shared links.
- Pro: modern visitors see no change and load no extra page.
- Pro: the stylesheet gate is not needed, so no IE6 test has to come first.
- Con: an old browser with scripts turned off still gets the full site.

## Option B — Everyone starts on the welcome page

**Estimate: 0.40**

Driver: moving the front page and keeping returning members fast. Uncertainty: the effect on the installed app and saved front pages.

`/` becomes the welcome page. Browsers that pass go on to the full site right away.

- Pro: closest to the "signal test page" of item 8. It also works with scripts off.
- Con: every modern visitor loads an extra page first.
- Con: a shared link to a thread skips it, so IE6 still breaks there.

## Option C — Welcome message inside every page

**Estimate: 0.45**

Driver: hiding the message, or the rest of the page, before anything shows. Uncertainty: hiding the full page in IE6.

Every page carries the message at the top. Browsers that pass hide it.

- Pro: the message shows even with scripts off.
- Con: text browsers such as Lynx can already read and post, and they would be told their version is under construction.
- Con: IE6 still downloads the whole page. The front page is about 186 KB of HTML today.

## First recommendation (not chosen)

**Option A.** In IE6 it gives exactly the three things asked for, at any address. Item 8 can later turn the same page into the signal test page.

**Vertical-slice viability:** Yes. IE6 opens any page, lands on the welcome page, reads the message, and can still try the full site. Done means the maintainer sees this in the IE6 VM.

**Checked 2026-12-26:** zenmemes.com answers IE6's browser name over plain HTTP with no move to HTTPS, so IE6 should be able to connect. `/welcome/` is not in use. Nothing here has been tried in IE6 yet.

## Revised direction (2026-12-26)

The maintainer, in two messages:

> option b, just for the home page for now, thread pages and other pages are a more complex issue

> i think it would be good for this feature (which is a feature flagged feature) to show the same welcome page to all browsers, which will most of the time just give someone a good feeling that everything is working (and the page will check for this and display the confirmation) or to know right away that there is a technical issue. this would also be a great place to refresh a session key, if needed.

**Estimate: 0.55**

With the flag on, `/` is the welcome page for everyone until they press Enter once. It checks that things work and shows the result. Other pages stay as they are, so a thread link opened in IE6 still breaks for now.

**Addresses.** Every page shown at `/` also has a word address:

- `/welcome/` is the welcome page.
- `/home/` is the full home page.
- Both always work. The flag only decides which one `/` shows.

**What the page checks:**

| Check | Good | Problem |
| --- | --- | --- |
| Connection | The page arrived, so it works. | None; without it there is no page. |
| Browser | It can run the full site. | "A version for this browser is under construction." |
| Site | The server answers a small request. | A short message, with Details to copy. |
| Session | Signed in, or a guest. | Refreshes it first. Shows a message only if that fails. |

The page starts with the connection line in plain HTML. Each later line appears when its check finishes. The checks run in the order above, so an old browser stops at the second line and never meets a script it cannot run. A browser without scripts sees the welcome, the connection line and the links.

**Draft wording, all good:**

> **Welcome to ZenMemes**
> Connection works
> Browser works
> Site works
> Signed in as ilyag
> **Enter** · Browser check · For agents

**Draft wording, IE6:**

> **Welcome to ZenMemes**
> Connection works
> A version for this browser is under construction
> Full site · Browser check · For agents

**Enter.** The page waits until the visitor presses Enter, even when every check passes. A cookie then remembers it, so later visits to `/` go on to `/home/` without the page. The browser reads the cookie, so the server still sends everyone the same page. The visitor sees the page again at `/welcome/`, or after clearing cookies. The IE6 "Full site" link does not set the cookie.

**Session refresh uses what exists.** `private_site_auth.js` signs a browser with a saved key back in. `key_bootstrap.js` gets a new key when a browser lost its key but kept its session. The welcome page runs them; it adds no new sign-in method. This part comes last in the build, so it can move to its own cycle if it grows.

**IE7 and IE8** get the same page, and the browser check decides for them too. Each gets its own test, separate from IE6.

**What depends on `/` today, for Step 2 to settle:**

- The site name in the header should link to `/home/`, so moving around the site never repeats the checks.
- The installed app starts at `/`, and a script there returns it to the last page read. See question 2.
- High-traffic mode keeps a ready-made copy of `/`. Both pages need one. The welcome page holds nothing about the visitor, so one copy serves everyone.
- Agents that fetch `/` get the welcome and its links instead of the board. `/threads/` still gives the board.
- Sites with their own home page keep it at `/home/`. The flag is off by default, so no site changes until its operator turns it on.

**Vertical-slice viability:** Yes. A person in any browser opens the home page and learns at once whether the site works for them. Turning the flag off puts the full home page back at `/`. Done means the maintainer sees the good result in a modern browser and the under construction line in the IE6 VM.

*Revised — Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

## Open questions

1. Answered 2026-12-26: the page waits for Enter, and a cookie remembers it ("still needs to click enter, but saved to cookie"). See Enter, above.
2. Does the installed app open on the welcome page too? Open; the maintainer kept it open on 2026-12-26. Opening at `/home/` launches faster. Opening on the welcome page gives the app the same check and session refresh. With the cookie, the welcome page would appear in the app once, not at every launch. It must be decided before the flag is turned on for a site with installed apps, because they start at `/`.

Answered 2026-12-26: `/home/` and `/welcome/` are the addresses; every browser sees the welcome page; IE7 and IE8 are included, with separate tests.

## Concepts touched

- New candidate: old-browser welcome (the check and its page).
- Used unchanged: [viewer session](../../concepts/viewer_session.md), [Browser check](../../concepts/browser_check.md), [feature flags](../../concepts/feature_flags.md), [no-script presentation](../../concepts/no_script_presentation.md).

## Enhancement requests

- 2026-12-26: Option B, limited to the home page. Correction of direction; included. Thread pages and other pages are left for later epic items.
- 2026-12-26: Same page for every browser, with visible checks and session refresh. New scope; included, estimate raised from 0.40 to 0.55.
- 2026-12-26: "even if a page is at /, it should have an equivalent word path." Included for these two pages. Also proposed for `PRINCIPLES.md`, under "URLs are interface", as part of this cycle.

Related item: [PF-20261129-F06](../../feedback/items/PF-20261129-F06.txt), one theme with IE6-level support, stays open.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
