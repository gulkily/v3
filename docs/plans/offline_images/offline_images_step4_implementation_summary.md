> **Feature plan:** [Step 1](./offline_images_step1_solution_assessment.md) · [Step 2](./offline_images_step2_feature_description.md) · [Step 3](./offline_images_step3_development_plan.md) · [Step 4](./offline_images_step4_implementation_summary.md)

Debug mode: enabled
Effort study: railspike-effort / `v3/offline_images` ([ledger](../effort_ledger/offline_images.md)), standing enrollment P2
Extended estimates: enabled
**Cycle estimate: 0.80**
Status: in progress on branch `feat/offline-images` (from `main` at `139af93`)
Step 3: approved 2027-01-02 as revision 1, commit `139af93`.
Feedback item: PF-20261111-F14 (Better offline image presentation).

Storage changes: none in the read model. None in the saved archive. New private files beside the image store (`<image root>-offline-packs/`): the numbered packs and one `Key: value` index file.

# Step 4: Implementation Summary — Offline images

Step 4 entry · 2027-01-02 UTC · Claude (single, exposed) · **0.80** reaffirmed from Step 3 revision 1 · scope v6 · reference R1.

## Stage 1 - Numbered pack files

**Original estimate: 0.15**
**Retrospective: 0.12**

- Changes:
  - New `src/ForumRewrite/Offline/OfflineImagePacks.php`: `add`, `has`, `blank`, `newest`, `isClosed`, `exists`, `size`, `read`, `entries`, `removeAll`, `limits`. Constants `PACK_BYTES` (1,440,000) and `PACKS_ON_DEVICE` (2), read through `limits()`.
  - Packs live in `<image root>-offline-packs/` as `1.pack`, `2.pack`, with `index.txt` (`Image: <sha256> <pack>`).
  - Entry: one line `<kind> <sha256> <type> <length>`, then the bytes. Kinds: `Image`, `Blank` (same length, zero bytes), `Gone` (no bytes; tells a device to delete).
- Verification:
  - `./v3 test OfflineImagePacksTest`: 6 run, 6 passed. Passed.
  - Covers: add, duplicate add, read from a place, a pack never larger than the limit, the next pack starts when a copy does not fit, a closed pack does not change, blank in a closed pack and in the newest pack (bytes gone, length the same, `Gone` entry at the end of the newest pack), no packs present, two writers, `removeAll`, limits.
- Notes:
  - The two-writers test uses two instances in one process. It shows the index and lock keep one copy of each image; it does not run two processes at the same moment. Not verified: true parallel writes.
  - `exists`, `size` and `entries` are additions to the planned list; the route and tests need them.
  - Reuse: `Support/ExecutionLock`. New class because nothing existing holds many images in one file.
- Estimate details: original scope as Step 3 Stage 1; no revision.

*— Claude · 2027-01-02 UTC · Model: claude-fable-5-2*
