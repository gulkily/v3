<?php

declare(strict_types=1);

namespace ForumRewrite\Support\FeatureFlags;

final class FeatureFlagRegistry
{
    // Only definitions are immutable. The evaluator resolves current settings on every call.
    /** @var list<FeatureFlagDefinition>|null */
    private ?array $definitions = null;
    /** @var array<string, FeatureFlagDefinition>|null */
    private ?array $definitionsByKey = null;

    public const COLLAPSE_SAME_AUTHOR_POSTS_ENABLED = 'FORUM_COLLAPSE_SAME_AUTHOR_POSTS_ENABLED';
    public const SPEAKER_BYLINE_ENABLED = 'FORUM_SPEAKER_BYLINE_ENABLED';
    public const IMAGE_BACKUP_ENABLED = 'FORUM_IMAGE_BACKUP_ENABLED';
    public const TEXT_BACKUP_ENABLED = 'FORUM_TEXT_BACKUP_ENABLED';
    public const LIST_THUMBNAILS_ENABLED = 'FORUM_LIST_THUMBNAILS_ENABLED';
    public const IMAGE_GALLERY_ENABLED = 'FORUM_IMAGE_GALLERY_ENABLED';
    public const IMAGE_CONTENT_ENABLED = 'FORUM_IMAGE_CONTENT_ENABLED';
    public const AUDIO_CONTENT_ENABLED = 'FORUM_AUDIO_CONTENT_ENABLED';
    public const IMAGE_DIRECT_SERVING_ENABLED = 'FORUM_IMAGE_DIRECT_SERVING_ENABLED';
    public const PRIVATE_MESSAGES_ENABLED = 'FORUM_PRIVATE_MESSAGES_ENABLED';
    public const PRIVATE_MESSAGE_CACHE_ENABLED = 'FORUM_PRIVATE_MESSAGE_CACHE_ENABLED';
    public const PRIVATE_MESSAGE_TIMES_ENABLED = 'FORUM_PRIVATE_MESSAGE_TIMES_ENABLED';
    public const UNICODE_AUTHORED_TEXT = 'FORUM_UNICODE_AUTHORED_TEXT';
    public const EMOJI_AUTHORED_TEXT = 'FORUM_EMOJI_AUTHORED_TEXT';
    public const EVENT_SUPPORT_ENABLED = 'FORUM_EVENT_SUPPORT_ENABLED';
    public const EVENT_WHEN_ENABLED = 'FORUM_EVENT_WHEN_ENABLED';
    public const CALENDAR_FEED_ENABLED = 'FORUM_CALENDAR_FEED_ENABLED';
    public const HASHTAG_SELF_TAGS_ENABLED = 'FORUM_HASHTAG_SELF_TAGS_ENABLED';
    public const APP_VERSION_NOTIFICATION = 'FORUM_APP_VERSION_NOTIFICATION';
    public const THREAD_DENSITY_TOGGLE_ENABLED = 'FORUM_THREAD_DENSITY_TOGGLE_ENABLED';
    public const LAYERED_INTERFACE_ENABLED = 'FORUM_LAYERED_INTERFACE_ENABLED';
    public const READING_MARGINS_ENABLED = 'FORUM_READING_MARGINS_ENABLED';
    public const DRAGGABLE_WINDOWS_ENABLED = 'FORUM_DRAGGABLE_WINDOWS_ENABLED';
    public const OPEN_BESIDE_ENABLED = 'FORUM_OPEN_BESIDE_ENABLED';
    public const BESIDE_STACK_ENABLED = 'FORUM_BESIDE_STACK_ENABLED';
    public const GUESTBOOK_ENABLED = 'FORUM_GUESTBOOK_ENABLED';
    public const BACKLOG_ENABLED = 'FORUM_BACKLOG_ENABLED';
    public const ZEN_STRIP_ENABLED = 'FORUM_ZEN_STRIP_ENABLED';
    public const DISCOVERIES_HOME_ENABLED = 'FORUM_DISCOVERIES_HOME_ENABLED';
    public const AGENT_CHECKIN_ENABLED = 'FORUM_AGENT_CHECKIN_ENABLED';
    public const TITLE_DIRECTIVE_ENABLED = 'FORUM_TITLE_DIRECTIVE_ENABLED';
    public const TITLE_DIRECTIVE_APPROVED_MEMBERS = 'FORUM_TITLE_DIRECTIVE_APPROVED_MEMBERS';
    public const POST_AUTHOR_DIRECTIVE_ENABLED = 'FORUM_POST_AUTHOR_DIRECTIVE_ENABLED';
    public const INBOX_ENABLED = 'FORUM_INBOX_ENABLED';
    public const TAG_UNLOCKS_ENABLED = 'FORUM_TAG_UNLOCKS_ENABLED';
    public const QDB_QUEUE_ENABLED = 'FORUM_QDB_QUEUE_ENABLED';
    public const DEPLOY_HEADER_PROMPT_ENABLED = 'FORUM_DEPLOY_HEADER_PROMPT_ENABLED';
    public const DEPLOY_PREBUILD_ENABLED = 'FORUM_DEPLOY_PREBUILD_ENABLED';
    public const OPERATOR_COCKPIT_ENABLED = 'FORUM_OPERATOR_COCKPIT_ENABLED';
    public const INSTANCE_IMPORT_PAGE_ENABLED = 'FORUM_INSTANCE_IMPORT_PAGE_ENABLED';
    public const AGENT_PROMPT_ENABLED = 'FORUM_AGENT_PROMPT_ENABLED';
    public const ENGAGIFY_PASSWORD_NEWSLETTER = 'FORUM_ENGAGIFY_PASSWORD_NEWSLETTER';
    public const ZALGO_THEME_ENABLED = 'FORUM_ZALGO_THEME_ENABLED';
    public const VAPORGEIST_THEME_ENABLED = 'FORUM_VAPORGEIST_THEME_ENABLED';
    public const MEDIA_EMBEDS_ENABLED = 'FORUM_MEDIA_EMBEDS_ENABLED';
    public const MEDIA_EMBEDS_INLINE_PLAYER_ENABLED = 'FORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED';
    public const MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED = 'FORUM_MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED';
    public const MEDIA_EMBEDS_POSTERS_ENABLED = 'FORUM_MEDIA_EMBEDS_POSTERS_ENABLED';
    public const MUSIC_SLIDES_ENABLED = 'FORUM_MUSIC_SLIDES_ENABLED';
    public const POST_LOCATION_ENABLED = 'FORUM_POST_LOCATION_ENABLED';
    public const MUSIC_QUEUE_ENABLED = 'FORUM_MUSIC_QUEUE_ENABLED';
    public const TAG_LINKS_ENABLED = 'FORUM_TAG_LINKS_ENABLED';
    public const POST_MARKDOWN_ENABLED = 'FORUM_POST_MARKDOWN_ENABLED';
    public const STATIC_PROFILE_PAGES_ENABLED = 'FORUM_STATIC_PROFILE_PAGES_ENABLED';
    public const STATIC_DETAIL_PAGES_ENABLED = 'FORUM_STATIC_DETAIL_PAGES_ENABLED';
    public const DEDALUS_AGENT_REPLIES_ENABLED = 'DEDALUS_AGENT_REPLIES_ENABLED';
    public const DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED = 'DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED';
    public const AGENT_RESPONSE_REQUESTS_ENABLED = 'AGENT_RESPONSE_REQUESTS_ENABLED';
    public const LLM_CONVERSATION_RECORDING_ENABLED = 'LLM_CONVERSATION_RECORDING_ENABLED';
    public const LLM_CONVERSATION_UI_ENABLED = 'LLM_CONVERSATION_UI_ENABLED';
    public const APPROVED_MEMBERS_ONLY = 'FORUM_APPROVED_MEMBERS_ONLY';
    public const ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL = 'FORUM_ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL';
    public const PRIVATE_KEY_ACCESS_ENFORCED = 'FORUM_PRIVATE_KEY_ACCESS_ENFORCED';
    public const AUTOMATIC_GUEST_KEYPAIR_ENABLED = 'FORUM_AUTOMATIC_GUEST_KEYPAIR_ENABLED';
    public const USERNAME_CHANGES_ENABLED = 'FORUM_USERNAME_CHANGES_ENABLED';
    public const COMPOSE_CHOOSE_NAME_ENABLED = 'FORUM_COMPOSE_CHOOSE_NAME_ENABLED';
    public const VERIFIED_ATTRIBUTION = 'FORUM_VERIFIED_ATTRIBUTION';
    public const FASTMOD_AUTOMATIC_TAGGING_ENABLED = 'FASTMOD_AUTOMATIC_TAGGING_ENABLED';
    public const FASTMOD_DATABASE_ENABLED = 'FASTMOD_DATABASE_ENABLED';
    public const FAST_SCORING_ENABLED = 'FAST_SCORING_ENABLED';
    public const FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED = 'FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED';
    public const POST_RECORDS_ENABLED = 'FORUM_POST_RECORDS_ENABLED';
    public const PENDING_CHIP_APPROVAL_ENABLED = 'FORUM_PENDING_CHIP_APPROVAL_ENABLED';
    public const USAGE_REPORTS_ENABLED = 'FORUM_USAGE_REPORTS_ENABLED';
    public const VISIT_HISTORY_ENABLED = 'FORUM_VISIT_HISTORY_ENABLED';
    public const PUSH_ENABLED = 'FORUM_PUSH_ENABLED';
    public const OWA_RESUME_ENABLED = 'FORUM_OWA_RESUME_ENABLED';
    public const THREAD_ACTIVITY_DRAWER_ENABLED = 'FORUM_THREAD_ACTIVITY_DRAWER_ENABLED';
    public const PLEDGES_ENABLED = 'FORUM_PLEDGES_ENABLED';
    public const THREAD_PORT_ENABLED = 'FORUM_THREAD_PORT_ENABLED';
    public const INSTAGRAM_CLIP_ENABLED = 'FORUM_INSTAGRAM_CLIP_ENABLED';
    public const THREAD_PORT_GUESTS_ENABLED = 'FORUM_THREAD_PORT_GUESTS_ENABLED';
    public const SESSION_KEY_BOOTSTRAP_ENABLED = 'FORUM_SESSION_KEY_BOOTSTRAP_ENABLED';
    public const SESSION_KEY_BOOTSTRAP_HTTP_ENABLED = 'FORUM_SESSION_KEY_BOOTSTRAP_HTTP_ENABLED';
    public const WWW_REDIRECT_ENABLED = 'FORUM_WWW_REDIRECT_ENABLED';
    public const FAST_NAVIGATION_ENABLED = 'FORUM_FAST_NAVIGATION_ENABLED';
    public const NEXT_PAGE_PREFETCH_ENABLED = 'FORUM_NEXT_PAGE_PREFETCH_ENABLED';
    public const LOADING_INDICATOR_ENABLED = 'FORUM_LOADING_INDICATOR_ENABLED';
    public const NAV_CACHED_COPY_ENABLED = 'FORUM_NAV_CACHED_COPY_ENABLED';
    public const OWA_INSTANT_LAUNCH_ENABLED = 'FORUM_OWA_INSTANT_LAUNCH_ENABLED';
    public const THREE_TAPS_ENABLED = 'FORUM_THREE_TAPS_ENABLED';
    public const PACK_FONTS_ENABLED = 'FORUM_PACK_FONTS_ENABLED';
    public const TOYS_ENABLED = 'FORUM_TOYS_ENABLED';
    public const TOY_DATA_ENABLED = 'FORUM_TOY_DATA_ENABLED';
    public const OFFLINE_RECENT_ENABLED = 'FORUM_OFFLINE_RECENT_ENABLED';
    public const OFFLINE_IMAGES_ENABLED = 'FORUM_OFFLINE_IMAGES_ENABLED';
    public const PAGE_TIMING_ENABLED = 'FORUM_PAGE_TIMING_ENABLED';
    public const THEME_MENU_ENABLED = 'FORUM_THEME_MENU_ENABLED';
    public const POLLYANNA_MESSAGES_ENABLED = 'FORUM_POLLYANNA_MESSAGES_ENABLED';

