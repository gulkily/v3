> **Feature plan:** [Step 1](./basic_first_welcome_step1_solution_assessment.md) · [Step 2](./basic_first_welcome_step2_feature_description.md) · [Step 3](./basic_first_welcome_step3_development_plan.md) · [Step 4](./basic_first_welcome_step4_implementation_summary.md)

# Step 1: Solution Assessment — A welcome page for old browsers

Cycle: `v3/basic_first_welcome`; Mode: staged. The MVP of the [basic-first epic](../basic_first_checklist.md) (item 9).
Debug mode: enabled — [debug log](./basic_first_welcome_debug_log.md)
Effort study: `railspike-effort` / `v3/basic_first_welcome`; host ledger [basic_first_welcome.md](../effort_ledger/basic_first_welcome.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.40** (Option B, home page only; the first recommendation, Option A, was 0.25)
Storage changes: none, in every option.
Status: Step 1 revised 2026-12-26 to Option B, home page only; awaiting approval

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

The maintainer: "option b, just for the home page for now, thread pages and other pages are a more complex issue".

**Estimate: 0.40**

`/` becomes the welcome page. The full home page moves to `/home/`. Every other page stays as it is, so a thread link opened in IE6 still breaks for now.

**What each visitor gets at `/`:**

| Visitor | Result |
| --- | --- |
| Browser that passes the check | Goes on to `/home/` before anything shows. |
| IE6, scripts on | The check fails. The page says a version for this browser is under construction. |
| No scripts: Lynx, agents, IE6 with scripts off | The welcome and the links. No "under construction" line, because nothing was checked. |

**Draft wording:**

> **Welcome to ZenMemes**
> Your browser reached us.
> *(only after a failed check)* The full site needs a newer browser. A version for yours is under construction.
> Full site · Browser check · For agents

"Full site" is a plain link to `/home/`, so a wrong result locks nobody out and no cookie is needed.

**What depends on `/` today, for Step 2 to settle:**

- The installed app starts at `/`. It should start at `/home/`. Apps already installed keep `/`, so they need their kept copy to work from either address.
- The site name in the header links to `/`. It should link to `/home/`, so moving around the site never adds the extra step.
- High-traffic mode keeps a ready-made copy of `/`. `/home/` needs the same.
- Agents that fetch `/` get the board today. They would get the welcome and its links instead. `/threads/` still gives the board.
- Some sites choose their own home page, such as a gallery, and a fresh local copy opens on Getting started. The flag is off by default, so they do not change.

**Cost to modern visitors:** one extra small request when they open `/`. The page needs no database, so it should answer quickly.

**Vertical-slice viability:** Yes. IE6 opens the home page, sees the welcome and the message, and can follow a link. Turning the flag off puts the full home page back at `/`; `/home/` should keep working so saved links survive. Done means the maintainer sees it in the IE6 VM.

*Revised — Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

## Open questions

1. Is `/home/` a good address for the full home page?
2. Should modern visitors skip the welcome without seeing it? Assumed yes. The other choice is to show it briefly, like a signal test.
3. Is it right that IE7 and IE8 fail the check too? Assumed yes.

## Concepts touched

- New candidate: old-browser welcome (the check and its page).
- Used unchanged: [Browser check](../../concepts/browser_check.md), [feature flags](../../concepts/feature_flags.md), [no-script presentation](../../concepts/no_script_presentation.md).

## Enhancement requests

- 2026-12-26: Option B, limited to the home page. Correction of direction; included. Thread pages and other pages are left for later epic items.

Related item: [PF-20261129-F06](../../feedback/items/PF-20261129-F06.txt), one theme with IE6-level support, stays open.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
