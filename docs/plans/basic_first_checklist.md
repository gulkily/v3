# Basic-first checklist

Coordination record for basic-first rendering on v3. Every page first renders at a basic level that works in IE6, text browsers and screen readers. Capable browsers then upgrade to the full site and its themes. It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by the maintainer on 2026-11-29. Approver: the maintainer; no delegation.

## Resume here

Next: item 1 `basic_first_gate` (staged), Step 1, on a new branch from `origin/main`; it waits on the maintainer's IE6 check of the `media="only all"` gate. A Step 1 draft from 2026-11-29 (uncommitted, in another session) recommends IE conditional comments; the 2026-11-30 direction below rules that out, so revise the draft before asking for approval. Item 8 (`basic_first_signal_page`) now frames what the first visit looks like. The epic's Step 1, [`basic_welcome`](./basic_welcome/basic_welcome_step1_solution_assessment.md) (Option B), was approved on 2026-11-29 and is on `main` (brought over by 2026-12-13; `./v3 plans open` lists it as approved, not built). Related since: [PF-20261218-F01](../feedback/items/PF-20261218-F01.txt), a fast first screen for the installed app when no worker runs, which a basic first page would serve. Last session: 2026-11-29. Status reconciled 2026-12-19.

## Bar for done

Pollyanna's "Basics" (`doc/draft/browsers.txt`): in IE6, every page loads, and a visitor can read, write a new topic and reply. Layout issues and a script error are acceptable if a trained operator can use the site. Modern browsers and all 24 themes look and behave as they do today.

Everything ships behind one site flag, `basic_first`, added in item 1 and off by default.

## Reuse inventory

Read at `50b8821`. Each item re-checks its own part before planning.

