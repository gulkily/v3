<?php

declare(strict_types=1);

namespace ForumRewrite;

use InvalidArgumentException;

final class BrowserRuntimeProfile
{
    private const OFFLINE_CACHE_VERSION = 16;

    /**
     * @param array<string, mixed> $profile
     * @return array{namespace:string,themeStorageKey:string,threadDensityStorageKey:string,layerStorageKey:string,readingMarginsStorageKey:string,windowControlsStorageKey:string,openBesideStorageKey:string,openBesidePaneStorageKey:string,openBesideStackStorageKey:string,weekStartStorageKey:string,messageTimesStorageKey:string,resumeStorageKey:string,toyStateStoragePrefix:string,collapsedWindowsStorageKey:string,offlineCachePrefix:string,offlineCacheName:string,offlineDiagnosticKey:string,manifestName:string,manifestShortName:string}
     */
    public static function fromProfile(array $profile): array
    {
        $namespace = $profile['browserNamespace'] ?? null;
        $displayName = $profile['displayName'] ?? null;
        if (!is_string($namespace) || preg_match('/^[a-z][a-z0-9-]*$/', $namespace) !== 1 || !is_string($displayName) || $displayName === '') {
            throw new InvalidArgumentException('Profile requires a valid browser runtime identity.');
        }

        $offlineCachePrefix = $namespace . '-offline-reader-';
        // The installed app's name: the profile's appName, or the display name capitalized.
        $appName = is_string($profile['appName'] ?? null) && $profile['appName'] !== '' ? $profile['appName'] : ucfirst($displayName);

        return [
            'namespace' => $namespace,
            'themeStorageKey' => 'forum-' . $namespace . '-theme',
            'threadDensityStorageKey' => 'forum-' . $namespace . '-thread-density',
            // Layered interface: this browser's copy of the layer setting (the cookie is the other copy; see LayerSetting).
            'layerStorageKey' => 'forum-' . $namespace . '-layer',
            'readingMarginsStorageKey' => 'forum-' . $namespace . '-reading-margins',
            // Window controls (theme-bubblegum.js): 'off' when turned off in Preferences; the posts collapsed in this browser.
            'windowControlsStorageKey' => 'forum-' . $namespace . '-window-controls',
            'collapsedWindowsStorageKey' => 'forum-' . $namespace . '-collapsed-windows',
            // Open beside (open_beside.js): 'on' when the reader turned the mode on; the page shown in the pane.
            'openBesideStorageKey' => 'forum-' . $namespace . '-open-beside',
            'openBesidePaneStorageKey' => 'forum-' . $namespace . '-open-beside-pane',
            // Beside stack: the pages in the pane, top to bottom, and its scroll position.
            'openBesideStackStorageKey' => 'forum-' . $namespace . '-open-beside-stack',
            // Calendar: 'sunday' or 'monday' once chosen in Preferences; the site's calendarWeekStart otherwise.
            'weekStartStorageKey' => 'forum-' . $namespace . '-week-start',
            // Message times (dm_timestamps): 'on' or 'off' once chosen; no value means times show on tap.
            'messageTimesStorageKey' => 'forum-' . $namespace . '-message-times',
            // Installed app (owa_resume): the page and scroll position left last; a session mark per app launch.
            'resumeStorageKey' => 'forum-' . $namespace . '-resume',
            // Toys (toys.js): what each toy asked to keep, under this and the toy's name.
            'toyStateStoragePrefix' => 'forum-' . $namespace . '-toy-',
            'offlineCachePrefix' => $offlineCachePrefix,
            'offlineCacheName' => $offlineCachePrefix . 'v' . self::OFFLINE_CACHE_VERSION,
            'offlineDiagnosticKey' => $namespace . '-offline-registration-error',
            'manifestName' => $appName,
            'manifestShortName' => $appName,
        ];
    }
}
