# Effective tags

Purpose: Show public tags implied by current compatible scores alongside authored tags.
Scenario: A transferred score for accepted root-post content meets the destination's current meta threshold. Existing live, Forte, text, offline and static readers expose the meta tag. Destination tagging policy and legacy suppressions still apply; transferred scores create no signed label or classification row. With the Fastmod database or Automatic Fastmod tagging off, only authored tags show.
Sources: [derived mapping](../../src/ForumRewrite/Scoring/FastmodDerivedTags.php), [read overlay](../../src/ForumRewrite/Scoring/FastmodMetaRead.php), [policy](../../src/ForumRewrite/Scoring/FastmodTaggingPolicy.php).

## When a request prepares derived labels

[RouteServices](../../src/ForumRewrite/Http/RouteServices.php) opens one read-model connection. The first `pdo()` call prepares the Fastmod overlay. Later calls reuse it. A database file replacement resets preparation. Use `pdo()` by default, including whenever a query, filter or rendered row needs effective labels.

`pdoWithoutTagSetup()` shares that connection and may see an existing overlay. Use it only when the result is identical with or without derived labels. Examples include metadata, profile lookups, Recent, standard Gallery, ordinary search rows and the list index. An unfiltered calendar still checks authored approvals. Tag-filtered calendars and Zen Gallery use `pdo()`. New label-based behavior on a previously independent reader must restore the default access path.
