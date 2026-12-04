<?php

declare(strict_types=1);
// Router for tests/browser/audio_end_to_end.mjs: the image browser fixture's instance with audio on.
if (PHP_SAPI !== 'cli-server' || !getenv('IMAGE_TEST_ROOT')) { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';
$root = getenv('IMAGE_TEST_ROOT');
putenv('FORUM_AUDIO_CONTENT_ENABLED=true');
putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
putenv('FORUM_SITE_ID=' . (getenv('AUDIO_TEST_SITE') ?: 'zenmemes'));
(new \ForumRewrite\Host\FrontController($root, $root . '/repository', $root . '/read.sqlite3', $root . '/static'))
    ->handle($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_COOKIE);
