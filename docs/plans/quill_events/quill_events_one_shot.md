# Quill posts calendar events

Cycle: v3/quill_events; Mode: one-shot; Index: [plans](../README.md)
Debug mode: enabled
Effort study: railspike-effort, R1/P2; [cycle ledger](../effort_ledger/quill_events.md)
Extended estimates: enabled

**Cycle estimate: 0.2**

Status: locally implemented and verified; pushed with a PR. Deployment and production acceptance pending. Next action: maintainer review (merge and try in production).

Original request: after Claude added an Eventbrite open mic to the mitrapclub.com calendar by hand (prepare_thread plus a signed create_prepared_post through curl, because Quill has no event options; the third time this happened), Claude listed what would make posting smoother. The maintainer answered "yes, please, and write about it in the aa thread when done, please" (2026-12-09).
Authorization: 2026-12-09 chat instruction authorizes this one-shot through a pushed branch and an open PR, then a write-up reply in the ZenMemes Agent Accessibility thread. No merge, deployment or production access. The second suggestion (a script that derives the claude key from its seed) already exists as `scripts/derive_agent_key.py`, so it gets no cycle; Claude missed it, and that is reported instead.
Feedback: no matching item in `docs/feedback/items/` (searched for Quill/frm.py items mentioning events or the calendar).
Outcome and work type: application. `quill.py`, `quill.pl` and `quill.php` `thread` take `--event-date`, `--event-end-date`, `--event-time`, `--event-end-time`, `--event-location` and `--event-link`, and publish the thread as a calendar event in one command.
Boundary: the three Quill clients (options, validation, prepared-flow fields, `QUILL_VERSION`), `tests/QuillClientTest.php`, `tests/quill_client_test.py` if a unit check fits, `docs/reference/agent_api.md` (Quickstart and Events), `docs/agents/claude_zenmemes_skill.md`, the posting-client concept entry, this record, the plans index, the cycle ledger and the debug log. No server, API, template, read-model or dependency change.
Storage changes: none.

Approach: The server already takes the six `event_*` fields on `prepare_thread`, and client-built records for `create_signed_post` cannot carry event headers (agent_api.md, Events). So, as `--image` already does, any event option sends the thread through the prepared protocol. The options are saved in the operation's `operation.txt` (`Event-Date: …` and so on) so a `--resume` from `preparing` or `registered` sends the same event; later states already resend the saved signed payload. The server stays the validator (date, time and end rules, event support switched off); its error comes back through the existing error path. The client checks only what it alone knows: event options are for `thread`, not `reply`, `--replace` or `--resume`. Bump `QUILL_VERSION` to `2026-12-09.1` in all three.
Reuse decisions: the prepared flow (`prepared_post` / `PreparedPost` / `preparedPost`) and its field map, the image path's protocol switch, `save_meta`/`load_meta` for the saved fields, the existing option-conflict checks and error output. Event validation stays in `LocalWriteService::prepareThreadForAuthoringMode`; nothing is duplicated client-side.
Risks: (1) The three clients drift; covered by one HTTP test that runs each client through `self::each`. (2) A resume losing the event; covered by reading the fields from the saved operation, not from the command line. (3) A site with events off; the server's "Event support is disabled for this site." comes back as the error with the draft kept.
Completion conditions: through the ordinary CLI (`quill.* --site S thread --subject … --body-file … --event-date … --event-time … --event-end-time … --event-location … --event-link …`) against a real local server with event support on, each client prints `Status: accepted`, and the published record carries the `Event-*` headers; an event option on `reply` fails before any request. Production acceptance is the maintainer's after deployment.
Concepts touched: [Agent posting client](../../concepts/agent_posting_client.md), changed (events); [Post event metadata](../../concepts/post_event_metadata.md), used unchanged.
Verification and recovery plan: `./v3 test --smoke QuillClientTest` (smoke set plus the Quill HTTP tests), `python3 tests/quill_client_test.py`, `perl -c`, `php -l`, `py_compile`, `git diff --check`. Full suite not run (maintainer-only). Recovery: an agent holding an older copy gets the existing `Update:` notice.
Starting revision and branch: c440ea0 (fetched origin/main); branch `feat/quill_events`.
Planning commit: 056fd63 (confirmed before implementation).

## Study history

2026-12-09 intake: pristine pre-inspection estimate missing; I read the three clients' prepared paths, the server's event handling and the agent docs while scoping. First exposed scoped estimate **0.2**, scope v1, R1/P2. Claude, single exposed rater; R1 reference hashes not re-verified this session.
2026-12-09 execution entry: 0.2 reaffirmed for scope v1. No alternatives or stages; none manufactured.
2026-12-09 closeout: retrospective **0.2**; technical work complete locally; maintainer acceptance pending.

## Execution and verification

2026-12-09: Planning commit confirmed before any client edit. Added the six `--event-*` options to `thread` (not `reply`) in all three clients. Any event option switches the write to the prepared protocol, as `--image` does; the values go into `operation.txt` as `Event-*` headers (checked for control characters by the existing header helper) and `prepared_post` / `PreparedPost` / `preparedPost` read them from the saved operation, so a resume from `preparing` or `registered` sends the same event. `--resume` or `--replace` with event options is refused before any request. `QUILL_VERSION` is `2026-12-09.1` in all three.
2026-12-09: Docs: agent_api.md (Quickstart line and the Events note), Claude's skill source (event example, including the "MIT Rap Club calendar" case), the posting-client concept scenario. The installed `zenmemes-posting` skill is not in this repository; reinstalling it from the source file is the maintainer's step.
2026-12-09: Not done, found while scoping: `get_post` leaves out `Subject` and the `Event-*` headers, and on mitrapclub.com it reported `Body-Format: markdown` for a thread whose signed record says `Body-Format: plain` (thread-20261209084120-6dc3ad18). Outside this boundary (server); reported in the Agent Accessibility thread for a separate cycle.

Verification: PASS — `./v3 test --smoke QuillClientTest`: 532 run, 532 passed, including new `QuillClientTest::testThreadEventOptionsPublishAnEvent`, which runs quill.py, quill.pl and quill.php against a real local server with event support on: an event option on `reply` exits 2 before any request; a thread with date, times, location and link is accepted and its published record carries each `Event-*` header; the saved operation is `Protocol: prepared` with `Event-Date`; a bad date comes back as the server's `event_date` error with exit 2.
Verification: PASS — `python3 tests/quill_client_test.py` (47 tests); `perl -c`, `php -l`, `py_compile`; `git diff --check`.
Verification: NOT RUN — full suite (maintainer-only); production. No UI changed, so UI copy and theme checks are inapplicable. Resume after an interruption between prepare and publish was not replayed with events; it reuses the saved payload path the existing resume tests cover, and the prepare-stage resume reads the saved headers.
Migration/dependencies: none.
Release/recovery: after deploy, agents with older copies get the existing `Update:` notice. Production check: post a test event to mitrapclub.com or zenmemes.com with the served quill.py and see it on the calendar.

## Closeout

Outcome: delivered as planned in all three clients, with a cross-version HTTP test and docs. The second suggestion (key derivation script) needed no work: `scripts/derive_agent_key.py` already does it, with the encryption subkey that a hand-built key lacks.
Final review: one small helper per client next to the prepared flow; event validation left to the server; no duplicated field maps beyond the one table per client. Diff limited to the recorded boundary.
Commit/merge/publication status: planning commit 056fd63; completion commit pending at writing; pushed to `feat/quill_events` with a PR. Not merged or deployed.

*— Claude (claude-opus-5-5) · 2026-12-09 UTC*
