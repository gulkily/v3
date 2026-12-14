> **Feature plan:** [Step 1](./basic_welcome_step1_solution_assessment.md) · [Step 2](./basic_welcome_step2_feature_description.md) · [Step 3](./basic_welcome_step3_development_plan.md) · [Step 4](./basic_welcome_step4_implementation_summary.md)

Status: Step 1 approved 2026-11-29 (commit "basic_welcome Step 1 approved"); not built.

Cycle: `v3/basic_welcome`. New cycle. Follows the abandoned one-shot `v3/ie6_hidden_fallback` (PR #465, closed unmerged; record on branch `ie6-hidden-fallback`).

Debug mode: enabled ([debug log](./basic_welcome_debug_log.md))

Effort study: `railspike-effort` / `v3/basic_welcome`; host ledger [basic_welcome.md](../effort_ledger/basic_welcome.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.65 (original, recommended combination). Revised: 1.20 for Option B, the maintainer's choice; split into an epic below.

## Original Query

We have a serious accessibility/compatibility issue in IE6, see screenshot. Can you please look for any solution idea on pollyanna?

[After a quick fix was tried and abandoned:] It still doesn't look great. Let us abandon the quick fix idea, and look into a new thread topic we started with pollyanna screenshots and our thoughts on it.

Ok, hear me out. What if the user without any session first automatically sees the "bare minimum" theme, which then gets opt-in upgraded to appropriate level of enhancement?

It's a sort of welcome page that aims to be accessible to as many as possible.

Yes, please start Step 1.

(Sent with an IE6 screenshot of zenmemes.com/compose/thread. The ZenMemes thread "ie6 support ideas" holds two pollyanna screenshots of help.html, in IE6 and in Chrome, and these posts: "note that the support is far from perfect, there are layout issues, and there's a javascript error, but the site is serviceable by a trained operator." and "my humble proposal is that we have one theme that has this level of support (or better) and then all the other themes can do whatever.")

## Understood Intent

In IE6, v3 pages are unusable. Every element marked `hidden` shows, and the account menu covers the nav. Pollyanna's pages stay plain but usable there, because their markup reads well before any styling.

The goal is one front door built to that standard. A visitor without a session first gets a basic welcome page. It works in IE6, text browsers, screen readers and slow connections. From there, the visitor moves up to the level their browser supports, by their own choice. Other themes keep full freedom.

Identity lives in the browser, so the server cannot tell whether a visitor has a session. Server HTML stays the same for everyone.

## Problem

A visitor whose browser cannot run the modern site gets a broken page, with no plain way in.

## Option A — Basic welcome page at "/"

**Estimate: 0.45**
Driver: a new page with its own small stylesheet, and moving "/" off the board. Uncertainty: how many links on the page must also work in a basic browser.

"/" becomes a welcome page written in plain HTML with a small CSS2 stylesheet. The board stays at /threads/, where the nav already points. A short check in `<head>` runs only in capable browsers. A capable browser with a saved key or a "full site" choice goes on to /threads/ before paint. A capable browser without a session sees the welcome page and a "Continue to the full site" button. An old browser fails the check and stays on the welcome page.

- Pro: one page to build and keep basic; other pages and themes do not change.
- Pro: the upgrade is the visitor's choice, as asked, and returning members skip the page.
- Con: links from the page into the full site still break in IE6. The page can only describe the site and point to text routes such as /llms.txt.
- Con: links and bookmarks to "/" now show the welcome page to new visitors instead of the board.

## Option B — Bare base for every page, enhancement gated

**Estimate: 1.20**
Driver: separating every rule in `site.css` and the critical CSS into a bare part and an enhanced part, and replacing `hidden` across the templates. Uncertainty: the size of that split; the estimate is above 1.0, so it would need splitting.

Every page ships bare HTML and `bare.css`. The full stylesheet loads with `media="only all"`, which old IE does not apply. Scripts run only after a feature test passes. The first page a visitor sees is therefore already the welcome level, on any address.

- Pro: every page works at the basic level, including links shared from elsewhere.
- Con: a wide change to every template and stylesheet, with regression risk in every theme.
- Con: it leaves no single welcome page, which is what was asked.

## Option C — Server-side basic mode, as in pollyanna

**Estimate: 0.70**
Driver: a server output filter and a mode switch stored in a cookie or `?basic=1`. Uncertainty: how much the filter must remove before pages read well.

Like pollyanna's light mode in `route.php`, the server strips scripts, stylesheets and hidden elements from pages in basic mode. It serves one small stylesheet instead. A cookie or link turns the mode on or off.

- Pro: every page becomes readable in basic mode, with one mechanism.
- Con: an old browser lands on a broken page first and must find the switch.
- Con: pages differ by cookie, which breaks the rule that server HTML stays the same for everyone.

## Recommendation

Option A, extended with a small part of Option C: basic, read-only versions of the board and a thread page, linked from the welcome page. A basic browser can then read the site, not only learn about it. These pages are separate addresses, so server HTML stays the same for everyone. Posting from a basic browser waits for a later cycle.

**Estimate (recommended combination): 0.65**

**Vertical-slice viability:** Yes. Entry is any visitor opening "/". In IE6, they see the welcome page and can read the board and a thread. In a modern browser without a session, they see the welcome page and continue with one button. A member with a saved key goes to /threads/ before paint. Recovery: turning off a feature flag returns "/" to the board.

## Revised direction (2026-11-29)

The maintainer chose Option B: "i would like to have option b, please, which i think means an epic?"

Option B is above 1.0, so it becomes an epic. The [basic-first checklist](../basic_first_checklist.md) lists its cycles, like `pledges_checklist.md` does. Each item is its own staged cycle. This assessment stays the epic's Step 1. Approving it approves Option B and the split, not any implementation.

Measured on `50b8821`: 165 `hidden` attributes in 70 templates, 399 script uses of `.hidden`, 59 `<details>` elements, 54 stylesheets with about 18,900 lines, and 24 themes.

The first cycle starts with the biggest risk: checking in the IE6 VM that IE6 ignores a stylesheet marked `media="only all"`. If it does not, the gate falls back to an IE conditional comment around `bare.css`.

## Concepts touched

- New candidate: basic welcome page (the "/" front door and its basic reading pages).
- Used unchanged: [page theme](../../concepts/page_theme.md), [navigation slots](../../concepts/navigation_slots.md).
- Possibly changed: [theme script](../../concepts/theme_script.md), if the full-site choice lives with the theme choice.

## Enhancement requests

- Abandoned quick fix: the IE6 fallback script (PR #465) is closed; its record marks it abandoned. Not reused here.

*— Claude · 2026-11-29 UTC · Model: claude-opus-5-5*

*Revised direction — Claude · 2026-11-29 UTC · Model: claude-opus-5-5*
