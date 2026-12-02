> **Feature plan:** [Step 1](./user_access_merge_step1_solution_assessment.md) · [Step 2](./user_access_merge_step2_feature_description.md) · Step 3 (pending) · Step 4 (pending)

Debug mode: enabled

Effort study: `railspike-effort` / `v3/user_access_merge`; host ledger [user_access_merge.md](../effort_ledger/user_access_merge.md). Standing P2 enrollment. New cycle.

Extended estimates: enabled. Each option's figure is that option's whole-cycle projection; they are alternatives, not summed.

Cycle estimate: 0.45

## Original Query

https://zenmemes.com/tools/user-access/
https://zenmemes.com/users/pending

These pages largely duplicate functionality, the latter gets more use, let's do something about this.

## Understood Intent

Make Users › Waiting the place where key access is handled, and stop maintaining a second page that does the same job under Tools.

Today there are three access pages:

- **Users › Waiting** (`/users/pending`): the approval queue with Approve buttons. This is the page that gets used.
- **Tools › User Access › Pending approvals** (`/tools/user-access/pending/`): the same template and the same queue, with Tools navigation.
- **Tools › User Access** (`/tools/user-access/`): a link to that second queue, an unsorted **Accounts** list that repeats Users › Members, and three cards found nowhere else: Replaced keys, Waiting for private access, and recent Access history.

The cockpit's Keys module ("keys awaiting approval") links to `/tools/user-access/`, which does not show the queue.

Account and key detail pages (`/tools/user-access/accounts/…`, `/tools/user-access/profiles/…`) are not duplicated. They are reached from a user page's "Manage access" link and a profile's "Approval details" link.

## Problem

Two pages show the same queue, and the page operators open less often holds the only private-access, replaced-key and history views.

## Concepts touched

Users directory (Members, Waiting), User Access tool, approval queue, private access, replaced keys, access history, operator cockpit.

## Option A – Redirect the duplicate queue only

**Estimate: 0.20** · Driver: route and link changes plus test updates. Uncertainty: low.

`/tools/user-access/pending/` redirects to `/users/pending`. The User Access page's link and the cockpit Keys module point there. The rest of User Access stays as it is.

- Pro: smallest change. One queue.
- Pro: nothing moves for anyone with User Access bookmarked.
- Con: the Accounts list still repeats Members.
- Con: access work stays split across two pages, and private-access waiting is still only under Tools.

## Option B – Users › Waiting becomes the access page (recommended)

**Estimate: 0.45** · Driver: moving three cards and their scripts onto the Waiting page, redirects, Tools launcher and icon wiring, test updates. Uncertainty: the access-history sign-in card's scripts on a page outside Tools.

The Waiting page keeps its queue on top. Below it go the three unique cards: Waiting for private access, Replaced keys and recent Access history, each shown only when it has something. `/tools/user-access/` and `/tools/user-access/pending/` redirect to `/users/pending`. The Accounts list is dropped because Members already lists everyone. The Tools launcher's User Access entry and the cockpit Keys module open Users › Waiting. Account and key detail pages keep their URLs.

- Pro: one page for everything waiting on someone: approval, private access and replaced keys.
- Pro: removes the Accounts duplicate. Old links keep working.
- Con: the cards become approved-only, as the Waiting page is. Today anyone can see them under Tools.
- Con: Tools loses a page of its own. It keeps a launcher entry pointing at Users.

## Option C – Keep Tools › User Access, retire Users › Waiting

**Estimate: 0.40** · Driver: the reverse move. Uncertainty: the Users tabs and the Waiting count would need a new home.

Users › Waiting redirects to User Access, which gains the queue on its first screen.

- Pro: management stays under Tools.
- Con: it moves people off the page they actually use. That goes against the request.

## Recommendation

**Option B.** It removes both duplicates (the queue and the Accounts list) and puts every access task on the page you already open. It is one releasable slice under 1.0, so no split is needed.

Open question for Step 2: should the private-access card show its count in the Waiting tab, for example "Waiting (61 · 3 private)", or stay as a card only?

## Enhancement Requests

None.

## Study snapshot

2026-12-02 UTC. Rater: Claude (single, exposed: read the routes, templates and live pages before rating). Scope v1, reference R1, protocol P2, baseline `5c3d8755`. Alternatives: A 0.20, B 0.45, C 0.40 (not summed). Recommended B **0.45**.

*— Claude · 2026-12-02 UTC · Model: claude-opus-5-5*
