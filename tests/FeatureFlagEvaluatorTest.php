<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

final class FeatureFlagEvaluatorTest
{
    public function testLookupsReuseTheOrderedDefinitions(): void
    {
        $registry = new FeatureFlagRegistry();
        $definitions = $registry->all();
        foreach ($definitions as $definition) {
            assertSame($definition, $registry->get($definition->key));
        }
        assertSame($definitions, $registry->all());
        assertSame(null, $registry->get('UNKNOWN_FLAG'));
    }

    public function testReusingDefinitionsStillReevaluatesOverridesAndDependencies(): void
    {
        $this->withEnvironment([], function (): void {
            $images = FeatureFlagRegistry::IMAGE_CONTENT_ENABLED;
            $gallery = FeatureFlagRegistry::IMAGE_GALLERY_ENABLED;
            $flags = new FeatureFlagEvaluator(siteValues: [$images => true, $gallery => true]);
            assertTrue($flags->isEnabled($gallery));
            putenv($images . '=false');
            assertFalse($flags->isEnabled($gallery));
            putenv($images);
            assertTrue($flags->isEnabled($gallery));
            assertFalse($flags->withSiteValues([$images => true, $gallery => false])->isEnabled($gallery));
        });
    }

    public function testStoredValuesForARemovedFlagStillLoad(): void
    {
        // FORUM_PLEDGES_COUNT_UNNAMED_ENABLED was removed on 2026-11-17; sites may still store it.
        $removed = 'FORUM_PLEDGES_COUNT_UNNAMED_ENABLED';
        $record = (new \ForumRewrite\Canonical\SiteFeatureFlagsRecordParser())->parse(
            "Schema: site-feature-flags-v1\nUpdated-At: 2026-11-17T00:00:00Z\n\n" . FeatureFlagRegistry::PLEDGES_ENABLED . ": true\n" . $removed . ": true\n"
        );
        $evaluator = new FeatureFlagEvaluator(siteValues: $record->values);
        assertTrue($evaluator->isEnabled(FeatureFlagRegistry::PLEDGES_ENABLED));
        assertSame(count((new FeatureFlagRegistry())->all()), count($evaluator->all()));
        assertSame(null, (new FeatureFlagRegistry())->get($removed));
    }

    public function testListThumbnailsDependOnImagesAndCanBeDisabledIndependently(): void
    {
        $key = FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED;
        $images = FeatureFlagRegistry::IMAGE_CONTENT_ENABLED;
        $this->withEnvironment([], function () use ($key, $images): void {
            assertTrue((new FeatureFlagRegistry())->get($key)->defaultValue);
            assertFalse((new FeatureFlagEvaluator())->isEnabled($key));
            $enabled = new FeatureFlagEvaluator(siteValues: [$images => true]);
            assertTrue($enabled->isEnabled($key));
            assertTrue($enabled->evaluate($key)->canChangeFromSite());
            $disabled = new FeatureFlagEvaluator(siteValues: [$images => true, $key => false]);
            assertFalse($disabled->isEnabled($key));
            assertTrue($disabled->isEnabled($images));
        });
        $this->withEnvironment([$images => 'true', $key => 'false'], function () use ($key): void {
            $state = (new FeatureFlagEvaluator(siteValues: [$key => true]))->evaluate($key);
            assertFalse($state->effectiveValue);
            assertTrue($state->isLocked());
        });
    }

    public function testImageGalleryDependsOnImagesAndCanBeDisabledIndependently(): void
    {
        $key = FeatureFlagRegistry::IMAGE_GALLERY_ENABLED;
        $images = FeatureFlagRegistry::IMAGE_CONTENT_ENABLED;
        $this->withEnvironment([], function () use ($key, $images): void {
            assertTrue((new FeatureFlagRegistry())->get($key)->defaultValue);
            assertFalse((new FeatureFlagEvaluator())->isEnabled($key));
            assertTrue((new FeatureFlagEvaluator(siteValues: [$images => true]))->isEnabled($key));
            $disabled = new FeatureFlagEvaluator(siteValues: [$images => true, $key => false]);
            assertFalse($disabled->isEnabled($key));
            assertTrue($disabled->isEnabled($images));
        });
    }

    public function testSameAuthorCollapseDefaultsAndOverrides(): void
    {
        $key = FeatureFlagRegistry::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED;
        $this->withEnvironment([], function () use ($key): void {
            // Off by default; an operator can turn it on from the site.
            assertSame(false, (new FeatureFlagEvaluator())->isEnabled($key));
            assertSame(true, (new FeatureFlagEvaluator())->evaluate($key)->canChangeFromSite());
            assertSame(true, (new FeatureFlagEvaluator(siteValues: [$key => true]))->isEnabled($key));
        });
        $this->withEnvironment([$key => 'false'], function () use ($key): void {
            $state = (new FeatureFlagEvaluator(siteValues: [$key => true]))->evaluate($key);
            assertSame(false, $state->effectiveValue);
            assertSame(true, $state->isLocked());
        });
    }