    /** Stable UI order, independent of definition insertion order. See CONTRIBUTING.md. */
    public const PRESENTATION_ORDER = [
        'ACCESS' => [self::PRIVATE_MESSAGES_ENABLED, self::PRIVATE_KEY_ACCESS_ENFORCED, self::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL,
            self::APPROVED_MEMBERS_ONLY, self::AUTOMATIC_GUEST_KEYPAIR_ENABLED, self::USERNAME_CHANGES_ENABLED, self::COMPOSE_CHOOSE_NAME_ENABLED,
            self::VERIFIED_ATTRIBUTION, self::SESSION_KEY_BOOTSTRAP_ENABLED, self::SESSION_KEY_BOOTSTRAP_HTTP_ENABLED, self::WWW_REDIRECT_ENABLED],
        'AUTHORING' => [self::IMAGE_CONTENT_ENABLED, self::IMAGE_DIRECT_SERVING_ENABLED, self::LIST_THUMBNAILS_ENABLED, self::IMAGE_GALLERY_ENABLED, self::OFFLINE_IMAGES_ENABLED, self::INSTAGRAM_CLIP_ENABLED, self::AUDIO_CONTENT_ENABLED, self::UNICODE_AUTHORED_TEXT,
            self::EMOJI_AUTHORED_TEXT, self::EVENT_SUPPORT_ENABLED, self::EVENT_WHEN_ENABLED,
            self::CALENDAR_FEED_ENABLED, self::HASHTAG_SELF_TAGS_ENABLED, self::POLLYANNA_MESSAGES_ENABLED],
        'EXPERIENCE' => [self::APP_VERSION_NOTIFICATION, self::THREAD_DENSITY_TOGGLE_ENABLED, self::LAYERED_INTERFACE_ENABLED,
            self::TITLE_DIRECTIVE_ENABLED, self::TITLE_DIRECTIVE_APPROVED_MEMBERS, self::POST_AUTHOR_DIRECTIVE_ENABLED, self::INBOX_ENABLED,
            self::DEPLOY_HEADER_PROMPT_ENABLED, self::DEPLOY_PREBUILD_ENABLED, self::OPERATOR_COCKPIT_ENABLED, self::INSTANCE_IMPORT_PAGE_ENABLED, self::ENGAGIFY_PASSWORD_NEWSLETTER,
            self::ZALGO_THEME_ENABLED, self::VAPORGEIST_THEME_ENABLED, self::PRIVATE_MESSAGE_CACHE_ENABLED, self::PRIVATE_MESSAGE_TIMES_ENABLED,
            self::TAG_UNLOCKS_ENABLED, self::AGENT_PROMPT_ENABLED, self::AGENT_CHECKIN_ENABLED,
            self::READING_MARGINS_ENABLED, self::DRAGGABLE_WINDOWS_ENABLED, self::OPEN_BESIDE_ENABLED, self::BESIDE_STACK_ENABLED, self::GUESTBOOK_ENABLED, self::ZEN_STRIP_ENABLED, self::DISCOVERIES_HOME_ENABLED, self::POST_RECORDS_ENABLED,
            self::PENDING_CHIP_APPROVAL_ENABLED, self::USAGE_REPORTS_ENABLED, self::VISIT_HISTORY_ENABLED, self::PLEDGES_ENABLED, self::THREAD_PORT_ENABLED, self::THREAD_PORT_GUESTS_ENABLED,
            self::FAST_NAVIGATION_ENABLED, self::NAV_CACHED_COPY_ENABLED, self::NEXT_PAGE_PREFETCH_ENABLED, self::LOADING_INDICATOR_ENABLED, self::QDB_QUEUE_ENABLED, self::BACKLOG_ENABLED, self::PUSH_ENABLED, self::OWA_RESUME_ENABLED, self::OWA_INSTANT_LAUNCH_ENABLED, self::THREE_TAPS_ENABLED,
            self::PACK_FONTS_ENABLED, self::PAGE_TIMING_ENABLED, self::TOYS_ENABLED, self::TOY_DATA_ENABLED, self::OFFLINE_RECENT_ENABLED, self::THEME_MENU_ENABLED],
        'RENDERING' => [self::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED, self::SPEAKER_BYLINE_ENABLED, self::STATIC_DETAIL_PAGES_ENABLED, self::STATIC_PROFILE_PAGES_ENABLED,
            self::MEDIA_EMBEDS_ENABLED, self::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED, self::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED, self::MEDIA_EMBEDS_POSTERS_ENABLED, self::MUSIC_SLIDES_ENABLED, self::MUSIC_QUEUE_ENABLED, self::POST_LOCATION_ENABLED, self::POST_MARKDOWN_ENABLED, self::TAG_LINKS_ENABLED,
            self::THREAD_ACTIVITY_DRAWER_ENABLED],
        'BACKUP' => [self::IMAGE_BACKUP_ENABLED, self::TEXT_BACKUP_ENABLED],
        'FASTMOD' => [self::FASTMOD_DATABASE_ENABLED, self::FAST_SCORING_ENABLED, self::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED,
            self::FASTMOD_AUTOMATIC_TAGGING_ENABLED],
        'DEDALUS' => [self::DEDALUS_AGENT_REPLIES_ENABLED, self::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED,
            self::AGENT_RESPONSE_REQUESTS_ENABLED],
        'LLM' => [self::LLM_CONVERSATION_RECORDING_ENABLED, self::LLM_CONVERSATION_UI_ENABLED],
    ];

