<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

use ForumRewrite\ProfilePresentationContent;
use ForumRewrite\SiteProfileRegistry;

/**
 * Renders the static /about page. First slice of moving route-group
 * rendering out of Application.php - see
 * docs/plans/codebase_cleanup_audit_plan_v1.md (Phase 2).
 *
 * Takes Application::renderPageTemplate() as a bound closure (via first-class
 * callable syntax at the call site) rather than depending on Application
 * itself, so this class stays free of the surrounding god-object's surface
 * area. Later slices with more shared-state dependencies may need a
 * different seam.
 */
final class AboutPageController
{
    /**
     * @param \Closure(string, array<string, mixed>, string, string, string[]): string $renderPageTemplate
     * @param array<string, bool> $features Whether each feature an About link can require is on, by `requires` value
     * @param ?string $sourceRepositoryUrl SourceRepository::url(): listed under Find us as "Source code"; null hides it
     */
    public function __construct(
        private readonly \Closure $renderPageTemplate,
        private readonly array $features = [],
        private readonly ?string $sourceRepositoryUrl = null,
    ) {
    }

    public function render(): string
    {
        $aboutContent = ProfilePresentationContent::about(SiteProfileRegistry::active());
        if ($aboutContent['variant'] === 'short') {
            $aboutContent['advancedLinks'] = $this->availableLinks($aboutContent['advancedLinks']);
        }
        if ($this->sourceRepositoryUrl !== null) {
            $aboutContent['socialLinks'][] = ['label' => 'Source code', 'url' => $this->sourceRepositoryUrl];
        }

        return ($this->renderPageTemplate)(
            'about.php',
            ['aboutContent' => $aboutContent],
            'About',
            'about',
            [],
        );
    }

    /**
     * Drops links whose `requires` feature is off, so the template prints every link it gets.
     *
     * @param list<array{label:string, href:string, requires?:string}> $links
     * @return list<array{label:string, href:string, requires?:string}>
     */
    private function availableLinks(array $links): array
    {
        return array_values(array_filter(
            $links,
            fn (array $link): bool => !isset($link['requires']) || ($this->features[$link['requires']] ?? false),
        ));
    }
}
