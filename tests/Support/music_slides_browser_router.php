<?php

declare(strict_types=1);

$root = getenv('MUSIC_SLIDES_BROWSER_ROOT');
if (PHP_SAPI !== 'cli-server' || !$root) { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/autoload.php';
putenv('FORUM_SITE_ID=mitrapclub');
putenv('FORUM_MEDIA_EMBEDS_ENABLED=true');
putenv('FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED=true');
putenv('FORUM_MEDIA_EMBEDS_POSTERS_ENABLED=true');
putenv('FORUM_APPROVED_MEMBERS_ONLY=false');
(new \ForumRewrite\Host\FrontController($root, $root . '/repository', $root . '/read.sqlite3', $root . '/static'))
    ->handle($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_COOKIE);
