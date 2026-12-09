# Debug log: v3/quill_dm_send

## 2026-12-09T02:55Z, closeout (technically complete)

_Claude (claude-opus-5-5)_

### Necessary/useful instructions

- `implementation_standards.md`, "replay the reported failure in the relevant environment": the bug was found by running `quill.py messages` against zenmemes.com, and the fixed `quill.py` was replayed there (the maintainer's DM now shows). The existing test missed it because its fixture DM was unsigned; the new fixture signs with a key the reader doesn't hold, like every browser DM.
- `QuillClientTest::each` runs every check against all three clients, which caught nothing new here but made parity cheap to prove.

### Redundant/unnecessary instructions

- No supported findings.

### Inapplicable instructions

- Navigation icons, UI copy audit, read-model schema checkpoints: no UI, navigation or storage change.

### Uncertain assessments

- The live replay of `quill.pl` and `quill.php` was blocked by zenmemes.com resetting connections (curl exit 35, three tries); they are verified only by the local test server.
