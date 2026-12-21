<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/autoload.php';
require_once __DIR__ . '/Support/RebuildHistoryFixture.php';
require_once __DIR__ . '/Support/TestViewerSession.php';

use ForumRewrite\Application;
use ForumRewrite\Canonical\CanonicalRecordRepository;
use ForumRewrite\Http\RouteServices;
use ForumRewrite\ReadModel\ReadModelBuilder;
use ForumRewrite\Scoring\FastScoreContextFactory;
use ForumRewrite\Scoring\FastScoringConfig;
use ForumRewrite\Scoring\FastScoringRubricRevision;
use ForumRewrite\Scoring\SqliteFastScoreStore;
use ForumRewrite\Support\RequestTiming;

final class FastmodOnDemandTest
{
    public function testLabelIndependentRequestsMatchAnAlreadyDecoratedConnection(): void
    {
        $this->withModel(function (RebuildHistoryFixture $fixture, string $model, string $identity): void {
            foreach ([false, true] as $signedIn) {
                if ($signedIn) TestViewerSession::signIn($identity);
                foreach (['/recent/', '/recent?page=2', '/gallery/', '/search?q=preview', '/api/list_index',
                    '/calendar/?month=2026-04', '/calendar/2026-04-10'] as $uri) {
                    [$body, $steps] = $this->request($fixture, $model, $uri);
                    if ($uri === '/search?q=preview' || str_starts_with($uri, '/calendar/') || $uri === '/api/list_index') {
                        assertStringContains('root-001', $body);
                    }
                    assertSame(false, isset($steps['fastmod_tags']), $uri);
                    assertSame(true, isset($steps['db_open']), $uri);
                    [$eager, $eagerSteps] = $this->request($fixture, $model, $uri, true);
                    assertSame(true, isset($eagerSteps['fm_overlay']), $uri);
                    assertSame(true, $eager === $body && $body !== '', $uri);
                }
            }
        });
    }

    public function testTagAwareRoutesStillApplyTheMatchingScore(): void
    {
        $this->withModel(function (RebuildHistoryFixture $fixture, string $model): void {
            foreach (['/tags/meta', '/calendar/meta?month=2026-04', '/calendar/meta/2026-04-10',
                '/gallery/?view=zen', '/threads/'] as $uri) {
                [$body, $steps] = $this->request($fixture, $model, $uri);
                assertSame(true, isset($steps['fm_overlay']), $uri);
                if (str_contains($uri, '/meta')) assertStringContains('/threads/root-001', $body);
            }
            foreach (['/calendar.ics' => false, '/calendar/meta.ics' => true, '/threads/root-001.ics' => false] as $uri => $needsTags) {
                [$body, $steps] = $this->request($fixture, $model, $uri);
                assertStringContains('BEGIN:VCALENDAR', $body);
                assertSame($needsTags, isset($steps['fm_overlay']), $uri);
            }
            putenv('FORUM_SITE_ID=qdb');
            [, $steps] = $this->request($fixture, $model, '/recent/');
            assertSame(false, isset($steps['fastmod_tags']));
            [, $steps] = $this->request($fixture, $model, '/latest');
            assertSame(true, isset($steps['fm_overlay']));
        });
    }

    public function testPreparationFollowsTheConnectionAcrossARebuild(): void
    {
        $this->withModel(function (RebuildHistoryFixture $fixture, string $model): void {
            $app = new Application($fixture->root, $fixture->repository, $model);
            $services = $this->services($app);
            $plain = $services->pdoWithoutTagSetup();
            $sql = "SELECT thread_labels_json FROM threads WHERE root_post_id='root-001'";
            assertSame(false, str_contains($plain->query($sql)->fetchColumn(), '"meta"'));
            assertSame($plain, $services->pdo());
            assertSame($plain, $services->pdo());
            assertStringContains('"meta"', $plain->query($sql)->fetchColumn());

            // Replace the database with a new inode, as a completed rebuild does.
            copy($model, $model . '.next');
            rename($model . '.next', $model);
            $next = $services->pdoWithoutTagSetup();
            assertSame(false, $plain === $next);
            assertSame(false, str_contains($next->query($sql)->fetchColumn(), '"meta"'));
            assertStringContains('"meta"', $services->pdo()->query($sql)->fetchColumn());
        });
    }

    private function services(Application $app): RouteServices
    {
        return (new ReflectionMethod($app, 'routeServices'))->invoke($app);
    }

    private function request(RebuildHistoryFixture $fixture, string $model, string $uri, bool $eager = false): array
    {
        RequestTiming::start($fixture->root, ['REQUEST_URI' => $uri], $_COOKIE !== [], false);
        $app = new Application($fixture->root, $fixture->repository, $model);
        if ($eager) $this->services($app)->pdo();
        http_response_code(200);
        ob_start();
        try {
            $app->handle('GET', $uri);
            assertSame(200, http_response_code(), $uri);
            return [(string) ob_get_contents(), RequestTiming::steps()];
        } finally {
            ob_end_clean();
            RequestTiming::reset();
        }
    }

    private function withModel(callable $check): void
    {
        $fixture = new RebuildHistoryFixture(0);
        $cookies = $_COOKIE;
        $old = [];
        $links = ['templates', 'public', 'prompts'];
        try {
            $_COOKIE = [];
            foreach ($links as $link) symlink(dirname(__DIR__) . '/' . $link, $fixture->root . '/' . $link);
            $scores = $fixture->root . '/scores.sqlite3';
            foreach (['FORUM_SITE_ID' => 'zenmemes', 'FAST_SCORING_ENABLED' => 'true',
                'FASTMOD_AUTOMATIC_TAGGING_ENABLED' => 'true', 'FAST_SCORING_DATABASE_PATH' => $scores,
                'FORUM_IMAGE_CONTENT_ENABLED' => 'true', 'FORUM_IMAGE_GALLERY_ENABLED' => 'true',
                'FORUM_ZEN_STRIP_ENABLED' => 'true', 'FORUM_CALENDAR_FEED_ENABLED' => 'true', 'FORUM_EVENT_SUPPORT_ENABLED' => 'true'] as $key => $value) {
                $old[$key] = getenv($key);
                putenv("$key=$value");
            }
            $model = $fixture->root . '/model.sqlite3';
            (new ReadModelBuilder($fixture->repository, $model, new CanonicalRecordRepository($fixture->repository)))->rebuild();
            $pdo = new PDO('sqlite:' . $model);
            // The fixture normally has meta as a board tag. Make the score its only source.
            $pdo->exec("UPDATE threads SET board_tags_json='[]', event_date='2026-04-10' WHERE root_post_id='root-001'");
            $root = $pdo->query("SELECT * FROM posts WHERE post_id='root-001'")->fetch(PDO::FETCH_ASSOC);
            $hash = (new FastScoreContextFactory(static fn () => null))->contentHashForPost($root);
            $revision = FastScoringRubricRevision::fromConfig(FastScoringConfig::fromPrivateConfig([]), $fixture->root);
            $store = new SqliteFastScoreStore(new PDO('sqlite:' . $scores));
            $store->save('root-001', $hash, $revision, ['status' => 'scored', 'source' => 'llm', 'scores' => ['meta' => 1.0]]);
            $check($fixture, $model, $root['author_identity_id']);
        } finally {
            foreach ($old as $key => $value) putenv($value === false ? $key : "$key=$value");
            $_COOKIE = $cookies;
            foreach ($links as $link) if (is_link($fixture->root . '/' . $link)) unlink($fixture->root . '/' . $link);
            $fixture->remove();
        }
    }
}
