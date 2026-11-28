# local_message_send debug log

## 2026-11-28T18:20Z · Step 1

**Necessary/useful instructions**
- `implementation_standards.md` "Inspect existing implementations": found that sending is idempotent by `message_id` and that the server sets `created_at`. That made Option A's Retry safe and showed Option B's time drift. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only rules.

**Uncertain assessments**
- None yet.

## 2026-11-28T18:45Z · Step 2

**Necessary/useful instructions**
- `step2` "Shared Component Inventory": checking the post outbox showed it keeps its queue in device storage, which doesn't fit a DM that must be in the mailbox at once. That gave the server-side delivery record. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only rules.

**Uncertain assessments**
- None beyond earlier entries.

## 2026-11-28T18:55Z · Step 3

**Necessary/useful instructions**
- AGENTS.md "Pages must look final on first paint": found that conversation cards are server-rendered (`private_message_item.php`). That put the delivery state in the server HTML, not a post-paint fetch. Retain.
- `step3` "Resolve each material risk before dependent work": put the delivery-record and relay tests in Stages 1–2, before the UI. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Inapplicable instructions**
- Documentation-only rules.

**Uncertain assessments**
- None beyond earlier entries.
