# Visitor Statistics

Purpose: Give root-approved operators aggregate traffic and signed-in audience trends without retaining browsing histories.

Scenario: A server-authenticated root-approved viewer opens Tools → Visitor Statistics and selects a period. The chart shows estimated authenticated users as bars and total eligible requests as a line, each scaled to its own peak. The table gives the exact request counts and estimated visitor counts for each observed UTC hour or day, including the anonymous and authenticated request split. The page signals when collection is incomplete, initializing or unavailable.

Sources: [controller](../../src/ForumRewrite/Http/VisitorStatisticsController.php), [aggregation](../../src/ForumRewrite/Statistics/VisitorStatisticsStore.php), [chart and table](../../templates/pages/visitor_statistics.php), [page test](../../tests/VisitorStatisticsPageTest.php).
