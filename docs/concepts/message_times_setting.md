# Message times setting

Scenario: With `FORUM_PRIVATE_MESSAGE_TIMES_ENABLED` on ("Message times", on by default), a reader opens a conversation and sees no times. They tap a message and its time of day shows; they tap two more and all three show; a second tap on one hides only that one. They tap the clock button in the header: every message shows its time and the button is drawn pressed. A second tap on the clock returns to times on tap. In Preferences they set Message times to Off: the conversation shows no times, a tap does nothing, and the clock button is gone.
Sources: [pre-paint script](../../templates/layout.php) (`data-message-times` on the root element), [storage key](../../src/ForumRewrite/BrowserRuntimeProfile.php) (`messageTimesStorageKey`), [message](../../templates/partials/private_message_item.php) (the one `<time>`), [time format](../../public/assets/message_time.js) (`clock`), [tap and clock](../../public/assets/private_message_conversation.js) (`bindMessageTimes`), [styles](../../public/assets/private_message_conversation.css), [header](../../templates/pages/private_message_conversation.php), [Preferences row](../../templates/pages/preferences.php) and [its script](../../public/assets/preferences.js), [flag](../../src/ForumRewrite/Support/FeatureFlags/FeatureFlagRegistry.php).
Verification: `tests/browser/private_message_redesign.mjs`; `tests/PreferencesPageTest.php`; `tests/PrivateMessagePageControllerTest.php`.

One setting, three values, saved in the browser only:

- **On tap** (default; no saved value): no time is drawn until a message is tapped. Each tapped message keeps its time until it is tapped again. Tapped messages are remembered for the page view only.
- **On** (`on`): every message draws its time.
- **Off** (`off`): nothing is drawn, a tap does nothing, and the clock button is hidden.

Two controls write the value: the clock button (On and On tap) and the Preferences row (all three). Each follows a change made by the other, also across tabs, through the `storage` event.

The time is the time of day in the reader's local format; the day is on the day divider. The full date and time are always in the element's `title` and `aria-label`, so a screen reader reads the time in every value.

A tap does not count on a link, a button or Details, or when text is selected. In On tap a message takes keyboard focus, and Enter or Space toggles its time.

The root attribute is set before paint, and CSS draws the times and the clock from it, so a reload shows the final state at once. With the flag off there is no attribute, button, row or tap, and the conversation is as it was before.
