> **Feature plan:** [Step 1](./basic_first_welcome_step1_solution_assessment.md) · [Step 2](./basic_first_welcome_step2_feature_description.md) · [Step 3](./basic_first_welcome_step3_development_plan.md) · [Step 4](./basic_first_welcome_step4_implementation_summary.md)

# Step 1: Solution Assessment — A welcome page for old browsers

Cycle: `v3/basic_first_welcome`; Mode: staged. The MVP of the [basic-first epic](../basic_first_checklist.md) (item 9).
Debug mode: enabled — [debug log](./basic_first_welcome_debug_log.md)
Effort study: `railspike-effort` / `v3/basic_first_welcome`; host ledger [basic_first_welcome.md](../effort_ledger/basic_first_welcome.md). Standing P2 enrollment.
Extended estimates: enabled
**Cycle estimate: 0.25**
Storage changes: none, in every option.
Status: Step 1 written 2026-12-26; awaiting approval

## Original Query

> I think done MVP is IE6 seeing a welcome page that doesn't hate it, fail to pass requirements to go into richer site, and see an under construction message.

## Understood Intent

A person opens the site in IE6. They get a plain page that works and treats them kindly. The browser is checked for what the full site needs, and it fails. The page then says that a version for this browser is under construction. Reading and posting in IE6 come later.

## Problem Statement

IE6 gets the full site today, which is unusable there, and nothing tells the visitor why.

## Shared by every option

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

## Recommendation

**Option A.** In IE6 it gives exactly the three things asked for, at any address. Item 8 can later turn the same page into the signal test page.

**Vertical-slice viability:** Yes. IE6 opens any page, lands on the welcome page, reads the message, and can still try the full site. Done means the maintainer sees this in the IE6 VM.

**Checked 2026-12-26:** zenmemes.com answers IE6's browser name over plain HTTP with no move to HTTPS, so IE6 should be able to connect. `/welcome/` is not in use. Nothing here has been tried in IE6 yet.

## Open questions

1. Is it right that IE7 and IE8 get the welcome page too?
2. Is the draft wording right?

## Concepts touched

- New candidate: old-browser welcome (the check and its page).
- Used unchanged: [Browser check](../../concepts/browser_check.md), [feature flags](../../concepts/feature_flags.md), [no-script presentation](../../concepts/no_script_presentation.md).

## Enhancement requests

None. Related item: [PF-20261129-F06](../../feedback/items/PF-20261129-F06.txt), one theme with IE6-level support, stays open.

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*
