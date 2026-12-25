# Message form without its label and privacy note — one-shot

Cycle: `v3/message_form_quiet`; Mode: one-shot; Record/index: this file, [plans index](../README.md)
Debug mode: enabled ([log](message_form_quiet_debug_log.md); project `.railspike_debug_on` marker present)
Effort study: `railspike-effort` / `v3/message_form_quiet`, standing enrollment under protocol P2, reference R1 ([ledger](../effort_ledger/message_form_quiet.md))
Extended estimates: enabled (no alternatives or work units, so only the cycle estimate applies)

**Cycle estimate: 0.02**

Status: implemented on `fix/message-form-quiet`; PR open, not merged or deployed.

## Request and authorization

The maintainer, 2026-12-25 16:11 ET, with a screenshot of the "Message ben-g" card: "please remove "Message" and "Only you and ..." and log as oververbosity". Authorizes a one-shot to a PR. Excluded: merging, deploying, changing the card's heading, placeholder or sending behavior.

"Message" is read as the field label above the text box, not the "Message ben-g" heading, which names the recipient.

Feedback item: none names this copy (searched "composer", "privacy", "label").

## Outcome and work type

Application change: the message card on a profile page shows its heading, the text box and Send. Logged as an over-verbalization data point in [ui_copy_audit_checklist.md](../ui_copy_audit_checklist.md).

Storage changes: none.

## Reuse decisions

`templates/partials/private_message_composer.php` serves both the profile card and the conversation page. The conversation already omits both texts, so this drops the two profile-only branches. The text box keeps its `aria-label` ("Message to …") and its placeholder.

## Risks

- The profile card no longer says who can read a message. Accepted by the maintainer; the conversation page already dropped the same line.

## Concepts touched

None.

## Completion conditions

The profile card shows neither text, the text box keeps its accessible name, and the conversation page is unchanged.

## Verification plan

`./v3 test --smoke PrivateMessageComposerTest` with assertions for both removals; render the card in Chromium at 390 and 1280 px across several themes. Full suite not run.

Starting revision: `c87696d` (`main`); branch `fix/message-form-quiet`.
Planning commit: `b975c3c`.

## Study history

2026-12-25T21:15Z; scope v1; reference R1. Claude, single exposed rater. Intake **0.02**.

- Closeout: retrospective scope assessment **0.02**. Maintainer judgment pending.

## Execution history

- `private_message_composer.php`: removed the "Message" label text and the "Only you and … can read these, on your approved devices." line. Both showed only on the profile card.
- `PrivateMessageComposerTest`: asserts both are gone and the text box is still named "Message to …".
- Logged as an over-verbalization data point in [ui_copy_audit_checklist.md](../ui_copy_audit_checklist.md).

## Verification

- `./v3 test --smoke PrivateMessageComposerTest`: 535 run, 535 passed.
- Chromium, template-rendered profile page with scripts off, all 28 themes at 390 and 1280 px: neither text, no horizontal overflow, text box found by its accessible name. The 390 px card was inspected in every theme. A first pass loaded only the Light stylesheet and was discarded.
- Not checked: sending from the card in a browser (script and form fields unchanged), physical devices, production. Full suite not run.

## Outcome

Delivered: the profile's message card is its heading, text box and Send. Storage changes: none.

*— Claude · 2026-12-25 UTC · Model: claude-opus-5-6*