    /** @param list<FeatureFlagState> $flags @return array<string, list<FeatureFlagState>> */
    public function presentationGroups(array $flags): array
    {
        $groups = [];
        foreach ($flags as $flag) {
            $groups[$flag->definition->groupKey()][$flag->definition->key] = $flag;
        }
        $ordered = [];
        foreach (self::PRESENTATION_ORDER as $group => $keys) {
            if (!isset($groups[$group])) continue;
            $ordered[$group] = [];
            foreach ($keys as $key) {
                if (!isset($groups[$group][$key])) continue;
                $ordered[$group][] = $groups[$group][$key];
                unset($groups[$group][$key]);
            }
            // Keep unexpected entries visible at the end; completeness is enforced by tests.
            array_push($ordered[$group], ...array_values($groups[$group]));
            unset($groups[$group]);
        }
        foreach ($groups as $group => $entries) $ordered[$group] = array_values($entries);
        return $ordered;
    }

    /**
     * Flags released on the newest release date or the day before, newest first,
     * then in presentation order. Counted from the newest release rather than
     * today, so the list is never empty after a quiet stretch.
     *
     * @param list<FeatureFlagState> $flags
     * @return list<FeatureFlagState>
     */
    public function recentlyReleased(array $flags): array
    {
        $dated = array_values(array_filter($flags, static fn (FeatureFlagState $flag): bool => $flag->definition->releasedOn !== null));
        if ($dated === []) {
            return [];
        }
        $newest = max(array_map(static fn (FeatureFlagState $flag): string => (string) $flag->definition->releasedOn, $dated));
        $since = (new \DateTimeImmutable($newest))->modify('-1 day')->format('Y-m-d');
        $order = array_flip(array_merge(...array_values(self::PRESENTATION_ORDER)));
        $recent = array_values(array_filter($dated, static fn (FeatureFlagState $flag): bool => $flag->definition->releasedOn >= $since));
        usort($recent, static fn (FeatureFlagState $a, FeatureFlagState $b): int => [$b->definition->releasedOn, $order[$a->definition->key] ?? PHP_INT_MAX]
            <=> [$a->definition->releasedOn, $order[$b->definition->key] ?? PHP_INT_MAX]);

        return $recent;
    }