    public function testStaticProfilesDefaultOffWithIndependentSiteAndEnvironmentOverrides(): void
    {
        $key = FeatureFlagRegistry::STATIC_PROFILE_PAGES_ENABLED;
        $this->withEnvironment([], function () use ($key): void {
            assertFalse((new FeatureFlagEvaluator())->isEnabled($key));
            assertTrue((new FeatureFlagEvaluator(siteValues: [$key => true]))->isEnabled($key));
            assertFalse((new FeatureFlagEvaluator())->isEnabled(FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED));
        });
        $this->withEnvironment([$key => 'true'], function () use ($key): void {
            assertTrue((new FeatureFlagEvaluator(siteValues: [$key => false]))->isEnabled($key));
        });
        $this->withEnvironment([$key => 'false'], function () use ($key): void {
            assertFalse((new FeatureFlagEvaluator(siteValues: [$key => true]))->isEnabled($key));
        });
    }

    public function testMessagingFlagDefaultsAndOverrides(): void
    {
        $key = FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED;
        $this->withEnvironment([], function () use ($key): void {
            $state = (new FeatureFlagEvaluator())->evaluate($key);
            assertSame(true, $state->effectiveValue);
            assertSame(true, $state->canChangeFromSite());
            assertSame(false, (new FeatureFlagEvaluator(siteValues: [$key => false]))->isEnabled($key));
        });
        foreach (['true' => true, 'false' => false] as $value => $expected) {
            $this->withEnvironment([$key => $value], function () use ($key, $expected): void {
                $state = (new FeatureFlagEvaluator(siteValues: [$key => !$expected]))->evaluate($key);
                assertSame($expected, $state->effectiveValue);
                assertSame('environment', $state->source);
                assertSame(true, $state->isLocked());
                assertSame(false, $state->canChangeFromSite());
            });
        }
    }

    public function testTagLinksDefaultSiteSettingAndEnvironmentOverride(): void
    {
        $this->withEnvironment([], function (): void {
            assertSame(true, (new FeatureFlagEvaluator())->isEnabled(FeatureFlagRegistry::TAG_LINKS_ENABLED));
            $root = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_TAG_LINKS_ENABLED: false\n");
            assertSame(false, FeatureFlagEvaluator::forRepository($root)->isEnabled(FeatureFlagRegistry::TAG_LINKS_ENABLED));
            putenv('FORUM_TAG_LINKS_ENABLED=true');
            assertSame(true, FeatureFlagEvaluator::forRepository($root)->isEnabled(FeatureFlagRegistry::TAG_LINKS_ENABLED));
        });
    }

