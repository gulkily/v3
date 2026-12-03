# Sign-in state: problem definition (before Step 1)

Evidence for `v3/sign_in_readout` and the proposed `v3/sign_in_state` epic. Written 2026-12-03 UTC from the code at `3564eaf0` and from zenmemes.com fetched signed out. Nothing here was checked inside a signed-in browser.

## What was reported

1. Sessions drop, and permissions go with them.
2. A page says "Approval: Approved" while the member's own posts on it say Pending.
3. After a reload the Pending pills are gone.
4. Earlier fixes have not made this solid.

## Six places that answer "who is this, and are they approved?"

| # | Where | What it holds | Scope |
| --- | --- | --- | --- |
| 1 | Browser storage (`forum_pki_*`) | The key | One per scheme and host |
| 2 | Session cookie and `viewer_sessions.sqlite3` | Which key is signed in | One per scheme and host; 400 days |
| 3 | `identity_hint` cookie | A name, unproven | Read by `resolveViewerProfileFromIdentityHint()` when no session answers |
| 4 | Browser memory (`forum_pki_approved_fingerprint`) | "This key was approved last time I asked" | Decides member navigation before paint |
| 5 | `profiles.is_approved` | Approval of one key | The only real answer, and it is per key |
| 6 | Saved page copies (`nav_cached_copy.js`, the offline helper) | A page drawn for an earlier state | Cleared when the key changes, not when the session does |

Each was added for a good reason. Nothing makes them agree, and nothing shows which one is wrong when they differ.

## Findings

**F1. The Pending pills are a plain display bug. Confirmed.** A key's page (`/profiles/<key>`) builds its Threads and Posts lists with `AuthoredContentRepository::visibleIdentityPage()`. That query reads `posts` alone. The rows carry no approval and no username, so `TemplateRenderer::renderAuthorHtml()` shows Pending for every row. Signed out, `/profiles/openpgp-e3c8f08c…` returns "Approval: Approved" and 21 Pending pills on every fetch. `/user/ilyag` joins `profiles` and shows none. Sessions play no part.

**F2. The reload effect is not explained.** The pills stayed on every fetch from here. Open question: is the address the same before and after the reload?

**F3. The site answers on four addresses with no redirect. Confirmed.** `http://` and `https://`, each with and without `www`, all return 200. Each has its own key storage and its own session cookie. A link that lands on another address meets a browser with no key and no session. HTTP was a deliberate choice; `www` has no recorded decision.

**F4. `ilyag` has 87 keys on zenmemes.com. Confirmed** (counted on `/user/ilyag`). Approval is per key, and each post shows the status of the key that signed it. Every new key starts unapproved. Sources of new keys: iPhone storage cleared after seven days, another address (F3), another browser or an in-app browser, and Continue on Account.

**F5. Key bootstrap is strict.** It runs once per session and needs HTTPS and a matching browser description. Otherwise the new key stays pending, which reads as "I lost my permissions".

**F6. The name hint picks one key for a username.** With many keys per name, a page drawn from the hint can describe a different key from the one in the browser. Not yet observed.

**F7. Browser memory (4) can disagree with the server (5)** for up to 30 minutes in either direction. Not yet observed.

**F8. Production sends two `Cache-Control` headers on pages:** the app's `private, no-cache` and a second `max-age=600` with `Expires`. The second is not in the repository's `public/.htaccess`. Its source and effect are unknown.

**F9. There is no instrument.** No page shows the six answers side by side at the moment something looks wrong. `PF-20261104-F22` (optional sign-in debug display) asks for one and is untriaged.

## The problem

A member's sign-in state lives in six places that may disagree. Nothing shows which one is wrong. One person collects many keys, each approved separately, so approval seems to come and go.

## Why earlier fixes did not hold

`app_sessions`, `session_member_gates`, `session_key_bootstrap` and `browser_keychain` each repaired one place. None reduced the number of places or made a disagreement visible, so each new symptom needed a new investigation.

## Evidence still needed

- F2: the address before and after the reload.
- F3, F4: which address and which browser each recent key was made in.
- F8: the server's own `.htaccess`.
- One capture of all six answers at the moment a session "drops".

*— Claude · 2026-12-03 UTC · Model: claude-fable-5-2*
