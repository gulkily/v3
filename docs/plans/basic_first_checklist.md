# Basic-first checklist

Coordination record for basic-first rendering on v3. Every page first renders at a basic level that works in IE6, text browsers and screen readers. Capable browsers then upgrade to the full site and its themes. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by the maintainer on 2026-11-29. Approver: the maintainer; no delegation.

## Resume here

Next: item 9 `basic_first_welcome`, the MVP since 2026-12-26. Its [Step 1](basic_first_welcome/basic_first_welcome_step1_solution_assessment.md) is approved (2026-12-26); so is Step 2; Step 3 is approved. PR 1 is built; after it is live, check `/welcome/` in IE6, then build Stages 3 to 8. It does not need the IE6 stylesheet check.

After the MVP: item 1 `basic_first_gate` (staged), Step 1, on a new branch from `origin/main`; it waits on the maintainer's IE6 check of the `media="only all"` gate. A Step 1 draft from 2026-11-29 (uncommitted, in another session) recommends IE conditional comments; the 2026-11-30 direction below rules that out, so revise the draft before asking for approval. Item 8 (`basic_first_signal_page`) now frames what the first visit looks like. The epic's Step 1, [`basic_welcome`](./basic_welcome/basic_welcome_step1_solution_assessment.md) (Option B), was approved on 2026-11-29 and is on `main` (brought over by 2026-12-13; `./v3 plans open` lists it as approved, not built). Related since: [PF-20261218-F01](../feedback/items/PF-20261218-F01.txt), a fast first screen for the installed app when no worker runs, which a basic first page would serve. Last session: 2026-11-29. Status reconciled 2026-12-19. Pollyanna review notes added to the items 2026-12-26; read the item's notes before its Step 1 or plan.

## Bar for done

MVP (2026-12-26, the maintainer): "ie6 seeing a welcome page that doesn't hate it, fail to pass requirements to go into richer site, and see an under construction message". The rest of this section is the bar for the whole epic.

Pollyanna's "Basics" (`doc/draft/browsers.txt`): in IE6, every page loads, and a visitor can read, write a new topic and reply. Layout issues and a script error are acceptable if a trained operator can use the site. Modern browsers and all 24 themes look and behave as they do today.

Everything ships behind one site flag, `basic_first`, added in item 1 and off by default.

## Reuse inventory

Read at `50b8821`. Each item re-checks its own part before planning.