    public function testDefaultsMatchExistingSiteFlags(): void
    {
        $this->withEnvironment([], function (): void {
            $evaluator = new FeatureFlagEvaluator();
            assertSame(true, $evaluator->isEnabled(FeatureFlagRegistry::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL));

            $unicode = $evaluator->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);
            $emoji = $evaluator->evaluate(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);
            $eventSupport = $evaluator->evaluate(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
            $notification = $evaluator->evaluate(FeatureFlagRegistry::APP_VERSION_NOTIFICATION);
            $staticDetailPages = $evaluator->evaluate(FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED);
            $agentReplies = $evaluator->evaluate(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED);
            $automaticAgentReplies = $evaluator->evaluate(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED);
            $agentResponseRequests = $evaluator->evaluate(FeatureFlagRegistry::AGENT_RESPONSE_REQUESTS_ENABLED);
            $conversationRecording = $evaluator->evaluate(FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED);
            $conversationUi = $evaluator->evaluate(FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED);
            $approvedMembersOnly = $evaluator->evaluate(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
            $automaticGuestKeypair = $evaluator->evaluate(FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED);
            $fastScoring = $evaluator->evaluate(FeatureFlagRegistry::FAST_SCORING_ENABLED);
            $fastScoringAutomaticEnqueue = $evaluator->evaluate(FeatureFlagRegistry::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED);

            assertSame(false, $unicode->effectiveValue);
            assertSame('default', $unicode->source);
            assertSame(true, $unicode->isDefault());
            assertSame(false, $emoji->effectiveValue);
            assertSame('default', $emoji->source);
            assertSame(true, $emoji->isDefault());
            assertSame(false, $eventSupport->effectiveValue);
            assertSame('default', $eventSupport->source);
            assertSame(true, $eventSupport->isDefault());
            assertSame(true, $notification->effectiveValue);
            assertSame('default', $notification->source);
            assertSame(true, $notification->isDefault());
            assertSame(false, $staticDetailPages->effectiveValue);
            assertSame('default', $staticDetailPages->source);
            assertSame(true, $staticDetailPages->isDefault());
            // Agent responses start off on a new instance; an instance turns them on in its private config.
            assertSame(false, $agentReplies->effectiveValue);
            assertSame('default', $agentReplies->source);
            assertSame(false, $automaticAgentReplies->effectiveValue);
            assertSame('default', $automaticAgentReplies->source);
            assertSame(false, $agentResponseRequests->effectiveValue);
            assertSame('default', $agentResponseRequests->source);
            assertSame(true, $conversationRecording->effectiveValue);
            assertSame('default', $conversationRecording->source);
            assertSame(true, $conversationUi->effectiveValue);
            assertSame('default', $conversationUi->source);
            assertSame(false, $approvedMembersOnly->effectiveValue);
            assertSame('default', $approvedMembersOnly->source);
            assertSame(false, $automaticGuestKeypair->effectiveValue);
            assertSame('default', $automaticGuestKeypair->source);
            assertSame(false, $fastScoring->effectiveValue);
            assertSame('default', $fastScoring->source);
            assertSame(false, $fastScoringAutomaticEnqueue->effectiveValue);
            assertSame('default', $fastScoringAutomaticEnqueue->source);
        });
    }

    public function testEnvironmentOverridesDefaults(): void
    {
        $this->withEnvironment([
            FeatureFlagRegistry::UNICODE_AUTHORED_TEXT => 'true',
            FeatureFlagRegistry::EMOJI_AUTHORED_TEXT => 'true',
            FeatureFlagRegistry::APP_VERSION_NOTIFICATION => 'false',
            FeatureFlagRegistry::APPROVED_MEMBERS_ONLY => 'true',
        ], function (): void {
            $evaluator = new FeatureFlagEvaluator();

            $unicode = $evaluator->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);
            $emoji = $evaluator->evaluate(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);
            $notification = $evaluator->evaluate(FeatureFlagRegistry::APP_VERSION_NOTIFICATION);
            $approvedMembersOnly = $evaluator->evaluate(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);

            assertSame(true, $unicode->effectiveValue);
            assertSame('environment', $unicode->source);
            assertSame(true, $unicode->environmentValue);
            assertSame(true, $emoji->effectiveValue);
            assertSame('environment', $emoji->source);
            assertSame(true, $emoji->environmentValue);
            assertSame(false, $notification->effectiveValue);
            assertSame('environment', $notification->source);
            assertSame(false, $notification->environmentValue);
            assertSame(true, $approvedMembersOnly->effectiveValue);
            assertSame('environment', $approvedMembersOnly->source);
            assertSame(true, $approvedMembersOnly->environmentValue);
        });
    }

    public function testStaticDetailOptInRespectsInstanceAndEnvironmentPrecedence(): void
    {
        $key = FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED;
        $this->withEnvironment([], function () use ($key): void {
            $state = (new FeatureFlagEvaluator(siteValues: [$key => true]))->evaluate($key);
            assertSame(true, $state->effectiveValue);
            assertSame('site', $state->source);
        });
        $this->withEnvironment([$key => 'false'], function () use ($key): void {
            $state = (new FeatureFlagEvaluator(siteValues: [$key => true]))->evaluate($key);
            assertSame(false, $state->effectiveValue);
            assertSame('environment', $state->source);
        });
        $this->withEnvironment([$key => 'true'], function () use ($key): void {
            $state = (new FeatureFlagEvaluator(siteValues: [$key => false]))->evaluate($key);
            assertSame(true, $state->effectiveValue);
            assertSame('environment', $state->source);
        });
    }

