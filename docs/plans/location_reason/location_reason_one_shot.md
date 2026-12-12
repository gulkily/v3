# Add location says why it's unavailable

Cycle: location_reason; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Predecessor: [compose_menu_fit](../compose_menu_fit/compose_menu_fit_one_shot.md) (PR #645, merged)
Debug mode: disabled
Status: implemented, PR open; next permitted action: maintainer review

Original request (2026-12-11, maintainer, after PR #645): "Location also has a similar issue, only there's no I button."

Authorization: the message above, read as a bounded one-shot follow-up to an open PR, in the conversation where #645's fixes were authorized ("we want to fix all these").

Outcome and work type: application. Boundary: `templates/partials/composer.php`, `public/assets/post_location_compose.js`, `public/assets/compose.css`, `tests/browser/post_location_compose.mjs`, this record and its index line.

Storage changes: none.

Problem: over http, Add location looks available. Browsers keep `navigator.geolocation` on insecure pages but refuse it, so a tap closes the menu, shows "Finding your location…", then "Location needs a secure (https) page." under the body. The only other reason it gives (no JavaScript, no geolocation) is a hover `title`, which a phone never shows.

Approach: give Add location the same (i) reason as Attach image and Attach audio. Add a `post-location-why` details after the item (the no-JavaScript reason as its text), styled by the shared reason rules. post_location_compose.js keeps the item disabled and shows the reason when the page isn't secure or the browser has no geolocation, and hides the reason when the item works. Copy follows image/audio: "Adding a location needs the https:// address of this site." Drop the `title`.

Reuse decisions: the `:is(.image-upload-why, .audio-upload-why)` rules in compose.css (from #645) gain `.post-location-why`; markup copies the image/audio reason pattern in composer.php. The tap-time failure message stays as the fallback.

Completion conditions: over http on a phone, Add location shows a disabled item with an (i) matching image's and audio's, and a tap opens "Adding a location needs the https:// address of this site." On https/localhost the reason is hidden and Add location works as before.

Concepts touched: post location (compose entry, unchanged behaviour on secure pages).

Verification and recovery plan: extend tests/browser/post_location_compose.mjs with an insecure-page case; Playwright replay over http (non-localhost) and localhost on iPhone SE; compose_disclosure.mjs, compose_layout_stability.mjs; smoke set.

Starting revisions and branch: main 546bd7095; branch fix/location-reason
Planning commit: 51401c66c

Dated execution history:
- 2026-12-12: Implemented as planned. The no-geolocation case also moved from a hover `title` into the (i) reason ("This browser can’t share its location.").

Outcome: over http, Add location is disabled with an (i) matching Attach image's and Attach audio's, and its reason reads "Adding a location needs the https:// address of this site." On secure pages the reason is hidden and Add location works as before. Not checked on real iOS Firefox.

Verification:
- `node tests/browser/post_location_compose.mjs`: ok (new http case: item disabled, reason opens with the https text; secure case: reason hidden).
- Playwright on the real New post page, iPhone SE, Gloss: over http (192.0.2.2) the reason opens from a tap on the item inside the sheet, with page height unchanged (568 of 568); on localhost the reason is hidden and the item is enabled.
- `compose_disclosure.mjs`: ok. `compose_layout_stability.mjs`: PASS. `./v3 test PostLocationTest`: 5 of 5. `./v3 test` smoke set: 521 of 521.

Final review: diff limited to the recorded files; reuses the shared reason rules and markup pattern.

Commit/merge/publication status: implementation commit pending at writing; pushed to fix/location-reason with a PR; not merged or deployed.

*Claude Opus 5.5, 2026-12-12 UTC*
