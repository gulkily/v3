# Deployment configuration

Purpose: Give one deployment a single, persistent answer to "which site is this and where is its data" for the web app, CLI, cron and cache workers.
Scenario: QDB puts `FORUM_SITE_ID => 'qdb'` and its paths in `forum-private/qdb/secrets.php` beside its `qdb` checkout. Apache, `./v3` commands and the cron worker all serve QDB with no `SetEnv`, and a `git reset --hard` changes nothing. An environment variable still overrides the file; `./v3 status` shows each value's source and warns when tracked `public/.htaccess` carries local edits.
Without `FORUM_SITE_ID` a server is the unbranded `plain` [site profile](site_profile.md); zenmemes.com names `zenmemes` like every other site.
Sources: [lookup](../../src/ForumRewrite/Support/DeploymentSettings.php), [private file location](../../src/ForumRewrite/Support/PrivateConfig.php), [runbook](../runbooks/production_deploy.md#deployment-settings).
`FORUM_SITE_PACK` names a site pack folder (absolute in the private file; an environment value may be relative to the checkout). It wins over `FORUM_SITE_ID`; `./v3 status` shows its path, its Git commit, and why it isn't in use when it fails to load; `./v3 pack check` with no path checks it.
`FORUM_TOY_PACKS` names [toy pack](toy_pack.md) folders, separated by commas, with the same path rules; `./v3 status` shows each one's commit or why it is left out.
