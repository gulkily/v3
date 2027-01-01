# toy_row_plain debug log

## 2027-01-01T07:40Z — one-shot closeout
Attribution: Claude Fable 5.2 (claude-fable-5-2)

**Necessary/useful instructions**
- `AGENTS.md`, Tests: running the smoke set, not only the changed test, showed `LocalAppSmokeTest::testApplicationRendersCoreRoutes` failing on `main` since the year changed. Retain.
- `AGENTS.md`, "affected shared consumers", with the `toy_row` record's note on Offline Reading: named the readers of the row's markup before it changed. Retain.

**Redundant/unnecessary instructions**
- No supported findings.

**Missing/ambiguous instructions**
- The one-shot plan is committed before the build, so a mistake in it (here, `aria-hidden` on the name link) stays in the planning commit and is corrected in the record. That is as the workflow intends; no change proposed.
- Nothing says how tests should treat dates from a fixture year once that year ends. One test broke on 2027-01-01. A line in `CONTRIBUTING.md`, Tests, could say: compare against the renderer's rule, not a fixed short date.
