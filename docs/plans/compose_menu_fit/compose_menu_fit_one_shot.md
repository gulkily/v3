# Compose menu fits the phone screen

Cycle: compose_menu_fit; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: disabled
Status: planned; next permitted action: implement

Original request (2026-12-11, maintainer, iPhone screen recording of New post on http://zenmemes.com, Firefox): the `…` menu runs past the compose card and under the tab bar (Discard draft hidden); opening Attach audio's ▶ (i) reason pushes Save to Outbox and Discard draft off screen, and opening or closing it makes the page jump; Attach audio's (i) sits on its own row with a disclosure triangle. "attach audio should look just like image … yes, we want to fix all these."

Authorization: the message above, read as bounded one-shot execution to an open PR. Excludes: making attachments work over plain http (a JavaScript SHA-256 fallback for `crypto.subtle`), which was offered separately and not authorized here.

Outcome and work type: application. Boundary: `public/assets/compose.css`, `public/assets/compose_disclosure.js`, `tests/browser/compose_disclosure.mjs`, this record and its index line.

Storage changes: none.

Approach and risks:
- Audio's reason uses the same overlay styling as image's: the (i) lies over the disabled item, a tap on the item or badge opens the reason below it. Generalize the existing `.image-upload-why` rules to both.
- `placeMenu` (compose_disclosure.js) keeps opening upward, or downward when there is no room above, but now measures against the visible screen minus fixed bottom bars (the app tab bar, a fixed status bar). When the menu fits neither way it becomes a sheet (`position: fixed`) pinned above the tab bar, so it no longer grows the document. The scroll jump came from that growth: the open reason made the page taller, the reader scrolled to it, and closing it shrank the page under them. Once a sheet, it stays one until closed; reasons opening inside it grow it upward. Taller than the screen, it scrolls inside.
- Risk: a transformed ancestor (a theme or float mode) would pin a fixed sheet to that ancestor. Mitigation: after placing, check the sheet is on screen and otherwise fall back to opening downward.
- Risk: the tab bar slides away while scrolling (tab_bar_scroll.js), so its current rectangle is unreliable. Mitigation: keep its full height clear whenever it is fixed and displayed.
- The phone reply panel (`.reply-panel-active`) has its own menu sizing and stays untouched.

Reuse decisions: extends the existing `placeMenu` and `compose-action-menu--below` mechanism (compose_disclosure.js) rather than adding a new popover; reuses `.image-upload-why` styling for audio; markup in templates/partials/composer.php and audio_upload.js unchanged. Related done item: PF-20261111-B01 (menu cut off near the viewport top), whose downward opening this keeps.

Completion conditions: on a 320×568 and a 390×664 phone over http, New post's menu is fully on screen above the tab bar, with every item reachable; opening and closing Attach audio's reason doesn't change the page height; audio's (i) matches image's; desktop and thread reply menus keep their current placement; Gloss and the default theme both checked.

Concepts touched: compose action menu (changed placement); no inventory changes.

Verification and recovery plan: Playwright replay of the recording (iPhone SE, http on a non-localhost address so `isSecureContext` is false); placement matrix over iPhone SE, iPhone 14 and 1280px desktop × New post and thread reply × default and Gloss; extended `tests/browser/compose_disclosure.mjs`; related browser tests compose_layout_stability, audio_upload_check, image_upload_eligibility; smoke set. Not replayable here: iOS Firefox itself.

Starting revisions and branch: main 3ea878def; branch fix/compose-menu-attach-reasons
Planning commit: pending

*Claude Opus 5.5, 2026-12-12 UTC*
