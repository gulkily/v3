# Deploy button contrast
Cycle: v3/deploy_button_contrast · [Index](../README.md) · fix/deploy-button-contrast
Debug: enabled by .railspike_debug_on
Storage changes: none

User authorized one-shot through PR to restore the blank Sticker Deploy now button and check other themes. No matching feedback. PF-20261114-F04 covers the [original row](../deploy_buttons/deploy_buttons_one_shot.md).

Concepts touched: themes and deployment. No inventory changes. Keep templates/pages/deploy.php and public/assets/tool-details.css primary button contract. Scope CSS to affected buttons to preserve secondary actions and header. No behavior changes, merge or deployment.

Verify Tools → Deploy via DeployPageTest and smoke. Replay the row in Chromium across themes and check interaction states. After release reload the operator page and confirm the label remains visible before clicking.

Study: P2 R1 v1, single exposed Codex rater, pristine intake missing. **Cycle estimate: 0.08** at execution entry for CSS and browser verification.

Resumed after workspace loss. Recreate the tested Sticker active pair and Arena hover exclusion from the original cycle on 835c31a.

*Codex · 2026-12-14 UTC*

## Closeout

Planning commit cc3c77e. Extended Sticker's existing active color pair and Arena's hover exclusion to the shared primary action, including rollback and return confirmations. Secondary buttons and header unchanged.

[Browser evidence](deploy_button_contrast_debug_log.md) covers all 28 concrete built-ins. On the original checkout ./v3 test DeployPageTest passed 9/9. ./v3 test --smoke DeployPageTest passed 525/533 with six GPG failures, one HTTP retry assertion and unavailable SimpleXML. Full suite omitted per project policy. Compared CSS and template changes since 1eb56a7. New rules concern discoveries, the Underground header and codebase details. Tests were not rerun on the refreshed checkout. Live operator verification pending release. P2 R1 retrospective 0.08.