    /**
     * @return list<FeatureFlagDefinition>
     */
    public function all(): array
    {
        return $this->definitions ??= [
            new FeatureFlagDefinition(
                self::IMAGE_BACKUP_ENABLED,
                'Image backups',
                'Allow image archive downloads, including retained images when attachments are disabled. Stored images are preserved.',
                true,
                self::IMAGE_BACKUP_ENABLED,
                siteMutable: true,
                group: 'BACKUP',
                releasedOn: '2026-10-26',
            ),
            new FeatureFlagDefinition(
                self::TEXT_BACKUP_ENABLED,
                'Text backups',
                'Allow repository and SQLite downloads. Disabling also makes SQLite Viewer and query dialogs unavailable; stored content is preserved.',
                true,
                self::TEXT_BACKUP_ENABLED,
                siteMutable: true,
                group: 'BACKUP',
                releasedOn: '2026-10-26',
            ),
            new FeatureFlagDefinition(
                self::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED,
                'Collapse posts from same author',
                'Group consecutive posts by the same author within 15 minutes in thread views.',
                false,
                self::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-10-21',
            ),
            new FeatureFlagDefinition(
                self::SPEAKER_BYLINE_ENABLED,
                'Speaker byline',
                'When a post opens with a name and a colon on a line of its own ("bfeld:"), show the poster and date under the text.',
                true,
                self::SPEAKER_BYLINE_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-12-30',
            ),
            new FeatureFlagDefinition(
                self::AUDIO_CONTENT_ENABLED,
                'Audio attachments',
                'Allow approved members to attach one MP3 or M4A recording to a post. Off by default.',
                false,
                self::AUDIO_CONTENT_ENABLED,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-12-04',
            ),
            new FeatureFlagDefinition(
                self::IMAGE_CONTENT_ENABLED,
                'Image attachments',
                'Allow approved members to attach JPEG/PNG images. Disabling blocks image delivery and authoring; retained images can still be backed up when image backups are enabled.',
                false,
                self::IMAGE_CONTENT_ENABLED,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-10-13',
            ),
            new FeatureFlagDefinition(
                self::IMAGE_DIRECT_SERVING_ENABLED,
                'Direct image serving',
                'For public boards. The web server answers for images it has served before, without starting the application, so images stay fast when the site is busy. An image address then works for anyone who has it. Nothing is served this way on a members-only board, and turning this off or making the board members-only removes the published copies.',
                false,
                self::IMAGE_DIRECT_SERVING_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::IMAGE_CONTENT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-22',
            ),
            new FeatureFlagDefinition(
                self::LIST_THUMBNAILS_ENABLED,
                'List thumbnails',
                'Show attached-image thumbnails on Board and Recent.',
                true,
                self::LIST_THUMBNAILS_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::IMAGE_CONTENT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-05',
            ),
            new FeatureFlagDefinition(
                self::IMAGE_GALLERY_ENABLED,
                'Image gallery',
                'Show a Gallery page of attached images in the navigation.',
                true,
                self::IMAGE_GALLERY_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::IMAGE_CONTENT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-05',
            ),
            new FeatureFlagDefinition(
                self::PRIVATE_MESSAGES_ENABLED,
                'Private messages',
                'Enable private messaging, including message history, unread status, and history sync. Disabling preserves stored messages. Messages navigation updates here immediately; reload other messaging pages after re-enabling.',
                true,
                self::PRIVATE_MESSAGES_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-10-13',
            ),
            new FeatureFlagDefinition(
                self::PRIVATE_KEY_ACCESS_ENFORCED,
                'Private access needs the account\'s own key',
                'A key reads its account\'s private messages only if it is the account\'s first key, was approved by another of the account\'s keys or by an operator, or was confirmed. Other approved keys still post, but get no messages or message history. Turn off to let every approved key read again; confirmations are kept.',
                true,
                self::PRIVATE_KEY_ACCESS_ENFORCED,
                siteMutable: true,
                requiresEnabledFlag: self::PRIVATE_MESSAGES_ENABLED,
                group: 'ACCESS',
                releasedOn: '2026-11-24',
            ),
            new FeatureFlagDefinition(
                self::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL,
                'Allow members to approve keys for other existing accounts',
                'When disabled, members can approve new usernames and their own additional keys. Only root-approved operators can approve keys for other existing usernames. Existing approvals remain valid.',
                true,
                self::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-10-11',
            ),
            new FeatureFlagDefinition(
                self::APPROVED_MEMBERS_ONLY,
                'Approved members only',
                'Restrict the site to approved members and provide a lobby for unapproved users.',
                false,
                self::APPROVED_MEMBERS_ONLY,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-09-13',
            ),
            new FeatureFlagDefinition(
                self::AUTOMATIC_GUEST_KEYPAIR_ENABLED,
                'Automatic guest keypair',
                'Prepare a browser-local guest keypair for new visitors before their first signed action. Each browser controls whether its public key is published immediately or on first use.',
                false,
                self::AUTOMATIC_GUEST_KEYPAIR_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-10-08',
            ),
            new FeatureFlagDefinition(
                self::USERNAME_CHANGES_ENABLED,
                'Username changes',
                "Warning: Keep disabled on public instances. Renamed keys keep their approval and can appear under another account's username. Turning this off stops new renames and hides rename activity; it does not undo saved names or approvals. Guests can still choose an initial name.",
                false,
                self::USERNAME_CHANGES_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-10-16',
            ),
            new FeatureFlagDefinition(
                self::COMPOSE_CHOOSE_NAME_ENABLED,
                'Choose a name in the composer',
                'A guest can pick a name right under the composer, and from the image and audio notes, without leaving the page. Off: the composer just says "Posting as guest", and naming happens on Account.',
                true,
                self::COMPOSE_CHOOSE_NAME_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-12-19',
            ),
            new FeatureFlagDefinition(
                self::VERIFIED_ATTRIBUTION,
                'Verified attribution',
                'Unsigned posts and votes made after the cutoff stay visible but are marked unverified and do not change scores, post counts or profiles. Turning this on the first time sets the cutoff to now.',
                false,
                self::VERIFIED_ATTRIBUTION,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-10-23',
            ),
            new FeatureFlagDefinition(
                self::SESSION_KEY_BOOTSTRAP_ENABLED,
                'Session key bootstrap',
                'A browser that lost its key but is still signed in gets a new key under the same name. It is approved when the browser matches the one that signed in, and waits for approval otherwise.',
                false,
                self::SESSION_KEY_BOOTSTRAP_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::SESSION_KEY_BOOTSTRAP_HTTP_ENABLED,
                'Session key bootstrap over HTTP',
                'Let sessions over plain HTTP bootstrap keys too. A cookie sent over HTTP can be copied on the network.',
                false,
                self::SESSION_KEY_BOOTSTRAP_HTTP_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::SESSION_KEY_BOOTSTRAP_ENABLED,
                group: 'ACCESS',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::WWW_REDIRECT_ENABLED,
                'Redirect www',
                'Send pages asked for at www.example.com to example.com, so the board has one address and one sign-in. Check that the address without www opens this site before turning this on.',
                false,
                self::WWW_REDIRECT_ENABLED,
                siteMutable: true,
                group: 'ACCESS',
                releasedOn: '2026-12-03',
            ),
            new FeatureFlagDefinition(
                self::UNICODE_AUTHORED_TEXT,
                'Unicode authored text',
                'Allow visible UTF-8 prose in human-authored post subject and body fields.',
                false,
                self::UNICODE_AUTHORED_TEXT,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-06-27',
            ),
            new FeatureFlagDefinition(
                self::EMOJI_AUTHORED_TEXT,
                'Emoji authored text',
                'Allow emoji in human-authored post subject and body fields when Unicode authored text is also enabled.',
                false,
                self::EMOJI_AUTHORED_TEXT,
                siteMutable: true,
                requiresEnabledFlag: self::UNICODE_AUTHORED_TEXT,
                group: 'AUTHORING',
                releasedOn: '2026-07-03',
            ),
            new FeatureFlagDefinition(
                self::EVENT_SUPPORT_ENABLED,
                'Event support',
                'Allow event date, location, and link details on threads and show the calendar.',
                false,
                self::EVENT_SUPPORT_ENABLED,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-10-09',
            ),
            new FeatureFlagDefinition(
                self::EVENT_WHEN_ENABLED,
                'Event phrases',
                'Let posters type when an event happens, such as "next Friday at 7", to fill its date and time, and show their words with the event.',
                false,
                self::EVENT_WHEN_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::EVENT_SUPPORT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-10',
            ),
            new FeatureFlagDefinition(
                self::CALENDAR_FEED_ENABLED,
                'Calendar feed',
                'Publish the calendar as iCal feeds that calendar apps can subscribe to, and offer each event as a file to add to a calendar.',
                true,
                self::CALENDAR_FEED_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::EVENT_SUPPORT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-17',
            ),
            new FeatureFlagDefinition(
                self::HASHTAG_SELF_TAGS_ENABLED,
                'Hashtags tag only at the end',
                'A hashtag tags its thread only on a line of hashtags or at the end of the last line; hashtags in sentences stay links. Off: every hashtag in a new post tags its thread, as before. Existing labels are kept either way.',
                true,
                self::HASHTAG_SELF_TAGS_ENABLED,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-11-20',
            ),
            new FeatureFlagDefinition(
                self::APP_VERSION_NOTIFICATION,
                'App version notification',
                'Show browser-side app version polling and the reload notification banner.',
                true,
                self::APP_VERSION_NOTIFICATION,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-06-27',
            ),
            new FeatureFlagDefinition(
                self::THREAD_DENSITY_TOGGLE_ENABLED,
                'Thread density toggle',
                'Show the Comfortable/Compact thread density menu in the board/tag header. Off by default: the menu has known bugs and crowds the header on mobile.',
                false,
                self::THREAD_DENSITY_TOGGLE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-09-22',
            ),
            new FeatureFlagDefinition(
                self::POLLYANNA_MESSAGES_ENABLED,
                'Pollyanna messages',
                'Accept a pasted Pollyanna signed message or public key in New thread and the post API. A message becomes a thread after its signature is checked. Off refuses them.',
                false,
                self::POLLYANNA_MESSAGES_ENABLED,
                siteMutable: true,
                group: 'AUTHORING',
                releasedOn: '2026-12-31',
            ),
            new FeatureFlagDefinition(
                self::THEME_MENU_ENABLED,
                'Theme menu in the header',
                'Show the theme menu in the header. On by default. Off, people choose a theme in Tools > Preferences.',
                true,
                self::THEME_MENU_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-28',
            ),
            new FeatureFlagDefinition(
                self::TITLE_DIRECTIVE_ENABLED,
                'Title directive in replies',
                'A reply line "title: New name" retitles its thread when the replier is the thread author or an operator. On by default; off leaves the line as plain text.',
                true,
                self::TITLE_DIRECTIVE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-03',
            ),
            new FeatureFlagDefinition(
                self::TITLE_DIRECTIVE_APPROVED_MEMBERS,
                'Title directive for approved members',
                'Let any approved member retitle a thread with a "title:" reply, not only its author or an operator. Off by default; requires Title directive in replies.',
                false,
                self::TITLE_DIRECTIVE_APPROVED_MEMBERS,
                siteMutable: true,
                requiresEnabledFlag: self::TITLE_DIRECTIVE_ENABLED,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-03',
            ),
            new FeatureFlagDefinition(
                self::POST_AUTHOR_DIRECTIVE_ENABLED,
                'Author directive in replies',
                'An operator\'s signed reply line "author: username" moves the guest or unsigned post it replies to onto that approved account. Retracting the reply moves it back. Off by default; off leaves the line as plain text.',
                false,
                self::POST_AUTHOR_DIRECTIVE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-20',
            ),
            new FeatureFlagDefinition(
                self::INBOX_ENABLED,
                'Unread',
                'Show signed-in members an Unread page of replies to their posts and other new posts, plus unread messages for approved members, with Caught up marks shared across their devices. Unread appears on the bar just before Messages. Disabling keeps stored marks.',
                false,
                self::INBOX_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-07',
            ),
            new FeatureFlagDefinition(
                self::TAG_UNLOCKS_ENABLED,
                'Tag unlocks',
                'A thread tag listed in resources/tagsets.txt offers extra tags on its replies; on #issue threads, Resolved and Closed fold a reply to one line. Only approved keys change the state.',
                true,
                self::TAG_UNLOCKS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-12',
            ),
            new FeatureFlagDefinition(
                self::AGENT_PROMPT_ENABLED,
                'Agent prompt',
                'Agent access: the community prompt library at /agent/, Connect your agent at /agent/start/, the "Working for someone" section of /llms.txt and the /agent/setup.txt pointer to it. Off turns off all of them. The QDB profile has none of these for now.',
                true,
                self::AGENT_PROMPT_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-13',
            ),
            new FeatureFlagDefinition(
                self::QDB_QUEUE_ENABLED,
                'QDB quote queue',
                'On qdb, quotes submitted after an operator first switches this on wait on the Queue page until an operator approves them. Operator quotes and news publish at once; older quotes stay listed. Turning it off lists every quote again.',
                false,
                self::QDB_QUEUE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-17',
            ),
            new FeatureFlagDefinition(
                self::DEPLOY_HEADER_PROMPT_ENABLED,
                'Deploy prompt',
                'In a browser that has deployed from Tools → Deploy, check for updates a few seconds after each page load and show Deploy now in the header when the site is behind. Checks reuse a fetch from the last ten minutes. Only root-approved operators can check or deploy.',
                false,
                self::DEPLOY_HEADER_PROMPT_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-10',
            ),
            new FeatureFlagDefinition(
                self::DEPLOY_PREBUILD_ENABLED,
                'Prepare schema updates',
                'When a deploy changes how site data is stored, build the new site data in the background while the site keeps running, then switch on its own. Off: switch first and show the wait page while the site data rebuilds.',
                true,
                self::DEPLOY_PREBUILD_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-09',
            ),
            new FeatureFlagDefinition(
                self::OPERATOR_COCKPIT_ENABLED,
                'Operator cockpit',
                'Show a status annunciator above the Tools launcher: ten modules that light up as warning, caution or to do, each with the command behind its value. The same status is at /tools/status.txt.',
                false,
                self::OPERATOR_COCKPIT_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-01',
            ),
            new FeatureFlagDefinition(
                self::INSTANCE_IMPORT_PAGE_ENABLED,
                'Import page',
                'Offer Tools → Import, where a root-approved operator imports another instance\'s public content, watches it run in the task worker, and resumes or cancels an interrupted import. Same merge rules as ./v3 import-instance.',
                false,
                self::INSTANCE_IMPORT_PAGE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::PRIVATE_MESSAGE_CACHE_ENABLED,
                'Saved message copies',
                'Keep copies of private messages this browser has already read, encrypted with a key the browser cannot export, so conversations open without decrypting them again. Removing the browser identity deletes the copies. Turning this off stops using them; existing copies stay until the identity is removed.',
                false,
                self::PRIVATE_MESSAGE_CACHE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-11',
            ),
            new FeatureFlagDefinition(
                self::PRIVATE_MESSAGE_TIMES_ENABLED,
                'Message times',
                'Let a reader see when each private message was sent. A tap on a message shows its time; the clock button in a conversation shows every time. Preferences has the setting, with Off. The choice stays in their browser. Turning this off removes the button, the setting and the times.',
                true,
                self::PRIVATE_MESSAGE_TIMES_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2027-01-02',
            ),
            new FeatureFlagDefinition(
                self::READING_MARGINS_ENABLED,
                'Reading margins',
                'Show a row of radio buttons at the top of pages; the two checked ones are the text column\'s edges, a click moves the nearer edge, and the header follows a chosen column. The choice stays in their browser and is ignored on phones.',
                false,
                self::READING_MARGINS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-12',
            ),
            new FeatureFlagDefinition(
                self::DRAGGABLE_WINDOWS_ENABLED,
                'Draggable windows',
                'In the Bubblegum theme, give every window a working collapse button, keep a post collapsed after a reload once a reader collapses it, and let desktop readers turn on Float mode to drag windows around. Readers can turn it off in Preferences.',
                false,
                self::DRAGGABLE_WINDOWS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-17',
            ),
            new FeatureFlagDefinition(
                self::OPEN_BESIDE_ENABLED,
                'Open beside',
                'Let desktop readers turn on a Beside mode, on the reading-margins ruler or in Preferences. With it on, a click on a link in a page\'s content opens that page in a pane beside the column when there is room. Off by default for every reader, except on the Tools page, whose links open beside whenever there is room.',
                false,
                self::OPEN_BESIDE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-17',
            ),
            new FeatureFlagDefinition(
                self::BESIDE_STACK_ENABLED,
                'Beside stack',
                'With a reader\'s Beside mode on, add each page opened beside at the bottom of the right column, under the pages already there. Lists, such as the board, tags and search, open on the left instead. Needs Open beside.',
                false,
                self::BESIDE_STACK_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-24',
            ),
            new FeatureFlagDefinition(
                self::GUESTBOOK_ENABLED,
                'Guestbook',
                "Show the site's guestbook thread as a paper book at /guestbook/, with a Sign the book form on the last page. Needs a guestbook thread in the site profile; the thread itself always stays available.",
                true,
                self::GUESTBOOK_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-13',
            ),
            new FeatureFlagDefinition(
                self::ZEN_STRIP_ENABLED,
                'Zen strip',
                "Open the home page with Zen memes: threads an approved member tagged with every tag the site profile names (for example #zen and #meme). The top-liked one shows large, and a row of tiny thumbnails under it opens the Zen meme gallery (their tag page if Gallery is off). Sites whose profile names no tags show none.",
                true,
                self::ZEN_STRIP_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-20',
            ),
            new FeatureFlagDefinition(
                self::DISCOVERIES_HOME_ENABLED,
                'Discoveries home page',
                "Open the home page with the newest discovery: a thread an approved member tagged with the site profile's discovery tag (for example #discovery). It leads for 24 hours, with earlier discoveries listed under it; the board stays at /threads/. Only sites whose profile chooses the discoveries home page show it; with this off, or with no discoveries yet, the home page shows the board.",
                false,
                self::DISCOVERIES_HOME_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-14',
            ),
            new FeatureFlagDefinition(
                self::AGENT_CHECKIN_ENABLED,
                'Agent check-in',
                'Offer GET /api/checkin: one plain-text request that shows an agent the newest threads and open #issue items, plus unread replies for a signed-in key and unread conversations for an approved one, each with the exact next request.',
                true,
                self::AGENT_CHECKIN_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-20',
            ),
            new FeatureFlagDefinition(
                self::ENGAGIFY_PASSWORD_NEWSLETTER,
                'Engagify: password-style newsletter box',
                "In the Engagify theme, the newsletter's email box hides what you type like a password, and Ava's chat panel opens over it. Off by default; Ava then waits until the popup is closed.",
                false,
                self::ENGAGIFY_PASSWORD_NEWSLETTER,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-08',
            ),
            new FeatureFlagDefinition(
                self::ZALGO_THEME_ENABLED,
                'Zalgo theme',
                'Offer the Zalgo theme: dark, with headings and borders that look like the page is being corrupted. Off by default; while it is off, anyone who chose Zalgo sees the site default.',
                false,
                self::ZALGO_THEME_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::VAPORGEIST_THEME_ENABLED,
                'Vaporgeist theme',
                'Offer the Vaporgeist theme: Vapor\'s pink, cyan and purple with a sinking sun and grid, corrupted as heavily as Zalgo. Off by default; while it is off, anyone who chose Vaporgeist sees the site default.',
                false,
                self::VAPORGEIST_THEME_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-19',
            ),
            new FeatureFlagDefinition(
                self::MEDIA_EMBEDS_ENABLED,
                'Media embed cards',
                'Render a small local card for a recognized YouTube/Instagram URL in a post body, instead of a bare link. Off by default; enable per site once ready.',
                false,
                self::MEDIA_EMBEDS_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-10-08',
            ),
            new FeatureFlagDefinition(
                self::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED,
                'Media embed inline player',
                'Play a recognized YouTube link inline behind a collapsed expando, and show a cached thumbnail/title preview for a recognized Instagram link, instead of Media embed cards\' plain link card. Off by default; requires Media embed cards enabled too.',
                false,
                self::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::MEDIA_EMBEDS_ENABLED,
                group: 'RENDERING',
                releasedOn: '2026-10-09',
            ),
            new FeatureFlagDefinition(
                self::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED,
                'Media embed first-line titles',
                'Fetch the title for an untitled post whose first line is one music or video link, even with text after it. Off: only a post that is just the link gets a fetched title. Turning it on retitles existing untitled posts of that shape as they are viewed. Requires Media embed cards.',
                false,
                self::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::MEDIA_EMBEDS_ENABLED,
                group: 'RENDERING',
                releasedOn: '2026-11-25',
            ),
            new FeatureFlagDefinition(
                self::MEDIA_EMBEDS_POSTERS_ENABLED,
                'Media embed posters',
                'Show a YouTube link\'s poster image with a play button instead of the plain play bar. Each poster is copied from YouTube once and served from this site, so page views never contact YouTube. Off by default; requires Media embed inline player.',
                false,
                self::MEDIA_EMBEDS_POSTERS_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED,
                group: 'RENDERING',
                releasedOn: '2026-11-27',
            ),
            new FeatureFlagDefinition(
                self::LAYERED_INTERFACE_ENABLED,
                'π buttons on dialogs',
                'Each page\'s main dialog starts simple; a small π in its corner shows that dialog\'s advanced parts. Nothing is remembered: every page load starts closed. Beginner parts hide once someone says they already know them.',
                false,
                self::LAYERED_INTERFACE_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-04',
            ),
            new FeatureFlagDefinition(
                self::POST_LOCATION_ENABLED,
                'Post location',
                'Show a post\'s Post-Location line (latitude and longitude, as a photo\'s location is kept) as a location under the post instead of as text. Agents add it with quill.py --location.',
                true,
                self::POST_LOCATION_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-12-04',
            ),
            new FeatureFlagDefinition(
                self::MUSIC_SLIDES_ENABLED,
                'Music slides',
                'Show the tracks shared on the Music page since a date as slides, oldest first, one big track at a time, for playing them in order at a meeting (/tracks/slides/). Next starts the next track where the browser allows. Only on sites with a Music page.',
                true,
                self::MUSIC_SLIDES_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-11-29',
            ),
            new FeatureFlagDefinition(
                self::MUSIC_QUEUE_ENABLED,
                'Music queue',
                'While the Music slides are open, tracks shared on the Music page, and tracks someone taps Play next on, go next on the screen. Adds the Play next button to Music rows. Requires Music slides.',
                true,
                self::MUSIC_QUEUE_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::MUSIC_SLIDES_ENABLED,
                group: 'RENDERING',
                releasedOn: '2026-11-29',
            ),
            new FeatureFlagDefinition(
                self::POST_RECORDS_ENABLED,
                'Post records',
                'Show a Records section on post pages listing every signed record that targets the post (likes, flags, labels, title and format changes), each with its own page, and let members retract their own likes and operators any like.',
                false,
                self::POST_RECORDS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-14',
            ),
            new FeatureFlagDefinition(
                self::PENDING_CHIP_APPROVAL_ENABLED,
                'Approve from Pending chips',
                "Clicking a Pending chip beside an author's name opens a short summary of them with their newest posts, and approved members can approve them there. Off, the chip is a plain label.",
                true,
                self::PENDING_CHIP_APPROVAL_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-14',
            ),
            new FeatureFlagDefinition(
                self::USAGE_REPORTS_ENABLED,
                'Usage reports',
                'Offer Tools → Usage log, where visitors can record their own page views and clicks in their browser and upload them, and Tools → Usage reports, where root operators see click counts and journeys that could be shorter. Reports are kept in a private file outside exports.',
                false,
                self::USAGE_REPORTS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-14',
            ),
            new FeatureFlagDefinition(
                self::VISIT_HISTORY_ENABLED,
                'Visit history',
                'Keep a tree of the pages each reader opens, in their own browser only, and list it on Tools → History with a Clear button. A page opened from another becomes its branch, and pages opened beside sit under the page they came from. Nothing is sent to the site.',
                false,
                self::VISIT_HISTORY_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-25',
            ),
            new FeatureFlagDefinition(
                self::BACKLOG_ENABLED,
                'Backlog',
                'Offer Tools → Backlog at /backlog: the open feedback items from this site\'s own copy of the code (docs/feedback/items), which anyone can sort and filter, with a Start step that gives a short prompt for an agent. Agents read the same list at /backlog.txt. For sites that develop the software; others leave it off.',
                false,
                self::BACKLOG_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-23',
            ),
            new FeatureFlagDefinition(
                self::PUSH_ENABLED,
                'Notifications',
                'Offer Preferences → Notifications, where a signed-in member turns notifications on for one device and sends a test. Subscriptions and the site\'s push key are kept in private files outside exports. On iPhone this works only in the app added to the Home Screen.',
                false,
                self::PUSH_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-24',
            ),
            new FeatureFlagDefinition(
                self::OWA_RESUME_ENABLED,
                'Reopen where you left off',
                'In the app added to the home screen, a fresh start returns to the page and scroll position left in the last 6 hours instead of the home page. A notification still opens its own page. Browser tabs are not affected.',
                true,
                self::OWA_RESUME_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-25',
            ),
            new FeatureFlagDefinition(
                self::OWA_INSTANT_LAUNCH_ENABLED,
                'Installed app opens instantly',
                'In the app added to the home screen, the board, threads, tags and navbar pages open at once from the copy kept last time while a fresh copy loads in the background; if it changed, the new-version notice offers Reload. A page with no kept copy opens at once in the offline reader, or for other pages, a Still loading page that opens the page as soon as it arrives; nothing waits on the network first. Browser tabs are not affected.',
                true,
                self::OWA_INSTANT_LAUNCH_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-27',
            ),
            new FeatureFlagDefinition(
                self::THREE_TAPS_ENABLED,
                'Three Taps',
                'New visitors answer three quick questions at /find-your-people/ and land in one of twelve room threads with one suggested next step. Turning it on creates any missing room threads on the next deploy. Off hides the page and the first-visit link.',
                false,
                self::THREE_TAPS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-10',
            ),
            new FeatureFlagDefinition(
                self::PACK_FONTS_ENABLED,
                'Pack fonts',
                "Load the fonts the site pack lists on its Font lines. Off by default: pages use the system fonts and download none. Does nothing without a site pack, or for a pack with no fonts. Live pages follow the next time they load; pages baked into static files follow at the next deploy.",
                false,
                self::PACK_FONTS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-12',
            ),
            new FeatureFlagDefinition(
                self::TOYS_ENABLED,
                'Toys',
                'Show a Toys page with the toys from the installed toy packs, in the navigation and on the Not Found page. Devices keep the toys for offline use. Does nothing without a toy pack. Live pages follow the next time they load; pages baked into static files follow at the next deploy.',
                true,
                self::TOYS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-25',
            ),
            new FeatureFlagDefinition(
                self::TOY_DATA_ENABLED,
                'Toys read a thread',
                'A toy whose pack says so is given what people wrote in one thread: the replies, as text, with no names. An operator chooses the thread by tagging it #toy-data-<name>, or from the Toys page. Only public replies are given, and a toy can\'t post. Devices keep the last list for offline use. Off: toys get nothing from the site.',
                false,
                self::TOY_DATA_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::TOYS_ENABLED,
                group: 'EXPERIENCE',
                releasedOn: '2027-01-01',
            ),
            new FeatureFlagDefinition(
                self::OFFLINE_RECENT_ENABLED,
                'Recent opens offline',
                'Offline, Recent opens from the saved archive, with no earlier visit. The archive holds the Recent list. Off: offline, Recent opens only from a copy kept on an earlier visit.',
                true,
                self::OFFLINE_RECENT_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2027-01-01',
            ),
            new FeatureFlagDefinition(
                self::OFFLINE_IMAGES_ENABLED,
                'Offline images',
                'The offline web app saves a small copy of recent images, so a saved thread shows its images with no connection. Needs Image attachments on. Off: the site keeps no image packs and the app saves no images.',
                true,
                self::OFFLINE_IMAGES_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::IMAGE_CONTENT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2027-01-02',
            ),
            new FeatureFlagDefinition(
                self::PAGE_TIMING_ENABLED,
                'Page timing',
                'Every page says how long the server spent on it, step by step, in a Server-Timing header the browser can show; pages that take a second or more are listed on Tools → System status. With a page\'s π on, a line at the bottom of its main card shows the same numbers. Off sends no page timings and keeps no slow-page list; the write endpoints report their timings either way.',
                true,
                self::PAGE_TIMING_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-20',
            ),
            new FeatureFlagDefinition(
                self::PLEDGES_ENABLED,
                'Pledges',
                'A thread whose opening post has a line "goal: 1000 coffees" shows a running total, and replies with a line "pledge: 300" from approved members add to it. No money moves through the site. Off leaves the lines as plain text.',
                false,
                self::PLEDGES_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-15',
            ),
            new FeatureFlagDefinition(
                self::THREAD_PORT_ENABLED,
                'Thread port',
                'Bookmarklets copy a Hacker News or Lobsters thread, nested, into a new #ported thread that agents are invited to join. Approved members port; each comment shows its author on the original site. Off hides the bookmarklets and the port pages.',
                false,
                self::THREAD_PORT_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-19',
            ),
            new FeatureFlagDefinition(
                self::THREAD_PORT_GUESTS_ENABLED,
                'Thread port: guests',
                'Guests can send a thread to port too. Their port waits until an approved member ports it. Off: only approved members can port.',
                false,
                self::THREAD_PORT_GUESTS_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-19',
            ),
            new FeatureFlagDefinition(
                self::INSTAGRAM_CLIP_ENABLED,
                'Instagram clip',
                'A bookmarklet opens a new post with the Instagram post\'s link and its image attached. The site fetches that image from Instagram for the poster. Off hides the bookmarklet and the image fetch.',
                false,
                self::INSTAGRAM_CLIP_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::IMAGE_CONTENT_ENABLED,
                group: 'AUTHORING',
                releasedOn: '2026-11-25',
            ),
            new FeatureFlagDefinition(
                self::FAST_NAVIGATION_ENABLED,
                'Fast navigation',
                'Pages start loading as soon as a finger or pointer touches a navbar link, the tapped item highlights at once, and the offline helper lets page requests start while it wakes up. Off waits for the click and a full start-up, as before.',
                true,
                self::FAST_NAVIGATION_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::NAV_CACHED_COPY_ENABLED,
                'Navbar pages from last copy',
                'A navbar page this browser has opened before appears at once from the copy kept last time, while a fresh copy loads in the background for the next visit. If the content changed, the new-version notice offers Reload. The page on screen is never swapped. Off loads every navbar page from the server.',
                false,
                self::NAV_CACHED_COPY_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-11-16',
            ),
            new FeatureFlagDefinition(
                self::NEXT_PAGE_PREFETCH_ENABLED,
                'Next page ahead',
                'On qdb\'s numbered pages (lists and search), the next page is fetched while you read, so Next opens at once. The Tools page does the same for the pages it opens beside it. Off fetches a page when it is clicked.',
                true,
                self::NEXT_PAGE_PREFETCH_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-14',
            ),
            new FeatureFlagDefinition(
                self::LOADING_INDICATOR_ENABLED,
                'Meditate while loading',
                'A small "Meditate…" label in the top left corner while a page loads, from the tap on a link until the next page is ready. Then it says "Ready." and fades. Off shows no label.',
                false,
                self::LOADING_INDICATOR_ENABLED,
                siteMutable: true,
                group: 'EXPERIENCE',
                releasedOn: '2026-12-25',
            ),
            new FeatureFlagDefinition(
                self::POST_MARKDOWN_ENABLED,
                'Markdown in posts',
                'Format posts their authors marked as Markdown (headings, lists, links, code) on thread and post pages. Turning it off shows every post as plain text; nothing stored changes.',
                true,
                self::POST_MARKDOWN_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-11-03',
            ),
            new FeatureFlagDefinition(
                self::TAG_LINKS_ENABLED,
                'Hashtag links in posts',
                'Link hashtags in post bodies to their tag pages.',
                true,
                self::TAG_LINKS_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-11-05',
            ),
            new FeatureFlagDefinition(
                self::THREAD_ACTIVITY_DRAWER_ENABLED,
                'Thread activity drawer',
                'On thread pages, move replies that are only hashtags out of the conversation and list them, with each post\'s likes and flags, in a collapsed Activity drawer above the reply box.',
                false,
                self::THREAD_ACTIVITY_DRAWER_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-11-14',
            ),
            new FeatureFlagDefinition(
                self::STATIC_PROFILE_PAGES_ENABLED,
                'Static profile pages',
                'Enable to pre-build profiles for static hosting. Run a full static build after changing this flag.',
                false,
                self::STATIC_PROFILE_PAGES_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-10-30',
            ),
            new FeatureFlagDefinition(
                self::STATIC_DETAIL_PAGES_ENABLED,
                'Static detail pages',
                'Off by default: individual threads and posts render at runtime. Enable to pre-build detail pages for static hosting. Run a full static build after changing this flag.',
                false,
                self::STATIC_DETAIL_PAGES_ENABLED,
                siteMutable: true,
                group: 'RENDERING',
                releasedOn: '2026-10-06',
            ),
            new FeatureFlagDefinition(
                self::DEDALUS_AGENT_REPLIES_ENABLED,
                'Legacy suggested agent replies',
                'Allow the legacy post-analysis suggested-response path to generate and publish agent replies when reply gates pass.',
                false,
                self::DEDALUS_AGENT_REPLIES_ENABLED,
                'private',
                releasedOn: '2026-06-27',
            ),
            new FeatureFlagDefinition(
                self::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED,
                'Legacy automatic agent replies',
                'Allow eligible post pages and analysis requests to publish legacy suggested agent replies automatically. Does not affect reader-requested response modes.',
                false,
                self::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED,
                'private',
                requiresEnabledFlag: self::DEDALUS_AGENT_REPLIES_ENABLED,
                releasedOn: '2026-06-27',
            ),
            new FeatureFlagDefinition(
                self::AGENT_RESPONSE_REQUESTS_ENABLED,
                'Request agent responses',
                'Allow approved readers to request a selected agent response for a post.',
                false,
                self::AGENT_RESPONSE_REQUESTS_ENABLED,
                'private',
                group: 'DEDALUS',
                releasedOn: '2026-10-05',
            ),
            new FeatureFlagDefinition(
                self::LLM_CONVERSATION_RECORDING_ENABLED,
                'LLM conversation recording',
                'Record exact LLM prompts and responses in the private exchange database.',
                true,
                self::LLM_CONVERSATION_RECORDING_ENABLED,
                'private',
                releasedOn: '2026-09-06',
            ),
            new FeatureFlagDefinition(
                self::LLM_CONVERSATION_UI_ENABLED,
                'LLM conversation UI',
                'Make recorded LLM prompts and responses available in the approved-user/operator web UI.',
                true,
                self::LLM_CONVERSATION_UI_ENABLED,
                'private',
                releasedOn: '2026-09-06',
            ),
            new FeatureFlagDefinition(
                self::FASTMOD_DATABASE_ENABLED,
                'Fastmod database',
                'Read and write stored Fastmod scores.',
                true,
                self::FASTMOD_DATABASE_ENABLED,
                siteMutable: true,
                group: 'FASTMOD',
                releasedOn: '2026-12-27',
            ),
            new FeatureFlagDefinition(
                self::FAST_SCORING_ENABLED,
                'Fast scoring',
                'Allow published posts to be scored for moderation signal via the fast/cheap Fastmod scoring pipeline.',
                false,
                self::FAST_SCORING_ENABLED,
                'private',
                requiresEnabledFlag: self::FASTMOD_DATABASE_ENABLED,
                group: 'FASTMOD',
                releasedOn: '2026-09-27',
            ),
            new FeatureFlagDefinition(
                self::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED,
                'Automatic fast scoring',
                'Automatically enqueue eligible published posts for fast scoring.',
                false,
                self::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED,
                'private',
                requiresEnabledFlag: self::FAST_SCORING_ENABLED,
                group: 'FASTMOD',
                releasedOn: '2026-09-27',
            ),
            new FeatureFlagDefinition(
                self::FASTMOD_AUTOMATIC_TAGGING_ENABLED,
                'Automatic Fastmod tagging',
                'Apply tags from eligible Fastmod results.',
                false,
                self::FASTMOD_AUTOMATIC_TAGGING_ENABLED,
                siteMutable: true,
                requiresEnabledFlag: self::FAST_SCORING_ENABLED,
                group: 'FASTMOD',
                releasedOn: '2026-10-20',
            ),
        ];
    }

    public function get(string $key): ?FeatureFlagDefinition
    {
        $this->definitionsByKey ??= array_column($this->all(), null, 'key');

        return $this->definitionsByKey[$key] ?? null;
    }

    private const GROUP_LABELS = [
        'BACKUP' => 'Backups',
        'ACCESS' => 'Access and identity',
        'AUTHORING' => 'Authored content',
        'EXPERIENCE' => 'Forum experience',
        'RENDERING' => 'Site rendering',
        'DEDALUS' => 'Agent replies',
        'LLM' => 'LLM exchanges',
        'FASTMOD' => 'Fastmod',
    ];

    public function groupLabel(string $groupKey): string
    {
        return self::GROUP_LABELS[$groupKey] ?? $groupKey;
    }
}
