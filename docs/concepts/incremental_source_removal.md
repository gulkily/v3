# Incremental source removal

Purpose: Remove one post from the site in well under a second without rebuilding the read model.
Reactions (2026-11-14): retracting a like does not use the post removal update; it reuses the like path's targeted thread-label or post-reaction update. See [post record list](post_record_list.md).
Scenario: An operator runs `./v3 delete-record <post-id>` on a large site, or an author or agent submits a signed retraction (since 2026-11-09). The removal commit touches only the post, its owned labels and the receipt; the post's read-model row becomes the same placeholder a rebuild writes; its thread's label state is re-derived from the thread's remaining label files; only pages that can show the post are cleared. When the read model is not current, or the targeted update fails, the command falls back to a full rebuild.
Sources: [targeted update](../../src/ForumRewrite/ReadModel/IncrementalReadModelUpdater.php) (`applyPostRemoval`), [label file index](../../src/ForumRewrite/ReadModel/ThreadLabelFileIndex.php), [removal flow](../../src/ForumRewrite/Write/SourceLabelRemoval.php), [shared context check](../../src/ForumRewrite/Write/RemovalUpdateContext.php), [retraction write](../../src/ForumRewrite/Write/LocalWriteService.php) (`finalizePreparedRetraction`), [page clearing](../../src/ForumRewrite/Write/StaticArtifactInvalidator.php) (`invalidateRemovedPost`), [equivalence tests](../../tests/DeleteRecordCommandTest.php), [retraction equivalence tests](../../tests/WriteApiSmokeTest.php) (`testTargetedRetractionMatchesAFullRebuild`).
Equivalence: tests compare every read-model table and in-thread order with a fresh rebuild, except per-build values and the commits table, which no incremental write maintains.
Range catch-up (2026-12-09): [read-model catch-up](read_model_rebuild.md) applies the same rule to a range of commits, with `commits` compared too, since the catch-up adds them.
Known limitations: identity and hidden posts always rebuild; a thread with tens of thousands of labels is slow because all of them are re-derived; the commits view catches up at the next rebuild.

*— Claude · 2026-11-04 UTC*
