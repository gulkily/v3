# Local message delivery

Name: Local message delivery
Purpose: A message written in a connected local copy reaches the person on the source, and is never lost or silently left behind when the source can't be reached.
Scenario: In a copy that has been connected (Connect on `/local/`, which leaves `local_connection.json`), Send works like this:
1. The composer asks the source, through the relay, for your keys and the recipient's. After 10 s it uses this copy's keys and marks the message to re-encrypt.
2. It saves the message here with a waiting delivery record, in one transaction, so it appears at once.
3. It sends the message to the source with the same message ID: **Sending to …**.
4. When the source accepts it, the record becomes sent and the message takes the source's time. On failure it shows **Not sent yet · Send now**, with a closed Details disclosure.

Send now, Connect and Pull send waiting messages. One marked to re-encrypt is decrypted with your key, or the key set aside when Connect replaced it (`forum_pki_previous_*`), and encrypted for the source's current keys first. A message no key in this browser opens is kept here with the reason (**Kept here only · Send now**) instead of blocking; Send now from a browser that holds its key sends it. Any other failure stops sending the rest but never the pull, and the final status names it, with Details. Messages written here before records existed are listed once on `/local/`, with **Send it/them** or **Leave it/them here**.
Boundary: Only on a loopback `./v3 start` request, and only for the key in the connection note; a never-connected copy keeps messages locally as before. The browser signs every sign-in and does all encryption; the relay carries signatures and ciphertext. The record, not the browser, decides "waiting", and only the source's answer for the same ID, sender and recipient clears it. A repeated ID returns the stored message on the source, so no retry, reload or Pull makes a second copy. An envelope encrypted with this copy's keys is never sent. A waiting message is not retried automatically on page load. Read state is not sent back.
Sources: [records](../../src/ForumRewrite/Messaging/LocalMessageDeliveryStore.php), [connection note](../../src/ForumRewrite/Support/LocalConnection.php), [sending](../../src/ForumRewrite/Support/LocalMessageSend.php), [relay actions](../../src/ForumRewrite/Http/LocalDevelopmentRemoteController.php), [browser side](../../public/assets/local_relay.js), [composer](../../public/assets/private_message_compose.js), [conversation](../../public/assets/private_message_conversation.js), [catch-up](../../public/assets/local_message_pull.js), [record checks](../../tests/LocalMessageDeliveryTest.php), [send checks](../../tests/LocalMessageSendTest.php), [two-instance check](../../tests/browser/local_message_send.mjs), [messages pull](local_development_import.md), [key handoff](key_handoff.md).

*— Claude · 2026-11-28 UTC · Model: Claude Opus 5.5*

*— Revised by Claude · 2026-11-29 UTC (old keys) · Model: Claude Opus 5.5*
