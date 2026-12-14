# Visitor statistics table fit
Cycle: v3/visitor_table_fit · [Index](../README.md) · fix/visitor-table-fit
Debug: enabled by .railspike_debug_on
Storage changes: none

2026-12-14 UTC. The user reported unnecessary horizontal scrolling on Sticker and LCD compared with Gloss Dark and authorized one-shot through PR. No merge or deployment. No matching feedback item. PF-20261111-F44 concerns shared tables.

Concepts touched: visitor_statistics, existing scenario unchanged. Keep templates/pages/visitor_statistics.php and the Tools ZoomTable controls in public/assets/site.css. Adjust public/assets/visitor_statistics.css locally. Check whether cell spacing and bold label widths exceed the fit estimate. Keep dates and counts readable and allow scrolling when enlarged. Avoid global zoom changes.

Verify the operator route via VisitorStatisticsPageTest, smoke and ZoomTable tests. Measure daily and hourly tables in Chromium across the three themes, narrow and wide, enlarged and reset. Live operator acceptance remains with the maintainer.

Study: P2 R1 scope v1, single exposed Codex rater, pristine intake missing. **Cycle estimate: 0.10** at execution entry for a local layout correction and browser replay.

*Codex · 2026-12-14 UTC*