- `templates/layout.php` and `templates/standalone_layout.php`: the head, the inline critical CSS (`data-role="critical-css"`) and script loading for every page.
- `public/assets/site.css`: loads through the `media="print"` and `onload` trick, with a `<noscript>` copy.
- `templates/partials/app_header.php` and `templates/partials/theme_menu.php`: the account menu (`<details>`) and the theme popovers.
- `templates/partials/composer.php` and `templates/partials/image_compose_fields.php`: most hidden compose controls.
- Scale on `50b8821`: 165 `hidden` attributes in 70 templates, 399 script uses of `.hidden`, 59 `<details>` elements, 54 stylesheets with about 18,900 lines, 24 themes.
- Pollyanna: hides with inline `display:none`; its light mode lives in `default/template/php/route.php`. Read again at `7a5666d` on 2026-12-24; the "Pollyanna review" notes under the items come from that reading and are suggestions, not decisions ([Pollyanna review](basic_first_pollyanna_review/basic_first_pollyanna_review_one_shot.md)). Nothing in them was tested in IE6. Do not copy light mode's method: it strips tags from finished pages with regular expressions, and Pollyanna's notes list scripts showing through (`doc/bug.txt`) and the mode turning itself off in Netscape 3 (`doc/todo.txt`).
- `/diagnostics/` (Browser check, [v3/tester_diagnostics](tester_diagnostics/tester_diagnostics_one_shot.md), 2026-12-10): already a basic page outside any gate, answered by the front controller from the request alone: unformatted HTML with no stylesheet (since [v3/browser_check_plain](browser_check_plain/browser_check_plain_one_shot.md)), one inline script written for old engines. Item 8's signal page may borrow its checks.
- Abandoned one-shot `v3/ie6_hidden_fallback` (PR #465, branch `ie6-hidden-fallback`): a conditional-comment script. Its test change shows which header checks name shell classes.

## Items

- [ ] **9. `basic_first_welcome`** (staged; estimate 0.55) — the MVP, first in order. The home page only: `/` becomes a plain welcome page for every browser. It checks that things work, shows the result and refreshes the session if needed. IE6 is told that a version for it is under construction. Added 2026-12-26.
  - Why staged: where the check runs, and who sees the page first, need the maintainer's choice.
  - Relation: adds the `basic_first` flag that item 1 planned. It now covers much of item 8 (the signal test page); revisit item 8 after it.
  - Status: Step 1 approved 2026-12-26 (Option B, home page only, same page for every browser). [Step 2](basic_first_welcome/basic_first_welcome_step2_feature_description.md) approved 2026-12-26. [Step 3](basic_first_welcome/basic_first_welcome_step3_development_plan.md) approved 2026-12-26. PR 1 (Stages 1 and 2) is built; next is the maintainer's check of `/welcome/` in IE6, IE7 and IE8, then Stages 3 to 8.
  - Blocker for the IE6 check on zenmemes.com, seen 2026-12-28: the host refuses the browser string `Mozilla/4.0 (compatible; MSIE 6.0; Windows NT 5.1; SV1)` (plain IE6 on XP SP2/SP3) with a 500 over http and a 418 over https, on every path tried, static files included. The same string with `.NET CLR 2.0.50727` added, and IE 5.5, 7 and 8 strings, get a 200. Likely DreamHost's mod_security, as in PF-20261210-B03; not confirmed. Nothing in v3 can fix it.
- MVP line: item 9 alone.

Estimates are whole-cycle projections and are never summed. Mode leans were assessed on 2026-11-29; each is a plan, not authorization, and is settled when the item starts.

- [ ] **1. `basic_first_gate`** (staged; estimate 0.80) — the gate. Check in the IE6 VM that IE6 ignores `media="only all"`; if not, gate `bare.css` with a conditional comment instead. Add `bare.css` (CSS2 only) to every page. Load the full stylesheets behind the gate. A short head check marks capable browsers before paint and starts the scripts. Split the critical CSS the same way. Add the `basic_first` flag. Outcome: with the flag on, IE6 gets the bare layout everywhere and modern browsers see no change.
  - Why staged: the gate's mechanism is unproven in IE6, the fallback needs the maintainer's choice, and the critical CSS split shapes every later item.
  - Pollyanna review:
    - Hazard: `templates/layout.php` loads `site.css` as `media="print"` and an `onload` switches it to `all`. If IE6 runs that `onload`, it loads the full stylesheet past the gate. The theme, font, layer, nav icon and page stylesheets and the inline critical CSS have no gate today.
    - Hazard: the layout loads dozens of deferred scripts. Pollyanna's scripts test for features such as `document.getElementById` before use; one check in the head that starts all scripts does the same job in one place.
    - Reuse: `default/template/css/css1.template` is a small CSS1 base to start `bare.css` from.
  - Status: not started.
- [ ] **2. `basic_first_hidden`** (staged; estimate 0.60) — controls that start hidden stay hidden in the bare layout. Templates mark them in a way `bare.css` can hide; the full stylesheet keeps today's `hidden` behaviour.
  - Why staged: how a bare-layout hide and today's script toggles of `hidden` coexist needs a decision, and it touches 70 templates.
  - Pollyanna review:
    - Hazard: IE6 has no attribute selectors, so `bare.css` cannot match `[hidden]`. Use a class, or inline `display:none` as Pollyanna does.
    - Hazard: IE6 cannot style elements it does not know, such as `<article>` and `<section>`. Templates open about 300 of them, and 10 can start hidden (users pending, SQLite viewer, lobby, offline missing, two panes, docs index). Those need a `<div>` around or in place of them.
  - Status: not started.
- [ ] **3. `basic_first_menus`** (one-shot; estimate 0.50) — the account menu, theme menu and other `<details>` and popovers sit in the page flow in the bare layout. They become dropdowns only in the full layout.
  - Why one-shot: once item 1 sets the pattern, moving the dropdown rules into the full layout is bounded and has one approach.
  - Status: not started.
- [ ] **4. `basic_first_reading`** (one-shot; estimate 0.50) — the board, a thread page, About and the welcome text read well in the bare layout: one column, plain links, no overlap.
  - Why one-shot: a clear outcome on a few named pages, checked with IE6 and modern screenshots.
  - Pollyanna review:
    - Its markup reads well with no stylesheet, because `<br>`, `<hr>`, tables and fieldsets separate the parts. Check each page here with styles off as well as in IE6.
    - The hazard about unknown elements in item 2 applies to layout too: `bare.css` rules must target a `<div>`, not `<article>` or `<section>`.
    - Idea: show the few most important links as form buttons. Pollyanna's `doc/todo.txt` lists old browsers that reach only form controls by keyboard. It proposes this; it was not found built.
  - Status: not started.
- [ ] **5. `basic_first_posting`** (staged; estimate 0.60) — a new topic and a reply work in IE6 with the bare layout, through the existing guest posting path without JavaScript.
  - Why staged: the composer already posts without JavaScript, but IE6's behaviour with it is unknown (form encoding, the unsupported-character check, guest naming), so the approach may need comparing.
  - Pollyanna review:
    - Hazard: IE6 is known to send every named button in a form, not only the one pressed (from general knowledge, untested here). The full composer has a second one, `event_when_fill` (`templates/partials/composer.php`). `submitComposeThreadForAuthoringMode()` checks it first, so Post could return the filled form instead of posting.
    - Pollyanna's "Basics" include voting, which our bar leaves out; Like is hidden without scripts. A reply holding `#like` may cover it. Check first whether such a reply counts from a guest. See open question 4.
  - Status: not started.
- Earlier MVP line, replaced 2026-12-26 by item 9: items 1–5.
- [ ] **8. `basic_first_signal_page`** (staged) — the first visit. A new visitor gets the basic page, which presents itself as a signal test page: it shows plainly that the site can be reached and read. The browser then upgrades right away to an enhanced version, picked by what the site can tell about the client, and the visitor can change that choice easily, in words a non-technical person understands. Added 2026-11-30 from the maintainer's direction (see [signal page direction](basic_first_signal_direction/basic_first_signal_direction_one_shot.md)).
  - Why staged: how the client is judged without browser misfeatures, and how the page reads as a signal test without slowing everyone down, both need the maintainer's choice.
  - Relation: shapes item 1's gate and item 6's switch; can run after item 1.
  - Fresh install: on a new local copy `/` is the Getting started welcome ([fresh install checklist](fresh_install_checklist.md) item 1, 2026-12-09). It is plain markup with nothing hidden, and the signal treatment applies to it like any page; no separate signal page for fresh installs.
  - Pollyanna review: `default/template/html/no_js.template` is a model for tone. It opens with "Great news! You're browsing without JavaScript!" and then gives plain links to write, read and vote.
  - Status: not started.
- [ ] **6. `basic_first_switch`** (one-shot; estimate 0.40; revisit after item 8) — a Basic / Full switch kept in a cookie. From 2026-11-30: this is the "easy to change" half of item 8's smart choice, so it must be obvious to a non-technical visitor, not only a theme-menu entry. Anyone can choose the bare layout, and it appears in the theme menu as the one theme with IE6 support.
  - Why one-shot: a bounded control and cookie, reusing the theme menu.
  - Pollyanna review: `default/template/html/access.template` is this switch: two form buttons, Light and Modern. It outlines the current mode, keeps it in a cookie and needs no scripts. A note in `doc/todo.txt` also offers the choice on the welcome page, as "pretty mode" or "lightweight mode".
  - Status: not started.
- [ ] **7. `basic_first_launch`** (one-shot; estimate 0.30) — turn the flag on for zenmemes.com after a sweep of every theme in modern browsers and the main pages in IE6.
  - Why one-shot: a reversible flag change after a sweep; turning it on in production still waits for the maintainer's go-ahead.
  - Pollyanna review: `doc/draft/browsers.txt` keeps a pass or fail list of features for each browser. Record the sweep the same way.
  - Status: not started.

## Decisions so far

- Option B, a bare base for every page with enhancement gated, over a single welcome page or a server-side light mode: "i would like to have option b, please, which i think means an epic?" (2026-11-29). Recorded in the epic's Step 1, approved 2026-11-29: "approved step 1".
- The quick fix, a conditional-comment script, is abandoned: "it still doesn't look great. let us abandon the quick fix idea" (2026-11-29). PR #465 closed unmerged.
- Server HTML stays the same for every visitor; the upgrade happens in the browser, because identity lives there.
- Mode leans: items 1, 2 and 5 staged; items 3, 4, 6 and 7 one-shot. Assessed at the maintainer's request: "please assess which ones can be one-shot and not and record in checklist" (2026-11-29).

- Replan, 2026-11-30, by voice: "when you first visit the site, you should get the plain theme that has only the very basics... it announces and presents itself as a signal test page to make sure you can access the site and then you immediately upgrade to an enhanced version... it makes an intelligent choice based on what it thinks the client is, and makes it easy to change that choice... easy for a non-technical user to select." Recorded as item 8; item 6 reframed.
- Avoid browser misfeatures, 2026-11-30: "if you look at how Pollyanna handles all this stuff, there's very little, if any, browser specific hackery. We want to avoid that as much as possible." Clarified: compatibility handling for particular browsers is fine (Pollyanna is full of it); what to avoid is depending on a browser's proprietary misfeatures, "like the IE exception comments". So no IE conditional comments.
- MVP redefined, 2026-12-26: "i think done mvp is ie6 seeing a welcome page that doesn't hate it, fail to pass requirements to go into richer site, and see an under construction message". Recorded as item 9. Items 1–8 stay, after it.
- Item 9 covers the home page only, 2026-12-26: "option b, just for the home page for now, thread pages and other pages are a more complex issue". Later the same day: every browser sees the same welcome page, which confirms that things work or shows the problem; the pages also live at `/welcome/` and `/home/`; IE7 and IE8 are included, with separate tests. The page waits for Enter, and a cookie remembers it.

## Open questions

1. ~~Is the MVP line at items 1–5 right, or is reading alone (items 1–4) a first usable release? (MVP line)~~ Answered 2026-12-26: neither; the MVP is the welcome page (item 9).
2. ~~If IE6 does apply `media="only all"`, is a conditional comment around `bare.css` an acceptable fallback gate? (item 1)~~ Answered 2026-11-30: no; avoid browser misfeatures such as conditional comments. If `media="only all"` fails in IE6, item 1 needs another standards-based gate.
3. How does the site judge the client for item 8's smart choice without misfeatures: feature checks in the browser, the user agent, or both? (item 8)
4. Does the bar for done include liking a post, as Pollyanna's "Basics" include voting? (item 5)

## Later, not planned

- Uploading images from a basic browser.
- Testing other old browsers that pollyanna supports, such as Netscape 4 and Mosaic.
