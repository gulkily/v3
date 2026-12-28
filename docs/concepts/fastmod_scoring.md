# Fastmod scoring

Purpose: Keep reusable advisory probabilities separate from canonical content and provider workflow state.
Scenario: A compatible imported score fills a missing result without replacing a local result, resetting its age, or enqueueing a provider call. Named scores must match the selected rubric revision and accepted content hash.
Switch: `FASTMOD_DATABASE_ENABLED` (Fastmod, on by default). Off, nothing opens the database: no scores or derived tags show, scoring tasks finish without work, backups carry no scores, imports skip them, and `./v3 fast-score` stops. Stored scores stay. New code that opens the database asks `FastScoreDatabaseConfig::enabled()` first, or the request's own flags.
Sources: [store](../../src/ForumRewrite/Scoring/SqliteFastScoreStore.php), [content hash](../../src/ForumRewrite/Scoring/FastScoreContextFactory.php), [transfer format](../specs/fastmod_score_transfer_v1.md).
