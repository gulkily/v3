<?php
// Prints two rendered audio players for tests/browser/post_audio_player.mjs.
require __DIR__ . '/../../autoload.php';
\ForumRewrite\View\MediaEmbedRenderer::$audioEnabled = true;
$r = new \ForumRewrite\View\MediaEmbedRenderer();
$ref = \ForumRewrite\Audio\AudioInspector::inspect(__DIR__ . '/../fixtures/audio/cbr.mp3', 'First');
echo $r->renderAudio($ref), $r->renderAudio(['title' => 'Second'] + $ref);
