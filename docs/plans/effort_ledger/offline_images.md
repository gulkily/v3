# Cycle v3/offline_images

| Stable cycle ID | Status | Scope / reference / protocol | Projected total | Canonical checkpoints | Parent / acceptance |
| --- | --- | --- | --- | --- | --- |
| `v3/offline_images` | Built; PR #820 open; iPhone check pending | v3 / R1 / P2 | 0.80 (Step 3 revision 1) | [Step 1](../offline_images/offline_images_step1_solution_assessment.md#effort-snapshot) · [Step 2](../offline_images/offline_images_step2_feature_description.md#effort-snapshot) · [Step 3](../offline_images/offline_images_step3_development_plan.md#effort-snapshot) · [Step 4](../offline_images/offline_images_step4_implementation_summary.md#effort-closeout) | None; maintainer judgment pending |

2027-01-02 — Step 1. Intake and handoff **0.55** for Option A (B 0.70, C 0.30, D 0.30; alternatives, not summed). Single exposed Claude rater; repository and production image sizes inspected before rating. Measured time unknown.

2027-01-02 — Step 1 revision 1. **0.75** for Option E, one growing pack of the newest 100 tiles (was 0.55 for Option A; changed scope at the maintainer's request). Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 1 revision 2. **0.75** reaffirmed: limit by file size with a soft edge replaces the count of 100 (changed scope at the maintainer's request; 0.80 if devices keep their images across a shrink). Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 1 revision 3. **0.75** reaffirmed: a removal blanks the image in place and makes no new pack (maintainer's review comment). Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 1 revision 4. **0.80** (was 0.75): a device keeps its images after a shrink; the two marks are constants (maintainer's answers to questions 6, 9 and 10). Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 1 approved ("approved step 1"), commit `59bd19e`.

2027-01-02 — Step 2. Handoff **0.80** reaffirmed. Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 2 approved ("approved step 2"), commit `530c837`.

2027-01-02 — Step 3. Handoff **0.85** (was 0.80): new understanding, the offline reader has no Board thumbnail code. Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 3 revision 1. **0.80** (was 0.85): numbered packs of 1,440,000 bytes, no shrink (changed design at the maintainer's request). Single exposed Claude rater. Measured time unknown.

2027-01-02 — Step 3 approved ("approved step 3"), commit `139af93`.

2027-01-02 — Step 4 entry **0.80** reaffirmed. Closeout: retrospective **0.90** for the delivered scope (three baseline test fixes, the skip list, request counting in the browser test, the flag dependency). Eight stages completed. Maintainer comfortable-fit judgment pending; the iPhone check is pending. Single exposed Claude rater. Measured time unknown.
