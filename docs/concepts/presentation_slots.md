# Presentation slots

Purpose: Select existing page and layout variants for each site profile.
Scenario: MIT Rap Club selects the short About variant, showing its introductory paragraphs and social links.
Sources: [profiles](../../src/ForumRewrite/SiteProfileRegistry.php), [registered choices](../../src/ForumRewrite/PresentationSlotRegistry.php), [editorial content](../../src/ForumRewrite/ProfilePresentationContent.php), [About template](../../templates/pages/about.php) and its [short](../../templates/partials/about_short.php) and [full](../../templates/partials/about_full.php) variants, [profile tests](../../tests/SiteProfileRegistryTest.php), [content tests](../../tests/ProfilePresentationContentTest.php).
Boundary: SiteProfileRegistry validates every [site profile](site_profile.md) before choosing the active one. An unset slot uses its fallback: the editorial fallback is the unbranded `plain` copy, and the favicon fallback is the plain mark (ZenMemes selects its own `zenmemes` favicon). Each explicit selection must match a registered choice. Renaming a choice requires updating its profile selections together; an invalid selection prevents all profiles from starting.
