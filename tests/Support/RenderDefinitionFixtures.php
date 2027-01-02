<?php

declare(strict_types=1);

/**
 * Row fixtures for the render definitions (render_definitions cycle): every branch of the board's list
 * row and card row, with the pieces they include. Dates are years old, so the short date and the heat
 * never depend on when the test runs.
 *
 * Each case: partial path, data passed to it, and whether the π layer is on.
 */
final class RenderDefinitionFixtures
{
    /** @return array<string, array{partial: string, data: array<string, mixed>, layer: bool, flags?: array<string, string>}> */
    public static function cases(): array
    {
        $page = [
            'eventSupportEnabled' => true,
            'eventWhenEnabled' => false,
        ];
        $cases = [];
        foreach (self::threads() as $name => $thread) {
            $cases['row_' . $name] = ['partial' => 'partials/thread_row.php', 'data' => $page + ['thread' => $thread], 'layer' => false];
            $cases['card_' . $name] = ['partial' => 'partials/thread_card.php', 'data' => $page + ['thread' => $thread], 'layer' => false];
        }

        $plain = self::threads()['plain'];
        $tagged = self::threads()['tagged'];
        $cases['row_more_line_pi_on'] = ['partial' => 'partials/thread_row.php', 'data' => $page + ['thread' => $tagged, 'rowMoreLine' => true], 'layer' => true];
        $cases['row_more_line_pi_off'] = ['partial' => 'partials/thread_row.php', 'data' => $page + ['thread' => $tagged, 'rowMoreLine' => true], 'layer' => false];
        $cases['card_more_line_pi_on'] = ['partial' => 'partials/thread_card.php', 'data' => $page + ['thread' => $tagged, 'rowMoreLine' => true], 'layer' => true];
        $cases['row_music_bare'] = ['partial' => 'partials/thread_row.php', 'data' => $page + [
            'thread' => ['body_preview' => "Fresh verse\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ"] + $plain,
            'rowBare' => true,
            'rowPlayer' => '<div class="media-embed">player</div>',
            'rowPlayerLink' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'rowAction' => '<button type="button">Play next</button>',
            'rowAdvancedSource' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ], 'layer' => false];
        $cases['row_music_source_empty'] = ['partial' => 'partials/thread_row.php', 'data' => $page + [
            'thread' => $plain, 'rowBare' => true, 'rowAdvancedSource' => '',
        ], 'layer' => false];
        $cases['row_events_off'] = ['partial' => 'partials/thread_row.php', 'data' => ['eventSupportEnabled' => false, 'eventWhenEnabled' => false, 'thread' => self::threads()['event']], 'layer' => false];
        $cases['card_event_when'] = ['partial' => 'partials/thread_card.php', 'data' => ['eventSupportEnabled' => true, 'eventWhenEnabled' => true, 'thread' => self::threads()['event']], 'layer' => false];
        $cases['card_labels_pinned'] = ['partial' => 'partials/thread_card.php', 'data' => $page + [
            'thread' => $tagged, 'showLabels' => true, 'showPinnedMarker' => true,
        ], 'layer' => false];
        $cases['card_full_text'] = ['partial' => 'partials/thread_card.php', 'data' => $page + [
            'thread' => ['root_post_body' => "First line\n\nSecond paragraph", 'root_post_body_format' => null] + $plain, 'fullText' => true,
        ], 'layer' => false];
        $cases['card_full_text_retracted'] = ['partial' => 'partials/thread_card.php', 'data' => $page + [
            'thread' => ['root_post_body' => 'Gone', 'retracted_at' => '2024-03-04T00:00:00Z'] + $plain, 'fullText' => true,
        ], 'layer' => false];
        $cases['row_pending_chip_flag_off'] = ['partial' => 'partials/thread_row.php', 'data' => $page + ['thread' => self::threads()['pending']], 'layer' => false, 'flags' => ['FORUM_PENDING_CHIP_APPROVAL_ENABLED' => '0']];
        $cases['card_pending_chip_flag_off'] = ['partial' => 'partials/thread_card.php', 'data' => $page + ['thread' => self::threads()['pending']], 'layer' => false, 'flags' => ['FORUM_PENDING_CHIP_APPROVAL_ENABLED' => '0']];
        $media = ['thread' => self::threads()['media_preview'], 'mediaEmbedsEnabled' => true] + $page;
        $cases['card_media_embeds_on'] = ['partial' => 'partials/thread_card.php', 'data' => $media, 'layer' => false, 'flags' => ['FORUM_MEDIA_EMBEDS_ENABLED' => '1']];
        $cases['row_media_embeds_on'] = ['partial' => 'partials/thread_row.php', 'data' => $media + ['rowPlayer' => '<div class="media-embed">player</div>', 'rowPlayerLink' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'rowBare' => true], 'layer' => false, 'flags' => ['FORUM_MEDIA_EMBEDS_ENABLED' => '1']];
        $cases['thumbnail_srcset'] = ['partial' => 'partials/row_thumbnail.php', 'data' => [
            'thumbnail' => ['src' => '/images/a.jpg', 'srcset' => '/images/a.jpg 1x, /images/a@2x.jpg 2x', 'width' => 120, 'height' => 90], 'href' => '/threads/t-1',
        ], 'layer' => false];
        $cases['thumbnail_plain'] = ['partial' => 'partials/row_thumbnail.php', 'data' => [
            'thumbnail' => ['src' => '/images/"b".jpg', 'srcset' => null, 'width' => 64, 'height' => 64], 'href' => '/threads/t-2',
        ], 'layer' => false];
        // Forte's board row draws from compact list data (ForteThreadList::rows), not board rows.
        $forteRow = ['id' => 'thread-1', 'title' => 'A plain title', 'author' => 'ilya', 'date' => '2024-03-03T12:00:00Z', 'replies' => 3, 'score' => -2, 'tags' => ['general', 'meta']];
        $forte = static fn (array $row, bool $selected, bool $tabStop): array => [
            'row' => $row, 'href' => '/forte?sort=date&dir=desc&selected=' . $row['id'],
            'tagList' => implode(',', $row['tags']), 'selected' => $selected, 'tabStop' => $tabStop,
        ];
        $cases['forte_row_plain'] = ['partial' => 'partials/forte_row.php', 'data' => $forte($forteRow, false, false), 'layer' => false];
        $cases['forte_row_selected'] = ['partial' => 'partials/forte_row.php', 'data' => $forte($forteRow, true, true), 'layer' => false];
        $cases['forte_row_escaping'] = ['partial' => 'partials/forte_row.php', 'data' => $forte([
            'id' => 'thread-"2"', 'title' => 'Tom & "Jerry" <b>', 'author' => "O'Brien <i>", 'date' => 'not a date', 'replies' => 0, 'score' => 0, 'tags' => ['a&b'],
        ], false, true), 'layer' => false];
        $cases['forte_row_positioned'] = ['partial' => 'partials/forte_row.php', 'data' => $forte($forteRow, false, false) + ['position' => 9001, 'setSize' => 14903], 'layer' => false];
        $cases['forte_row_no_tags'] = ['partial' => 'partials/forte_row.php', 'data' => $forte(['tags' => [], 'date' => ''] + $forteRow, false, false), 'layer' => false];
        $cases['event_time_range'] = ['partial' => 'partials/event_block.php', 'data' => [
            'eventSupportEnabled' => true, 'eventWhenEnabled' => true, 'showEventTimeRange' => true,
            'thread' => self::threads()['event'] + ['event_end_time' => '21:30'],
        ], 'layer' => false];
        $cases['event_link_not_http'] = ['partial' => 'partials/event_block.php', 'data' => [
            'eventSupportEnabled' => true, 'thread' => ['event_link' => 'javascript:alert(1)'] + self::threads()['event'],
        ], 'layer' => false];

        // Recent and Inbox rows (offline_public_navigation): items as RecentPageController::present() returns them.
        foreach (self::recentItems() as $name => $item) {
            $cases['recent_' . $name] = ['partial' => 'partials/recent_entry.php', 'data' => ['item' => $item], 'layer' => false];
        }
        $cases['recent_pending_chip_flag_off'] = ['partial' => 'partials/recent_entry.php', 'data' => ['item' => self::recentItems()['pending']], 'layer' => false, 'flags' => ['FORUM_PENDING_CHIP_APPROVAL_ENABLED' => '0']];

        return $cases;
    }