    public function testRegistryListsCurrentPublicFlags(): void
    {
        $states = (new FeatureFlagEvaluator())->all();
        $keys = array_map(
            static fn ($state): string => $state->definition->key,
            $states
        );

        assertSame([
            FeatureFlagRegistry::IMAGE_BACKUP_ENABLED,
            FeatureFlagRegistry::TEXT_BACKUP_ENABLED,
            FeatureFlagRegistry::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED,
            FeatureFlagRegistry::SPEAKER_BYLINE_ENABLED,
            FeatureFlagRegistry::AUDIO_CONTENT_ENABLED,
            FeatureFlagRegistry::IMAGE_CONTENT_ENABLED,
            FeatureFlagRegistry::IMAGE_DIRECT_SERVING_ENABLED,
            FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED,
            FeatureFlagRegistry::IMAGE_GALLERY_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED,
            FeatureFlagRegistry::PRIVATE_KEY_ACCESS_ENFORCED,
            FeatureFlagRegistry::ALLOW_NON_OPERATOR_CROSS_ACCOUNT_APPROVAL,
            FeatureFlagRegistry::APPROVED_MEMBERS_ONLY,
            FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED,
            FeatureFlagRegistry::USERNAME_CHANGES_ENABLED,
            FeatureFlagRegistry::COMPOSE_CHOOSE_NAME_ENABLED,
            FeatureFlagRegistry::VERIFIED_ATTRIBUTION,
            FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_ENABLED,
            FeatureFlagRegistry::SESSION_KEY_BOOTSTRAP_HTTP_ENABLED,
            FeatureFlagRegistry::WWW_REDIRECT_ENABLED,
            FeatureFlagRegistry::UNICODE_AUTHORED_TEXT,
            FeatureFlagRegistry::EMOJI_AUTHORED_TEXT,
            FeatureFlagRegistry::EVENT_SUPPORT_ENABLED,
            FeatureFlagRegistry::EVENT_WHEN_ENABLED,
            FeatureFlagRegistry::CALENDAR_FEED_ENABLED,
            FeatureFlagRegistry::HASHTAG_SELF_TAGS_ENABLED,
            FeatureFlagRegistry::APP_VERSION_NOTIFICATION,
            FeatureFlagRegistry::THREAD_DENSITY_TOGGLE_ENABLED,
            FeatureFlagRegistry::POLLYANNA_MESSAGES_ENABLED,
            FeatureFlagRegistry::THEME_MENU_ENABLED,
            FeatureFlagRegistry::TITLE_DIRECTIVE_ENABLED,
            FeatureFlagRegistry::TITLE_DIRECTIVE_APPROVED_MEMBERS,
            FeatureFlagRegistry::POST_AUTHOR_DIRECTIVE_ENABLED,
            FeatureFlagRegistry::INBOX_ENABLED,
            FeatureFlagRegistry::TAG_UNLOCKS_ENABLED,
            FeatureFlagRegistry::AGENT_PROMPT_ENABLED,
            FeatureFlagRegistry::QDB_QUEUE_ENABLED,
            FeatureFlagRegistry::DEPLOY_HEADER_PROMPT_ENABLED,
            FeatureFlagRegistry::DEPLOY_PREBUILD_ENABLED,
            FeatureFlagRegistry::OPERATOR_COCKPIT_ENABLED,
            FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGE_CACHE_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGE_TIMES_ENABLED,
            FeatureFlagRegistry::READING_MARGINS_ENABLED,
            FeatureFlagRegistry::DRAGGABLE_WINDOWS_ENABLED,
            FeatureFlagRegistry::OPEN_BESIDE_ENABLED,
            FeatureFlagRegistry::BESIDE_STACK_ENABLED,
            FeatureFlagRegistry::GUESTBOOK_ENABLED,
            FeatureFlagRegistry::ZEN_STRIP_ENABLED,
            FeatureFlagRegistry::DISCOVERIES_HOME_ENABLED,
            FeatureFlagRegistry::AGENT_CHECKIN_ENABLED,
            FeatureFlagRegistry::ENGAGIFY_PASSWORD_NEWSLETTER,
            FeatureFlagRegistry::ZALGO_THEME_ENABLED,
            FeatureFlagRegistry::VAPORGEIST_THEME_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_POSTERS_ENABLED,
            FeatureFlagRegistry::LAYERED_INTERFACE_ENABLED,
            FeatureFlagRegistry::POST_LOCATION_ENABLED,
            FeatureFlagRegistry::MUSIC_SLIDES_ENABLED,
            FeatureFlagRegistry::MUSIC_QUEUE_ENABLED,
            FeatureFlagRegistry::POST_RECORDS_ENABLED,
            FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED,
            FeatureFlagRegistry::USAGE_REPORTS_ENABLED,
            FeatureFlagRegistry::VISIT_HISTORY_ENABLED,
            FeatureFlagRegistry::BACKLOG_ENABLED,
            FeatureFlagRegistry::PUSH_ENABLED,
            FeatureFlagRegistry::OWA_RESUME_ENABLED,
            FeatureFlagRegistry::OWA_INSTANT_LAUNCH_ENABLED,
            FeatureFlagRegistry::THREE_TAPS_ENABLED,
            FeatureFlagRegistry::PACK_FONTS_ENABLED,
            FeatureFlagRegistry::TOYS_ENABLED,
            FeatureFlagRegistry::TOY_DATA_ENABLED,
            FeatureFlagRegistry::OFFLINE_RECENT_ENABLED,
            FeatureFlagRegistry::OFFLINE_IMAGES_ENABLED,
            FeatureFlagRegistry::PAGE_TIMING_ENABLED,
            FeatureFlagRegistry::PLEDGES_ENABLED,
            FeatureFlagRegistry::THREAD_PORT_ENABLED,
            FeatureFlagRegistry::THREAD_PORT_GUESTS_ENABLED,
            FeatureFlagRegistry::INSTAGRAM_CLIP_ENABLED,
            FeatureFlagRegistry::FAST_NAVIGATION_ENABLED,
            FeatureFlagRegistry::NAV_CACHED_COPY_ENABLED,
            FeatureFlagRegistry::NEXT_PAGE_PREFETCH_ENABLED,
            FeatureFlagRegistry::LOADING_INDICATOR_ENABLED,
            FeatureFlagRegistry::POST_MARKDOWN_ENABLED,
            FeatureFlagRegistry::TAG_LINKS_ENABLED,
            FeatureFlagRegistry::THREAD_ACTIVITY_DRAWER_ENABLED,
            FeatureFlagRegistry::STATIC_PROFILE_PAGES_ENABLED,
            FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED,
            FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED,
            FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED,
            FeatureFlagRegistry::AGENT_RESPONSE_REQUESTS_ENABLED,
            FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED,
            FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED,
            FeatureFlagRegistry::FASTMOD_DATABASE_ENABLED,
            FeatureFlagRegistry::FAST_SCORING_ENABLED,
            FeatureFlagRegistry::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED,
            FeatureFlagRegistry::FASTMOD_AUTOMATIC_TAGGING_ENABLED,
        ], $keys);
    }

