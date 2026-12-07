<?php

declare(strict_types=1);

namespace ForumRewrite\Host;

use ForumRewrite\ProfilePresentationContent;
use ForumRewrite\SiteProfileRegistry;

/**
 * The words and live parts of the wait page for one state: busy, updating, failed or maintenance.
 * Shared by the hand-built page and the saved page, so both say the same thing. Never reads the
 * read model.
 */
final class WaitPageContent
{
    /** @param array<string, string> $details why a rebuild failed; shown closed, with Copy */
    private function __construct(
        public readonly string $state,
        public readonly string $title,
        public readonly string $heading,
        public readonly string $message,
        private readonly array $details,
        private readonly ?WaitProgress $progress,
        /** 'offer' shows "Read the saved copy"; 'reading' links back into it; null shows neither. */
        private readonly ?string $savedCopy = null,
    ) {
    }

    /** The same content offering the saved copy ('offer'), linking into it ('reading'), or not (null). */
    public function withSavedCopy(?string $mode): self
    {
        return new self($this->state, $this->title, $this->heading, $this->message, $this->details, $this->progress, $mode);
    }

    /** @param array<string, string> $details */
    public static function forState(string $state, array $details = [], ?WaitProgress $progress = null): self
    {
        if ($state === 'busy') {
            $busy = ProfilePresentationContent::busy(SiteProfileRegistry::active());
            return new self('busy', $busy['title'], $busy['heading'], $busy['message'], [], null);
        }
        [$state, $heading, $message] = match ($state) {
            'updating', 'rebuilding' => ['updating', 'Updating the site', 'The site got an update and is re-reading its history. This page reloads on its own when it’s done.'],
            'failed' => ['failed', 'This update didn’t finish', ($details['next_try'] ?? '') === 'none today'
                ? 'The site’s data update stopped and won’t try again on its own today. The operator can run it again with ./v3 rebuild.'
                : 'The site’s data update stopped. It will try again on its own' . self::inAbout($details['next_try'] ?? null) . '; this page keeps checking.'],
            default => ['maintenance', 'Down for maintenance', 'This site needs maintenance. This page will keep checking.'],
        };

        return new self($state, $heading, $heading, $message,
            $details === [] ? [] : ['step' => 'read-model rebuild'] + $details,
            $state === 'updating' ? $progress : null);
    }

    /** Step and count, a bar, when it started and time left; a looping bar when nothing is known yet. */
    public function progressHtml(): string
    {
        if ($this->details !== []) {
            return '';
        }
        $p = $this->progress;
        if ($p === null) {
            return '<div class="wait-page__progress" aria-hidden="true"></div>';
        }
        $bar = $p->total !== null && $p->total > 0
            ? '<div class="wait-page__progress wait-page__progress--known" aria-hidden="true"><span style="width:'
                . max(2, min(100, (int) floor(100 * (int) $p->done / $p->total))) . '%"></span></div>'
            : '<div class="wait-page__progress" aria-hidden="true"></div>';
        $facts = array_filter([$p->stepText(), $p->startedText(), $p->timeLeftText()]);

        return '<div class="wait-page__status">' . $bar . '<ul class="wait-page__facts">'
            . implode('', array_map(static fn (string $fact): string => '<li>' . self::e($fact) . '</li>', $facts))
            . '</ul></div>';
    }

    /** Closed Details with Copy, for a failed update. */
    public function detailsHtml(): string
    {
        if ($this->details === []) {
            return '';
        }
        $lines = [];
        foreach ($this->details as $key => $value) {
            $lines[] = str_replace('_', ' ', (string) $key) . ': ' . $value;
        }
        $lines[] = 'time: ' . gmdate('Y-m-d\TH:i:s\Z');

        return '<details class="wait-page__details"><summary>Details</summary><pre>' . self::e(implode("\n", $lines)) . '</pre>'
            . '<button type="button" onclick="var t=this.previousElementSibling.textContent,b=this;navigator.clipboard&&navigator.clipboard.writeText(t).then(function(){b.textContent=\'Copied\';});">Copy</button></details>';
    }

    /** What still works while the site waits. */
    public function linksHtml(): string
    {
        if ($this->state === 'busy') {
            return '';
        }
        $items = [];
        if ($this->savedCopy === 'offer') {
            $items[] = '<li><form method="post" action="' . SavedCopy::START_PATH . '"><button type="submit">Read the saved copy</button></form></li>';
        } elseif ($this->savedCopy === 'reading') {
            $items[] = '<li><a href="/">This page isn’t in the saved copy; open its home page</a></li>';
        }
        $items[] = '<li><a href="/docs/">Platform Docs</a></li>';

        return '<div class="wait-page__links"><p>While you wait</p><ul>' . implode('', $items) . '</ul></div>';
    }

    /** " in about 15 minutes" from a next-try time (UTC), so no time zone is needed; empty when unknown. */
    private static function inAbout(?string $when): string
    {
        $at = $when === null ? false : strtotime($when);
        if ($at === false) {
            return '';
        }
        $minutes = (int) ceil(($at - time()) / 60);

        return $minutes <= 1 ? ' in a minute or so' : ' in about ' . $minutes . ' minutes';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
