<?php

declare(strict_types=1);

// Serves the instance from layer_switch_browser_fixture.php with the layered interface on.
$root = getenv('LAYER_SWITCH_BROWSER_ROOT');
if (PHP_SAPI !== 'cli-server' || !$root) { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';
putenv('FORUM_SITE_ID=mitrapclub');
putenv('FORUM_LAYERED_INTERFACE_ENABLED=true');
putenv('FORUM_POST_RECORDS_ENABLED=true');
putenv('FORUM_IMAGE_CONTENT_ENABLED=true');
putenv('FORUM_EVENT_SUPPORT_ENABLED=true');
putenv('FORUM_CALENDAR_FEED_ENABLED=true');
if (($_SERVER['HTTP_X_LAYER_TEST_OFF'] ?? '') === '1') putenv('FORUM_LAYERED_INTERFACE_ENABLED=false');
if (($_SERVER['HTTP_X_LAYER_TEST_SITE'] ?? '') === 'zenmemes') putenv('FORUM_SITE_ID=zenmemes');
putenv('FORUM_APPROVED_MEMBERS_ONLY=false');
(new \ForumRewrite\Host\FrontController($root, $root . '/repository', $root . '/read.sqlite3', $root . '/static'))
    ->handle($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_COOKIE);