    public function testPrivateConfigFlagsAreReadOnlyAndUsePrivateConfigSource(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nDEDALUS_AGENT_REPLIES_ENABLED: true\n");
            $projectRoot = $this->projectRootWithPrivateConfig(<<<'PHP'
<?php

return [
    'DEDALUS_AGENT_REPLIES_ENABLED' => false,
];
PHP);
            $agentReplies = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED);

            assertSame(false, $agentReplies->effectiveValue);
            assertSame('private-config', $agentReplies->source);
            assertSame(false, $agentReplies->canChangeFromSite());
            assertNullValue($agentReplies->siteValue);
        });
    }

    public function testAgentResponseRequestFlagUsesPrivateConfig(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\n");
            $projectRoot = $this->projectRootWithPrivateConfig(<<<'PHP'
<?php

return [
    'AGENT_RESPONSE_REQUESTS_ENABLED' => false,
];
PHP);
            $requests = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::AGENT_RESPONSE_REQUESTS_ENABLED);

            assertSame(false, $requests->effectiveValue);
            assertSame('private-config', $requests->source);
            assertSame(false, $requests->canChangeFromSite());
        });
    }

    public function testRepositoryValuesOverrideDefaultsButNotEnvironment(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_APP_VERSION_NOTIFICATION: false\nFORUM_EMOJI_AUTHORED_TEXT: true\nFORUM_UNICODE_AUTHORED_TEXT: true\n");
            $evaluator = FeatureFlagEvaluator::forRepository($repositoryRoot);

            $unicode = $evaluator->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);
            $emoji = $evaluator->evaluate(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);
            $eventSupport = $evaluator->evaluate(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
            $notification = $evaluator->evaluate(FeatureFlagRegistry::APP_VERSION_NOTIFICATION);

            assertSame(true, $unicode->effectiveValue);
            assertSame('site', $unicode->source);
            assertSame(true, $unicode->siteValue);
            assertSame(true, $emoji->effectiveValue);
            assertSame('site', $emoji->source);
            assertSame(true, $emoji->siteValue);
            assertSame(false, $notification->effectiveValue);
            assertSame('site', $notification->source);
            assertSame(false, $notification->siteValue);
            assertSame(false, $eventSupport->effectiveValue);
            assertSame('default', $eventSupport->source);
        });

        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_EVENT_SUPPORT_ENABLED: true\n");
            $eventSupport = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);

            assertSame(true, $eventSupport->effectiveValue);
            assertSame('site', $eventSupport->source);
            assertSame(true, $eventSupport->siteValue);
        });

        $this->withEnvironment([
            FeatureFlagRegistry::UNICODE_AUTHORED_TEXT => 'false',
        ], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_UNICODE_AUTHORED_TEXT: true\n");
            $unicode = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);

            assertSame(false, $unicode->effectiveValue);
            assertSame('environment', $unicode->source);
            assertSame(true, $unicode->siteValue);
        });
    }

    public function testEmojiAuthoredTextDependsOnUnicodeAuthoredText(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_EMOJI_AUTHORED_TEXT: true\nFORUM_UNICODE_AUTHORED_TEXT: false\n");
            $emoji = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);

            assertSame(false, $emoji->effectiveValue);
            assertSame('dependency', $emoji->source);
            assertSame(true, $emoji->siteValue);
        });
    }

    public function testMediaEmbedsInlinePlayerDependsOnMediaEmbedsEnabled(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_MEDIA_EMBEDS_INLINE_PLAYER_ENABLED: true\nFORUM_MEDIA_EMBEDS_ENABLED: false\n");
            $inlinePlayer = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED);

            assertSame(false, $inlinePlayer->effectiveValue);
            assertSame('dependency', $inlinePlayer->source);
            assertSame(true, $inlinePlayer->siteValue);
        });
    }

    public function testTitleDirectiveApprovedMembersDependsOnTitleDirectiveEnabled(): void
    {
        $this->withEnvironment([], function (): void {
            $defaults = FeatureFlagEvaluator::forRepository($this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\n"));
            assertSame(true, $defaults->isEnabled(FeatureFlagRegistry::TITLE_DIRECTIVE_ENABLED));
            assertSame(false, $defaults->isEnabled(FeatureFlagRegistry::TITLE_DIRECTIVE_APPROVED_MEMBERS));

            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_TITLE_DIRECTIVE_APPROVED_MEMBERS: true\nFORUM_TITLE_DIRECTIVE_ENABLED: false\n");
            $approvedMembers = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::TITLE_DIRECTIVE_APPROVED_MEMBERS);

            assertSame(false, $approvedMembers->effectiveValue);
            assertSame('dependency', $approvedMembers->source);
            assertSame(true, $approvedMembers->siteValue);
        });
    }

    public function testAutomaticAgentRepliesDependsOnAgentReplies(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\n");
            $projectRoot = $this->projectRootWithPrivateConfig(<<<'PHP'
<?php

return [
    'DEDALUS_AGENT_REPLIES_ENABLED' => false,
    'DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED' => true,
];
PHP);
            $automatic = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED);

            assertSame(false, $automatic->effectiveValue);
            assertSame('dependency', $automatic->source);
        });
    }

    public function testAutomaticFastScoringDependsOnFastScoringEnabled(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\n");
            $projectRoot = $this->projectRootWithPrivateConfig(<<<'PHP'
<?php

return [
    'FAST_SCORING_ENABLED' => false,
    'FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED' => true,
];
PHP);
            $automatic = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED);

            assertSame(false, $automatic->effectiveValue);
            assertSame('dependency', $automatic->source);
        });
    }

    public function testDependencyParentEnabledIsExposedEvenWhenChildIsAlreadyOff(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_EMOJI_AUTHORED_TEXT: false\nFORUM_UNICODE_AUTHORED_TEXT: false\n");
            $emoji = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);

            assertSame(false, $emoji->effectiveValue);
            assertSame('site', $emoji->source);
            assertSame(false, $emoji->dependencyParentEnabled);
            assertSame(true, $emoji->isBlockedByDependency());
        });
    }

    public function testLockReasonBranchesBySource(): void
    {
        $this->withEnvironment([
            FeatureFlagRegistry::APP_VERSION_NOTIFICATION => 'false',
        ], function (): void {
            $notification = (new FeatureFlagEvaluator())->evaluate(FeatureFlagRegistry::APP_VERSION_NOTIFICATION);
            assertSame(true, $notification->isLocked());
            assertSame('Set via environment variable; restart to change.', $notification->lockReason());
        });

        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\n");
            $projectRoot = $this->projectRootWithPrivateConfig(<<<'PHP'
<?php

return [
    'DEDALUS_AGENT_REPLIES_ENABLED' => false,
];
PHP);
            $agentReplies = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED);
            assertSame(true, $agentReplies->isLocked());
            assertSame('Set via private config file; restart to change.', $agentReplies->lockReason());

            $recording = FeatureFlagEvaluator::forApplication($repositoryRoot, $projectRoot)
                ->evaluate(FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED);
            assertSame(true, $recording->isLocked());
            assertSame('Not configurable from the site.', $recording->lockReason());

            $unicode = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);
            assertSame(false, $unicode->isLocked());
            assertNullValue($unicode->lockReason());
        });
    }

    public function testLockReasonIsNullOnSiteErrorSoTheBannerOwnsThatMessage(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_UNICODE_AUTHORED_TEXT: yes\n");
            $unicode = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);

            assertSame(false, $unicode->isLocked());
            assertNullValue($unicode->lockReason());
        });
    }

    public function testRegistryOrganizesFlagsByOperatorFacingGroup(): void
    {
        $registry = new FeatureFlagRegistry();

        $approvedMembers = $registry->get(FeatureFlagRegistry::APPROVED_MEMBERS_ONLY);
        $guestKeypair = $registry->get(FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED);
        $unicode = $registry->get(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);
        $emoji = $registry->get(FeatureFlagRegistry::EMOJI_AUTHORED_TEXT);
        $eventSupport = $registry->get(FeatureFlagRegistry::EVENT_SUPPORT_ENABLED);
        $versionNotification = $registry->get(FeatureFlagRegistry::APP_VERSION_NOTIFICATION);
        $threadDensity = $registry->get(FeatureFlagRegistry::THREAD_DENSITY_TOGGLE_ENABLED);
        $staticDetails = $registry->get(FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED);
        $agentReplies = $registry->get(FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED);
        $conversationUi = $registry->get(FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED);
        $fastScoring = $registry->get(FeatureFlagRegistry::FAST_SCORING_ENABLED);

        assertSame('ACCESS', $approvedMembers->groupKey());
        assertSame('ACCESS', $guestKeypair->groupKey());
        assertSame('AUTHORING', $unicode->groupKey());
        assertSame('AUTHORING', $emoji->groupKey());
        assertSame('AUTHORING', $eventSupport->groupKey());
        assertSame('EXPERIENCE', $versionNotification->groupKey());
        assertSame('EXPERIENCE', $threadDensity->groupKey());
        assertSame('RENDERING', $staticDetails->groupKey());
        assertSame('DEDALUS', $agentReplies->groupKey());
        assertSame('LLM', $conversationUi->groupKey());
        // FAST_SCORING_ENABLED's key prefix alone would be "FAST" - this
        // confirms the explicit `group` override on the definition, not the
        // prefix fallback, is what's actually used.
        assertSame('FASTMOD', $fastScoring->groupKey());
        assertSame('Access and identity', $registry->groupLabel($approvedMembers->groupKey()));
        assertSame('Authored content', $registry->groupLabel($unicode->groupKey()));
        assertSame('Forum experience', $registry->groupLabel($versionNotification->groupKey()));
        assertSame('Site rendering', $registry->groupLabel($staticDetails->groupKey()));
        assertSame('Agent replies', $registry->groupLabel($agentReplies->groupKey()));
        assertSame('LLM exchanges', $registry->groupLabel($conversationUi->groupKey()));
        assertSame('Fastmod', $registry->groupLabel($fastScoring->groupKey()));
        assertSame('WIDGET', $registry->groupLabel('WIDGET'));
    }

    public function testInvalidRepositoryRecordIsReportedAndFallsBackToDefault(): void
    {
        $this->withEnvironment([], function (): void {
            $repositoryRoot = $this->repositoryWithFeatureFlags("Schema: site-feature-flags-v1\n\nFORUM_UNICODE_AUTHORED_TEXT: yes\n");
            $unicode = FeatureFlagEvaluator::forRepository($repositoryRoot)->evaluate(FeatureFlagRegistry::UNICODE_AUTHORED_TEXT);

            assertSame(false, $unicode->effectiveValue);
            assertSame('invalid-site-value', $unicode->source);
            assertSame('Invalid site feature flag line: FORUM_UNICODE_AUTHORED_TEXT: yes', $unicode->siteError);
        });
    }

    /**
     * @param array<string, string> $values
     * @param callable(): void $callback
     */
    private function withEnvironment(array $values, callable $callback): void
    {
        $keys = [
            FeatureFlagRegistry::COLLAPSE_SAME_AUTHOR_POSTS_ENABLED,
            FeatureFlagRegistry::IMAGE_CONTENT_ENABLED,
            FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED,
            FeatureFlagRegistry::IMAGE_GALLERY_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGES_ENABLED,
            FeatureFlagRegistry::APPROVED_MEMBERS_ONLY,
            FeatureFlagRegistry::AUTOMATIC_GUEST_KEYPAIR_ENABLED,
            FeatureFlagRegistry::UNICODE_AUTHORED_TEXT,
            FeatureFlagRegistry::EMOJI_AUTHORED_TEXT,
            FeatureFlagRegistry::EVENT_SUPPORT_ENABLED,
            FeatureFlagRegistry::EVENT_WHEN_ENABLED,
            FeatureFlagRegistry::CALENDAR_FEED_ENABLED,
            FeatureFlagRegistry::HASHTAG_SELF_TAGS_ENABLED,
            FeatureFlagRegistry::APP_VERSION_NOTIFICATION,
            FeatureFlagRegistry::THREAD_DENSITY_TOGGLE_ENABLED,
            FeatureFlagRegistry::TITLE_DIRECTIVE_ENABLED,
            FeatureFlagRegistry::TITLE_DIRECTIVE_APPROVED_MEMBERS,
            FeatureFlagRegistry::POST_AUTHOR_DIRECTIVE_ENABLED,
            FeatureFlagRegistry::INBOX_ENABLED,
            FeatureFlagRegistry::TAG_UNLOCKS_ENABLED,
            FeatureFlagRegistry::AGENT_PROMPT_ENABLED,
            FeatureFlagRegistry::DEPLOY_HEADER_PROMPT_ENABLED,
            FeatureFlagRegistry::INSTANCE_IMPORT_PAGE_ENABLED,
            FeatureFlagRegistry::ENGAGIFY_PASSWORD_NEWSLETTER,
            FeatureFlagRegistry::ZALGO_THEME_ENABLED,
            FeatureFlagRegistry::VAPORGEIST_THEME_ENABLED,
            FeatureFlagRegistry::THEME_MENU_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGE_CACHE_ENABLED,
            FeatureFlagRegistry::PRIVATE_MESSAGE_TIMES_ENABLED,
            FeatureFlagRegistry::READING_MARGINS_ENABLED,
            FeatureFlagRegistry::DRAGGABLE_WINDOWS_ENABLED,
            FeatureFlagRegistry::OPEN_BESIDE_ENABLED,
            FeatureFlagRegistry::BESIDE_STACK_ENABLED,
            FeatureFlagRegistry::GUESTBOOK_ENABLED,
            FeatureFlagRegistry::ZEN_STRIP_ENABLED,
            FeatureFlagRegistry::DISCOVERIES_HOME_ENABLED,
            FeatureFlagRegistry::AGENT_CHECKIN_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_INLINE_PLAYER_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_FIRST_LINE_TITLES_ENABLED,
            FeatureFlagRegistry::MEDIA_EMBEDS_POSTERS_ENABLED,
            FeatureFlagRegistry::MUSIC_SLIDES_ENABLED,
            FeatureFlagRegistry::MUSIC_QUEUE_ENABLED,
            FeatureFlagRegistry::POST_RECORDS_ENABLED,
            FeatureFlagRegistry::PENDING_CHIP_APPROVAL_ENABLED,
            FeatureFlagRegistry::USAGE_REPORTS_ENABLED,
            FeatureFlagRegistry::VISIT_HISTORY_ENABLED,
            FeatureFlagRegistry::BACKLOG_ENABLED,
            FeatureFlagRegistry::PUSH_ENABLED,
            FeatureFlagRegistry::OWA_RESUME_ENABLED,
            FeatureFlagRegistry::OWA_INSTANT_LAUNCH_ENABLED,
            FeatureFlagRegistry::PLEDGES_ENABLED,
            FeatureFlagRegistry::THREAD_PORT_ENABLED,
            FeatureFlagRegistry::THREAD_PORT_GUESTS_ENABLED,
            FeatureFlagRegistry::INSTAGRAM_CLIP_ENABLED,
            FeatureFlagRegistry::FAST_NAVIGATION_ENABLED,
            FeatureFlagRegistry::NAV_CACHED_COPY_ENABLED,
            FeatureFlagRegistry::NEXT_PAGE_PREFETCH_ENABLED,
            FeatureFlagRegistry::LOADING_INDICATOR_ENABLED,
            FeatureFlagRegistry::POST_MARKDOWN_ENABLED,
            FeatureFlagRegistry::TAG_LINKS_ENABLED,
            FeatureFlagRegistry::THREAD_ACTIVITY_DRAWER_ENABLED,
            FeatureFlagRegistry::STATIC_PROFILE_PAGES_ENABLED,
            FeatureFlagRegistry::STATIC_DETAIL_PAGES_ENABLED,
            FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_ENABLED,
            FeatureFlagRegistry::DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED,
            FeatureFlagRegistry::AGENT_RESPONSE_REQUESTS_ENABLED,
            FeatureFlagRegistry::LLM_CONVERSATION_RECORDING_ENABLED,
            FeatureFlagRegistry::LLM_CONVERSATION_UI_ENABLED,
            FeatureFlagRegistry::FASTMOD_DATABASE_ENABLED,
            FeatureFlagRegistry::FAST_SCORING_ENABLED,
            FeatureFlagRegistry::FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED,
        ];
        $previous = [];
        foreach ($keys as $key) {
            $previous[$key] = getenv($key);
            putenv($key);
        }

        foreach ($values as $key => $value) {
            putenv($key . '=' . $value);
        }

        try {
            $callback();
        } finally {
            foreach ($keys as $key) {
                if ($previous[$key] === false) {
                    putenv($key);
                } else {
                    putenv($key . '=' . $previous[$key]);
                }
            }
        }
    }

    private function repositoryWithFeatureFlags(string $contents): string
    {
        $repositoryRoot = sys_get_temp_dir() . '/forum-rewrite-feature-flags-' . bin2hex(random_bytes(6));
        mkdir($repositoryRoot . '/records/instance', 0777, true);
        file_put_contents($repositoryRoot . '/records/instance/feature-flags.txt', $contents);

        return $repositoryRoot;
    }

    private function projectRootWithPrivateConfig(string $contents): string
    {
        $root = sys_get_temp_dir() . '/forum-rewrite-private-flags-' . bin2hex(random_bytes(6));
        mkdir($root . '/app', 0777, true);
        mkdir($root . '/forum-private', 0777, true);
        file_put_contents($root . '/forum-private/secrets.php', $contents);

        return $root . '/app';
    }
}