    /** @return array<string, array<string, mixed>> Recent rows: a new thread, replies, and their edge cases */
    public static function recentItems(): array
    {
        $author = [
            'author_label' => 'mouse', 'author_profile_slug' => 'mouse-slug', 'author_username_token' => 'mouse',
            'author_is_approved' => 1, 'attribution_counted' => 1, 'ported_from' => null, 'ported_created_at' => null,
        ];
        $thread = $author + [
            'post_id' => 'thread-20240303-aaaa', 'thread_id' => 'thread-20240303-aaaa', 'created_at' => '2024-03-03T12:00:00Z',
            'is_reply' => false, 'continues_thread' => false, 'href' => '/threads/thread-20240303-aaaa',
            'thread_href' => '/threads/thread-20240303-aaaa', 'context_id' => 'thread-20240303-aaaa',
            'context_title' => 'A plain title', 'excerpt' => 'Some words that add something beyond the title.',
        ];
        $reply = ['post_id' => 'reply-20240304-bbbb', 'created_at' => '2024-03-04T08:05:00Z', 'is_reply' => true,
            'href' => '/threads/thread-20240303-aaaa#post-reply-20240304-bbbb', 'excerpt' => 'A reply & its <text>'] + $thread;

        return [
            'thread' => $thread,
            'thread_excerpt_is_title' => ['excerpt' => 'A plain title'] + $thread,
            'thread_no_excerpt' => ['excerpt' => ''] + $thread,
            'thread_escaping' => ['context_title' => 'Tom & "Jerry" <b>', 'excerpt' => "It's <i>here</i>"] + $thread,
            'thread_thumbnail' => ['thumbnail' => ['src' => '/images/t.jpg', 'srcset' => null, 'width' => 80, 'height' => 60]] + $thread,
            'reply' => $reply,
            'reply_continues' => ['continues_thread' => true] + $reply,
            'reply_empty_text' => ['excerpt' => ''] + $reply,
            'reply_unavailable_thread' => ['context_id' => null, 'context_title' => 'Unavailable thread', 'thread_href' => null, 'href' => '/posts/reply-20240304-bbbb'] + $reply,
            'reply_thumbnail' => ['thumbnail' => ['src' => '/images/r.jpg', 'srcset' => '/images/r.jpg 1x, /images/r@2x.jpg 2x', 'width' => 120, 'height' => 90]] + $reply,
            'reply_no_created_at' => ['created_at' => null] + $reply,
            'ported' => ['ported_from' => 'https://news.ycombinator.com/item?id=123', 'author_label' => 'pg on Hacker News', 'ported_created_at' => '2022-01-02T03:04:05Z'] + $thread,
            'unsigned' => ['attribution_counted' => 0, 'author_label' => 'guest-ish'] + $reply,
            'no_profile' => ['author_profile_slug' => '', 'author_label' => ''] + $reply,
            'pending' => ['author_is_approved' => 0] + $reply,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function threads(): array
    {
        $base = [
            'root_post_id' => 'thread-20240303-aaaa',
            'subject' => 'A plain title',
            'body_preview' => 'Some words that add something beyond the title.',
            'body_format' => null,
            'reply_count' => 0,
            'root_post_created_at' => '2024-03-03T12:00:00Z',
            'last_activity_at' => '2024-03-03T12:00:00Z',
            'author_label' => 'mouse',
            'author_profile_slug' => 'mouse-slug',
            'author_username_token' => 'mouse',
            'author_is_approved' => 1,
            'attribution_counted' => 1,
            'thread_labels' => [],
            'board_tags' => [],
            'score_total' => 0,
        ];

        return [
            'plain' => $base,
            'one_reply' => ['reply_count' => 1] + $base,
            'replies' => ['reply_count' => 12, 'last_activity_at' => '2023-11-30T23:59:59Z', 'root_post_created_at' => '2023-11-01T08:05:00Z'] + $base,
            'excerpt_is_title' => ['body_preview' => '  A plain title  '] + $base,
            'untitled' => ['subject' => '', 'body_preview' => "Ünïcode body: «quoted» & <tags> that runs long enough to be trimmed into a title well before it ends, really"] + $base,
            'escaping' => ['subject' => 'Tom & "Jerry" <b>', 'body_preview' => "It's <i>here</i> & there"] + $base,
            'image' => ['body_preview' => "Image-v1: sha256-abc 640x480 image/jpeg\nPhoto-Camera: Pixel\nPhoto-Taken: 2024\nA caption after the photo"] + $base,
            'thumbnail' => ['thumbnail' => ['src' => '/images/t.jpg', 'srcset' => null, 'width' => 80, 'height' => 60]] + $base,
            'pledge' => ['pledge_campaign' => ['status' => 'open', 'pledged' => '40', 'goal' => '100', 'unit' => 'USD'], 'body_preview' => "goal: 100 USD\nHelp us print zines"] + $base,
            'pledge_goal_reached' => ['pledge_campaign' => ['status' => 'goal_reached', 'pledged' => '120', 'goal' => '100', 'unit' => ''], 'body_preview' => 'Help'] + $base,
            'pledge_complete' => ['pledge_campaign' => ['status' => 'complete', 'pledged' => '5', 'goal' => '5', 'unit' => 'zines'], 'body_preview' => 'Done'] + $base,
            'retracted' => ['retracted_at' => '2024-03-04T00:00:00Z'] + $base,
            'ported' => ['ported_from' => 'https://news.ycombinator.com/item?id=123', 'author_label' => 'pg on Hacker News', 'ported_created_at' => '2022-01-02T03:04:05Z'] + $base,
            'unsigned' => ['attribution_counted' => 0, 'author_label' => 'guest-ish'] + $base,
            'no_profile' => ['author_profile_slug' => '', 'author_label' => ''] + $base,
            'pending' => ['author_is_approved' => 0] + $base,
            'event' => ['event_date' => '2024-04-01', 'event_end_date' => '2024-04-02', 'event_time' => '19:00', 'event_location' => 'Room 4-231', 'event_link' => 'https://example.com/e?a=1&b=2', 'event_when' => 'next Monday at 7'] + $base,
            'event_bare' => ['event_date' => '2024-04-01'] + $base,
            'tagged' => ['thread_labels' => ['pinned', 'like'], 'board_tags' => ['music', 'general', 'Zines'], 'score_total' => 7, 'last_activity_at' => null] + $base,
            'media_preview' => ['subject' => '', 'body_preview' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'] + $base,
        ];
    }

    /** Renders one case through today's renderer, with its π layer and flags. */
    public static function render(string $templateRoot, array $case): string
    {
        $old = [];
        foreach ($case['flags'] ?? [] as $flag => $value) {
            $old[$flag] = getenv($flag);
            putenv($flag . '=' . $value);
        }
        try {
            $renderer = new \ForumRewrite\View\TemplateRenderer($templateRoot);
            // The renderer sets the layer from its flag, so the case's layer goes on after it.
            \ForumRewrite\View\LayerSetting::activate($case['layer']);

            return $renderer->renderFragment($case['partial'], $case['data']);
        } finally {
            \ForumRewrite\View\LayerSetting::activate(false);
            foreach ($old as $flag => $value) {
                putenv($value === false ? $flag : $flag . '=' . $value);
            }
        }
    }
}