- `templates/layout.php` and `templates/standalone_layout.php`: the head, the inline critical CSS (`data-role="critical-css"`) and script loading for every page.
- `public/assets/site.css`: loads through the `media="print"` and `onload` trick, with a `<noscript>` copy.
- `templates/partials/app_header.php` and `templates/partials/theme_menu.php`: the account menu (`<details>`) and the theme popovers.
- `templates/partials/composer.php` and `templates/partials/image_compose_fields.php`: most hidden compose controls.
- Scale on `50b8821`: 165 `hidden` attributes in 70 templates, 399 script uses of `.hidden`, 59 `<details>` elements, 54 stylesheets with about 18,900 lines, 24 themes.
- Pollyanna: hides with inline `display:none`; its light mode lives in `default/template/php/route.php`.
- `/diagnostics/` (Browser check, [v3/tester_diagnostics](tester_diagnostics/tester_diagnostics_one_shot.md), 2026-12-10): already a basic page outside any gate, answered by the front controller from the request alone: unformatted HTML with no stylesheet (since [v3/browser_check_plain](browser_check_plain/browser_check_plain_one_shot.md)), one inline script written for old engines. Item 8's signal page may borrow its checks.
- Abandoned one-shot `v3/ie6_hidden_fallback` (PR #465, branch `ie6-hidden-fallback`): a conditional-comment script. Its test change shows which header checks name shell classes.

## Items

Estimates are whole-cycle projections and are never summed. Mode leans were assessed on 2026-11-29; each is a plan, not authorization, and is settled when the item starts.

- [ ] **1. `basic_first_gate`** (staged; estimate 0.80) — the gate. Check in the IE6 VM that IE6 ignores `media="only all"`; if not, gate `bare.css` with a conditional comment instead. Add `bare.css` (CSS2 only) to every page. Load the full stylesheets behind the gate. A short head check marks capable browsers before paint and starts the scripts. Split the critical CSS the same way. Add the `basic_first` flag. Outcome: with the flag on, IE6 gets the bare layout everywhere and modern browsers see no change.
  - Why staged: the gate's mechanism is unproven in IE6, the fallback needs the maintainer's choice, and the critical CSS split shapes every later item.
  - Status: not started.
- [ ] **2. `basic_first_hidden`** (staged; estimate 0.60) — controls that start hidden stay hidden in the bare layout. Templates mark them in a way `bare.css` can hide; the full stylesheet keeps today's `hidden` behaviour.
  - Why staged: how a bare-layout hide and today's script toggles of `hidden` coexist needs a decision, and it touches 70 templates.
  - Status: not started.
- [ ] **3. `basic_first_menus`** (one-shot; estimate 0.50) — the account menu, theme menu and other `<details>` and popovers sit in the page flow in the bare layout. They become dropdowns only in the full layout.
  - Why one-shot: once item 1 sets the pattern, moving the dropdown rules into the full layout is bounded and has one approach.
  - Status: not started.
- [ ] **4. `basic_first_reading`** (one-shot; estimate 0.50) — the board, a thread page, About and the welcome text read well in the bare layout: one column, plain links, no overlap.
  - Why one-shot: a clear outcome on a few named pages, checked with IE6 and modern screenshots.
  - Status: not started.
- [ ] **5. `basic_first_posting`** (staged; estimate 0.60) — a new topic and a reply work in IE6 with the bare layout, through the existing guest posting path without JavaScript.
  - Why staged: the composer already posts without JavaScript, but IE6's behaviour with it is unknown (form encoding, the unsupported-character check, guest naming), so the approach may need comparing.
  - Status: not started.
- MVP line: items 1–5 (proposed; see open question 1).
- [ ] **8. `basic_first_signal_page`** (staged) — the first visit. A new visitor gets the basic page, which presents itself as a signal test page: it shows plainly that the site can be reached and read. The browser then upgrades right away to an enhanced version, picked by what the site can tell about the client, and the visitor can change that choice easily, in words a non-technical person understands. Added 2026-11-30 from the maintainer's direction (see [signal page direction](basic_first_signal_direction/basic_first_signal_direction_one_shot.md)).
  - Why staged: how the client is judged without browser misfeatures, and how the page reads as a signal test without slowing everyone down, both need the maintainer's choice.
  - Relation: shapes item 1's gate and item 6's switch; can run after item 1.
  - Fresh install: on a new local copy `/` is the Getting started welcome ([fresh install checklist](fresh_install_checklist.md) item 1, 2026-12-09). It is plain markup with nothing hidden, and the signal treatment applies to it like any page; no separate signal page for fresh installs.
  - Status: not started.
- [ ] **6. `basic_first_switch`** (one-shot; estimate 0.40; revisit after item 8) — a Basic / Full switch kept in a cookie. From 2026-11-30: this is the "easy to change" half of item 8's smart choice, so it must be obvious to a non-technical visitor, not only a theme-menu entry. Anyone can choose the bare layout, and it appears in the theme menu as the one theme with IE6 support.
  - Why one-shot: a bounded control and cookie, reusing the theme menu.
  - Status: not started.
- [ ] **7. `basic_first_launch`** (one-shot; estimate 0.30) — turn the flag on for zenmemes.com after a sweep of every theme in modern browsers and the main pages in IE6.
  - Why one-shot: a reversible flag change after a sweep; turning it on in production still waits for the maintainer's go-ahead.
  - Status: not started.

## Decisions so far

- Option B, a bare base for every page with enhancement gated, over a single welcome page or a server-side light mode: "i would like to have option b, please, which i think means an epic?" (2026-11-29). Recorded in the epic's Step 1, approved 2026-11-29: "approved step 1".
- The quick fix, a conditional-comment script, is abandoned: "it still doesn't look great. let us abandon the quick fix idea" (2026-11-29). PR #465 closed unmerged.
- Server HTML stays the same for every visitor; the upgrade happens in the browser, because identity lives there.
- Mode leans: items 1, 2 and 5 staged; items 3, 4, 6 and 7 one-shot. Assessed at the maintainer's request: "please assess which ones can be one-shot and not and record in checklist" (2026-11-29).

- Replan, 2026-11-30, by voice: "when you first visit the site, you should get the plain theme that has only the very basics... it announces and presents itself as a signal test page to make sure you can access the site and then you immediately upgrade to an enhanced version... it makes an intelligent choice based on what it thinks the client is, and makes it easy to change that choice... easy for a non-technical user to select." Recorded as item 8; item 6 reframed.
- Avoid browser misfeatures, 2026-11-30: "if you look at how Pollyanna handles all this stuff, there's very little, if any, browser specific hackery. We want to avoid that as much as possible." Clarified: compatibility handling for particular browsers is fine (Pollyanna is full of it); what to avoid is depending on a browser's proprietary misfeatures, "like the IE exception comments". So no IE conditional comments.

## Open questions

1. Is the MVP line at items 1–5 right, or is reading alone (items 1–4) a first usable release? (MVP line)
2. ~~If IE6 does apply `media="only all"`, is a conditional comment around `bare.css` an acceptable fallback gate? (item 1)~~ Answered 2026-11-30: no; avoid browser misfeatures such as conditional comments. If `media="only all"` fails in IE6, item 1 needs another standards-based gate.
3. How does the site judge the client for item 8's smart choice without misfeatures: feature checks in the browser, the user agent, or both? (item 8)

## Later, not planned

- Uploading images from a basic browser.
- Testing other old browsers that pollyanna supports, such as Netscape 4 and Mosaic.
