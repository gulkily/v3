# Loading label

Purpose: Show that a tap landed and a page is on its way, with Pollyanna's "Meditate…" label.
Scenario: Ilya taps a thread title. "Meditate…" appears in the top left corner at once and stays while the server works. The thread arrives with "Meditate…" already in its first paint. When it has loaded, the label turns to "Ready.", dims (90% at 0.5 s, 70% at 2 s, 60% at 3 s, 50% at 4 s) and goes at 5 s.
Flag: Meditate while loading (`FORUM_LOADING_INDICATOR_ENABLED`), off by default. A cached page whose `data-loading-indicator-state` disagrees with the flag is rendered again; published Docs pages follow at the next docs publication.
Rules: only a click or form that loads another page in this tab shows it (`ForumRequest.leavesPage`, see [background request](background_request.md)), so new tabs, `download` links, same-page links and clicks a script handles show nothing. Scripts that send a form themselves and then load another page call `window.forumLoadingIndicator.show()` when the send starts and `hide()` if it fails: the composer (new thread and reply, signed or anonymous, but not a reply queued for later or kept offline) and the private message form when it ends on its success page. It clears when Back restores the page and after 20 s, since a download or a stopped load never leaves. It never shows in the [beside pane](open_beside.md). It is a `div`, not a paragraph, because themes restyle every paragraph. Screen readers hear a tap's "Meditate…" only.
Colors: `--loading-bg`, `--loading-ink`, `--loading-ready-bg` and `--loading-ready-ink`. The defaults in `site.css` are bright yellow and light green; the Windows themes use the tooltip yellow `#ffffe1`. A new theme sets them only if the defaults get lost in it.
Sources: [script](../../public/assets/loading_indicator.js), [first label](../../templates/layout.php), [styles](../../public/assets/site.css), [board switch](../../public/assets/board_view_switch.js), [composer](../../public/assets/browser_signing.js), [private message form](../../public/assets/private_message_compose.js).
Verification: [layout test](../../tests/LoadingIndicatorLayoutTest.php), [browser test](../../tests/browser/loading_indicator.mjs), [private message form test](../../tests/browser/private_message_compose.cjs).

*— Claude · 2026-12-26 UTC · Model: claude-opus-5-6*

*— Claude · 2026-12-27 UTC · Model: claude-opus-5-5 (configured; serving model unverified): form sends.*
