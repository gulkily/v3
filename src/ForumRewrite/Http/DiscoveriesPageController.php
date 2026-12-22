<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use DateTimeImmutable;
use ForumRewrite\ReadModel\Discoveries;
use ForumRewrite\ReadModel\ThreadRepository;
use ForumRewrite\SiteProfileRegistry;
use ForumRewrite\Support\FeatureFlags\FeatureFlagRegistry;

/**
 * The discoveries home page: a site whose profile chooses `homePage => discoveries`
 * opens `/` with its newest discovery (Discoveries), earlier ones under it, and the
 * board one link away at /threads/. render() returns null whenever the page should
 * not show (flag off, another home page, no discoveries, or an error picking them),
 * and the caller shows the board as before.
 */
final class DiscoveriesPageController
{
    /** Characters of the lead's opening text, cut at a paragraph where possible. */
    private const OPENING_TEXT_LIMIT = 600;

    /** What the composer opens with for a suggested question: who it helps, then the answer choices. */
    private const QUESTION_OUTLINE = "Who it helps: \n\nA. \nB. \nC. ";

    /** @param \Closure(): DateTimeImmutable|null $clock */
    public function __construct(
        private readonly RouteServices $routeServices,
        private readonly ?\Closure $clock = null,
    ) {}

    public static function applies(\ForumRewrite\Support\FeatureFlags\FeatureFlagEvaluator $flags): bool
    {
        return SiteProfileRegistry::homePage() === 'discoveries'
            && SiteProfileRegistry::discoveryTags() !== []
            && $flags->isEnabled(FeatureFlagRegistry::DISCOVERIES_HOME_ENABLED);
    }

    public function render(): ?string
    {
        if (!self::applies($this->routeServices->featureFlags())) {
            return null;
        }
        try {
            $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now');
            $selected = Discoveries::load($this->routeServices->pdo(), SiteProfileRegistry::discoveryTags(), $now);
            if ($selected['lead'] === null && $selected['earlier'] === []) {
                return null;
            }
            $rows = $this->boardRows(array_merge($selected['lead'] === null ? [] : [$selected['lead']], $selected['earlier']));
        } catch (\Throwable $error) {
            // The home page must never break: log it and show the board.
            error_log('Discoveries home page fell back to the board: ' . $error::class . ': ' . $error->getMessage());

            return null;
        }
        $lead = null;
        if ($selected['lead'] !== null && isset($rows[$selected['lead']['root_post_id']])) {
            $lead = $rows[$selected['lead']['root_post_id']];
            $lead['opening_text'] = self::openingText($lead);
            $lead['discovered_at'] = $selected['lead']['discovered_at'];
        }
        $earlier = [];
        foreach ($selected['earlier'] as $row) {
            if (isset($rows[$row['root_post_id']])) {
                $earlier[] = $rows[$row['root_post_id']];
            }
        }
        $flags = $this->routeServices->featureFlags();
        $earlier = \ForumRewrite\Images\ListThumbnails::attach(
            $this->routeServices->pdo(),
            $this->routeServices->repositoryRoot(),
            $flags->isEnabled(FeatureFlagRegistry::LIST_THUMBNAILS_ENABLED),
            $earlier,
            'root_post_id',
            true,
        );
        $tags = SiteProfileRegistry::discoveryTags();
        $zenTags = SiteProfileRegistry::zenStripTags();

        return $this->routeServices->renderPageTemplate(
            'discoveries.php',
            [
                'lead' => $lead,
                'earlier' => $earlier,
                'allHref' => '/tags/' . implode('+', $tags),
                'suggestHref' => '/compose/thread?board_tags=' . Discoveries::QUESTION_TAG . '&body=' . rawurlencode(self::QUESTION_OUTLINE),
                'zenHref' => $zenTags !== [] && $flags->isEnabled(FeatureFlagRegistry::ZEN_STRIP_ENABLED)
                    ? ($flags->isEnabled(FeatureFlagRegistry::IMAGE_GALLERY_ENABLED) ? '/gallery/?view=zen' : '/tags/' . implode('+', $zenTags))
                    : null,
            ],
            BoardPageController::boardTitle(),
            'board',
        );
    }

    /**
     * Board rows (with root bodies) for the given discoveries, keyed by thread ID.
     *
     * @param list<array<string, mixed>> $selected
     * @return array<string, array<string, mixed>>
     */
    private function boardRows(array $selected): array
    {
        $wanted = array_flip(array_column($selected, 'root_post_id'));
        $rows = [];
        foreach (ThreadRepository::fetchThreads($this->routeServices->pdo()) as $thread) {
            $id = (string) ($thread['root_post_id'] ?? '');
            if (isset($wanted[$id])) {
                $rows[$id] = $thread;
            }
        }

        return $rows;
    }

    /**
     * The lead's opening paragraphs as plain text, without its first line when that
     * line is the title, cut at a paragraph near the limit.
     *
     * @param array<string, mixed> $thread
     * @return list<string>
     */
    public static function openingText(array $thread): array
    {
        $format = $thread['root_post_body_format'] ?? null;
        $blocks = preg_split('/\n\s*\n/', str_replace("\r\n", "\n", (string) ($thread['root_post_body'] ?? $thread['body_preview'] ?? ''))) ?: [];
        $paragraphs = [];
        foreach ($blocks as $block) {
            // A Markdown table or code block reads as run-together words once flattened,
            // so the excerpt ends before the first one; the thread shows it whole.
            if ($format === 'markdown' && preg_match('/^(?:\s*\||\s*(?:`{3,}|~{3,})|(?: {4}|\t)\S)/', ltrim($block, "\n")) === 1) {
                // A line that only introduces the block ("To check it:") goes with it.
                if (count($paragraphs) > 1 && str_ends_with((string) end($paragraphs), ':')) {
                    array_pop($paragraphs);
                }
                break;
            }
            $paragraph = trim(\ForumRewrite\Support\PostText::plainPreview($block, $format));
            if ($paragraph !== '') {
                $paragraphs[] = $paragraph;
            }
        }
        $subject = trim((string) ($thread['subject'] ?? ''));
        if ($paragraphs !== [] && $subject !== '' && trim($paragraphs[0]) === $subject) {
            array_shift($paragraphs);
        }
        $kept = [];
        $length = 0;
        foreach ($paragraphs as $paragraph) {
            if ($kept !== [] && $length + strlen($paragraph) > self::OPENING_TEXT_LIMIT) {
                break;
            }
            if ($kept === [] && strlen($paragraph) > self::OPENING_TEXT_LIMIT) {
                $paragraph = rtrim(mb_substr($paragraph, 0, self::OPENING_TEXT_LIMIT)) . '…';
            }
            $kept[] = $paragraph;
            $length += strlen($paragraph);
        }

        return $kept;
    }
}
