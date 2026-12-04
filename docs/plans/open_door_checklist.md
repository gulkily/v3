# Open Door checklist

Coordination record for Open Door: places ("doors") listed on a v3 instance where people can ask for help, borrowing the useful parts of an embassy without its words (no embassy, consul, attaché or visa in the product). It is not a Railspike artifact and approves no implementation. Each item is its own Railspike cycle. Requested by Ilya on 2026-11-30. Approver: Ilya.

"Door" and "embassy" mean the same thing in these notes for now; Ilya finds "door" a little confusing, so the product name is still open.

Mockups: [Open Door Mockups](https://claude.ai/artifact/BeLmaVc4YeDGtb6S2Abjxt) (Help list, one request, Ask something, Inspect). They use the names Help, Mailbox, Events and Guestbook.

## Resume here

Next: item 1 `open_door_record` (staged), Step 1; waiting on Ilya to start it. No branch yet; cut from `main`. Last session: 2026-11-30 (decisions taken by voice, recorded below).

## Reuse inventory

Read at `3b24109`. Each item re-checks its own part before planning.

- [Reaction record](../concepts/reaction_record.md) and [tagset](../concepts/tagset.md): signed tags on threads and posts; a `help` thread tag and its states can start here.
- [Work claim](../concepts/work_claim.md): `claim:` lines in signed replies, shown on the item; the model for claiming a help request.
- [Operator grant](../concepts/operator_grant.md): a signed record that gives another key a role; the model for granting the helper tag.
- [Private message history](../concepts/private_message_history.md), [private key access](../concepts/private_key_access.md) and `src/ForumRewrite/Messaging/`: end-to-end encrypted messages between usernames; the channel for handing over a door key and for private contact with a door.
- [Public key publication](../concepts/public_key_publication.md): how a key's public half reaches the server; a door key publishes the same way.
- [Staged submission](../concepts/staged_submission.md): holds signed posts until fixed; a possible shape for doors awaiting approval.
- [Feature flags](../concepts/feature_flags.md): the whole feature ships behind one flag, off by default.
- [Guestbook](../concepts/guestbook.md): already a thread shown as a book; the mockups' Guestbook tab.
- No user-level tags exist yet; the helper tag is new.

## Items

- [ ] **1. `open_door_record`** (staged) — a door: its own key pair, generated in the browser, with only the public half on the server; a signed public record whose fields are all optional (see "Record fields to sort"); an approximate public location (town, county or nearest landmark), never the exact one; admin approval by default, which an operator can turn off; listing visibility per door (public, members only, unlisted).
  - Status: not started
- [ ] **2. `helper_grant`** (one-shot) — a site-wide `helper` tag on users, granted or removed by an operator or an existing helper, as a signed record shown on the profile.
  - Status: not started
- [ ] **3. `help_request`** (staged) — a help request is an ordinary signed thread tagged `help` plus a visibility line (for example "helpers only"). Covers scenario 1 (public, instance-wide) and scenario 2 (public, aimed at one door). Helpers claim requests the way backlog items are claimed. A helper who wants to stay anonymous answers from another key and username; no extra feature.
  - Status: not started
- MVP line: items 1–3.
- [ ] **4. `door_packet`** (staged) — attach an encrypted packet to a public help request, encrypted to the chosen door's key, so only that door's key holders can read it while the request itself stays public.
  - Status: not started
- [ ] **5. `door_key_share`** (staged) — hand a door's private key to a new holder in an encrypted message through the messaging queue; the key is never stored on the server. Holding the key lets someone sign door actions, including tagging door-specific helpers, which gives authoritative helper status for that door.
  - Status: not started
- [ ] **6. `door_messages`** (staged) — scenario 3: contact a door privately, with nobody else seeing it, by sending encrypted messages to the door's key. Reuse the existing messages feature.
  - Status: not started
- [ ] **7. `door_status`** (one-shot) — hours, a live open/closed signal like a hackerspace's "doors open", and two capacities (comfortable and emergency). Updates are signed with the door key, so a small device or script can post them automatically.
  - Status: not started
- [ ] **8. `door_directory`** (one-shot) — a page listing approved doors by area, honouring each door's visibility (public, members only, unlisted by link only).
  - Status: not started

## Decisions so far

All by Ilya, by voice, 2026-11-30.

- A help request is a normal signed thread tagged `help`, plus a visibility line.
- A requester can attach an encrypted packet. For now it uses one shared key per door: simpler and less secure. Rotation comes later.
- Three scenarios must all work: public instance-wide request; public request aimed at one door, optionally with a packet encrypted to that door; private contact with a door only, through messages.
- Helpers get a new `helper` tag on users. Operators and existing helpers can grant it. Helpers are instance-wide.
- A door can also tag its own helpers, signed with the door key; that gives authoritative helper status for that door.
- Keys are per door; the instance itself has no key. The door key is both the encryption key for packets and the signing key for door actions. Only its public half lives on the server; the private half is passed between people in encrypted messages and never stored on the server.
- A request written for a door is encrypted to that door's key, so site-wide helpers can't read its packet.
- An instance can hold several doors. Doors are independent records stored in the instance.
- Anyone can create a door (generate a key, post its record). By default an admin approves it; the operator can change that.
- Every record field is optional, even the name. Typical: a name people recognise, off-site contact channels, a precise location if wanted, and policies such as pets.
- The exact location is a separate record that need not be public; the public record shows only an approximate location.
- Records can carry hours, a live open/closed status (automatable), comfortable and emergency capacities, and accessibility details.
- Only approved doors are listed; each door picks public, members only or unlisted.
- A requester sees who claimed their request only if the helper chooses to show it, by picking which key and username to answer with.

## Open questions

1. How visible are help requests to ordinary users? "Not completely inaccessible", but not necessarily shown. (item 3)
2. Rotating a door key, and what happens to old packets when someone loses access. (items 4, 5)
3. The private record for an exact location: who can read it and how. (item 1)
4. The product name: "door", or something else. (all)
5. When a door closes, how it hands its open requests on. Noted, not designed. (later)

## Record fields to sort

Candidate fields for the door record (item 1, with live status in item 7). All optional; ✓ means Ilya has already named it.

- Who and where: ✓ recognisable name; ✓ approximate public location; ✓ precise location (separate, private record); short description; languages spoken; who runs it.
- When and how full: ✓ hours; ✓ live open/closed; ✓ comfortable and emergency capacity; availability tonight; typical reply time; notice needed before arriving.
- What it offers: bed, meals, showers, laundry, charging, wifi, a mailing address, storage, a ride, translation, paperwork help; length of stay; cost.
- Policies and access: ✓ accessibility (stairs, wheelchair); ✓ policies such as pets; kids or families; smoking, alcohol, quiet hours; group restrictions such as women only; dietary options; medical help nearby; house rules; safety notes and an emergency contact.
- Contact and trust: ✓ off-site channels (phone, Signal, email, website); ✓ the public door key; who approved it and when; doors it works with; last updated.
- Listing: ✓ visibility (public, members only, unlisted); region tags.

## Later, not planned

- Handing open requests on when a door closes.
- Per-door helpers replacing instance-wide helpers.
- An instance-level key.
- Doors in other regions (Ilya, 2026-12-04, by voice): a door can refer a request to a door in another region, or on another instance, when that door is better placed to help. A region could have a regional representative that doors refer to.
