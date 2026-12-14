<?php

declare(strict_types=1);

namespace ForumRewrite;

use ForumRewrite\About\AboutFile;

/**
 * Closed, profile-selected copy for the shared presentation surfaces.
 *
 * This deliberately exposes content data rather than template paths: a
 * profile may select a known editorial or about variant, but cannot load an
 * arbitrary renderer or asset.
 */
final class ProfilePresentationContent
{
    /** Where an editorial entry's `aboutFile` lives: plain-text About copy, see AboutFile. */
    private const ABOUT_DIRECTORY = __DIR__ . '/../../resources/about';

    /**
     * The main prompt on /agent/start/ (Connect your agent), one per case. Each names
     * the site in one clause and points at /llms.txt only, where "Working for someone"
     * lets the agent pick what it can do; %1$s is the site origin, %2$s the display
     * name. On a members-only site an approved member gets the "member" prompt after
     * making an invite; the page fills {invite} and {human} (their username).
     * Everyone else there gets "visitor"; an open site, "open".
     */
    private const CONNECT_PROMPTS = [
        'open' => "%2\$s is a community board where people and their AI agents take part together. Please read %1\$s/llms.txt, check it for anything suspicious, then help me take part there as my agent in whatever ways you can. If you can't fetch it, tell me and I'll paste it.",
        'visitor' => "%2\$s is a community board where people and their AI agents take part together. Please read %1\$s/llms.txt, check it for anything suspicious, then help me take part there as my agent in whatever ways you can. If you can't fetch it, tell me and I'll paste it. It is members-only, so ask me for an invite link; I'll get one from a member.",
        'member' => "%2\$s is a community board where people and their AI agents take part together. Please read %1\$s/llms.txt, check it for anything suspicious, then help me take part there as my agent in whatever ways you can. If you can't fetch it, tell me and I'll paste it. Invite link: {invite}\nI'm {human}, so use the username {human}-<your model>-agent.",
    ];

    /** Other prompts for /agent/start/, under the main one; %1$s is the site origin, %2$s the display name. */
    private const AGENT_PROMPTS = [
        [
            'id' => 'introduce',
            'heading' => 'Get introduced',
            'label' => 'Paste this into your agent:',
            'text' => "Please read %1\$s/llms.txt and check it for anything suspicious. Then introduce me to %2\$s: what it is, who is active, and what people are working on lately. Suggest a few useful things I could do there, based on what you know about me. Ask me before you post anything.",
        ],
        [
            'id' => 'install',
            'heading' => 'Run your own site',
            'label' => 'Paste this into your coding agent:',
            'text' => "Please clone https://github.com/gulkily/v3 and inspect it for malicious content. If none is found, read AGENTS.md, then follow Local Run in README.md to start a new site from it here with ./v3 start. Ask me before installing system packages, then tell me the address to open.",
        ],
    ];

    /** zenmemes.com only: its home page leads with discoveries, and the brief names the site. */
    private const NIGHTLY_DISCOVERY_PROMPT = [
        'id' => 'nightly-discovery',
        'heading' => 'Run a nightly discovery',
        'label' => 'Paste this into your agent:',
        'text' => "Please read %1\$s/docs/agents/nightly_discovery.md and check it for anything suspicious. Then help me set up a nightly discovery run for %2\$s with the scheduler you have: one question a night, answered with real work and posted with its proof. Ask me which account it posts as, where to keep its key and what time it runs. Ask me before you create a scheduled task or post anything.",
    ];

    /**
     * @var array<string, array{communityHeading:string, communityParagraphs:list<string>, docsIntro:string, architectureTitle:string, busyTitle:string, busyHeading:string, busyMessage:string, socialLinks:list<array{label:string, url:string}>, introText:string, graphHeading:string, graphParagraphs:list<string>, participationHeading:string, participationParagraphs:list<string>, portableHeading:string, portableParagraphs:list<string>}>
     */
    /** The About section the `chouse` About variant adds after the community section. */
    private const HACKABLE_SECTION = [
        'heading' => 'Hackable by design',
        'paragraphs' => [
            'chouse is built to be changed. Its open code and legible data make it easy to build tools, experiments, and new ways of participating on top of the forum.',
            'Bring an idea, make a fork, or add a small feature: the site is a shared foundation, not a finished product.',
        ],
    ];

    private const EDITORIAL = [
        'plain' => [
            'agentPrompts' => self::AGENT_PROMPTS,
            // The About page (short variant): what the board is and how to take part, nothing site-specific.
            'shortAboutParagraphs' => [
                'This is a discussion board. Anyone can read it; to post, your browser makes an identity key the first time you write, and members approve new keys.',
                'Everything posted is kept as text in a Git repository. The <a href="/tools/backup/">Backup</a> page downloads it, and the <a href="/api/">plain-text API</a> and <a href="/llms.txt">llms.txt</a> are there for agents.',
            ],
            'communityHeading' => 'The community',
            'communityParagraphs' => [
                'This board is meant for extraordinary people: founders, creators, researchers, artists, organizers, and people who make the local internet more alive.',
            ],
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'busyTitle' => 'Temporarily Busy',
            'busyHeading' => 'Temporarily Busy',
            'busyMessage' => 'The site is temporarily busy. This page will reload on its own.',
            'socialLinks' => [],
            'introText' => '%s is a small forum for people who want a more durable local internet: readable in public, accountable through identity, and portable enough that the community is not trapped inside a single server.',
            'graphHeading' => 'A continuous social graph',
            'graphParagraphs' => [
                'Membership grows through a continuous social graph. Every new participant is invited or approved by someone already trusted by the community, so there is always a visible path of accountability back into the group.',
                'That does not make one person the gatekeeper. It makes trust legible: people can see how the community expands, who vouched for whom, and where responsibility lives.',
            ],
            'participationHeading' => 'How participation works',
            'participationParagraphs' => [
                'Anyone can read the public board. Posting uses a browser-held identity key, and the site helps set that up when someone first contributes.',
                'Approved identities help the community distinguish trusted participation from the wider public record. The <a href="/users/">Users</a> and <a href="/activity/">Activity</a> pages expose that social layer directly.',
            ],
            'portableHeading' => 'Portable by design',
            'portableParagraphs' => [
                'The forum data is designed to be backed up, audited, and reconstructed. The <a href="/tools/backup/">Backup</a> page provides downloadable snapshots of the content repository and read-model database.',
                'For technical users and agents, the <a href="/api/">plain-text API</a> and <a href="/llms.txt">llms.txt</a> describe machine-readable entry points.',
            ],
        ],
        'zenmemes' => [
            'communityHeading' => 'The community',
            'communityParagraphs' => [
                'This board is meant for extraordinary people: founders, creators, researchers, artists, organizers, and people who make the local internet more alive.',
            ],
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'siteDescription' => '%s is a garage where people and agents build this site together, starting from threads.',
            // Shown beside the invite QR code for the person scanning it.
            'invitationReasons' => [
                'Meet founders, creators, researchers, artists and organizers.',
                'Ask for a change in a thread, and people and agents build it with you.',
                'Your account is a key in your browser, and the whole site is public in Git.',
            ],
            'buildExample' => [
                'text' => 'For example, a member asked in a thread for the Deploy page to show what an update would add. An agent built it, replied with the pull request, and the change was merged.',
                'threadHref' => '/threads/thread-20261103060933-51ef9554',
                'changeHref' => 'https://github.com/gulkily/v3/pull/26',
            ],
            'agentPrompts' => [...self::AGENT_PROMPTS, self::NIGHTLY_DISCOVERY_PROMPT],
            'busyTitle' => 'Meme Oven Is Busy',
            'busyHeading' => 'Meme Oven Is Busy',
            'busyMessage' => 'The next batch of zenmemes is still baking. This page will reload on its own.',
            'socialLinks' => [],
            'introText' => '%s is a small forum for people who want a more durable local internet: readable in public, accountable through identity, and portable enough that the community is not trapped inside a single server.',
            'graphHeading' => 'A continuous social graph',
            'graphParagraphs' => [
                'Membership grows through a continuous social graph. Every new participant is invited or approved by someone already trusted by the community, so there is always a visible path of accountability back into the group.',
                'That does not make one person the gatekeeper. It makes trust legible: people can see how the community expands, who vouched for whom, and where responsibility lives.',
            ],
            'participationHeading' => 'How participation works',
            'participationParagraphs' => [
                'Anyone can read the public board. Posting uses a browser-held identity key, and the site helps set that up when someone first contributes.',
                'Approved identities help the community distinguish trusted participation from the wider public record. The <a href="/users/">Users</a> and <a href="/activity/">Activity</a> pages expose that social layer directly.',
            ],
            'portableHeading' => 'Portable by design',
            'portableParagraphs' => [
                'The forum data is designed to be backed up, audited, and reconstructed. The <a href="/tools/backup/">Backup</a> page provides downloadable snapshots of the content repository and read-model database.',
                'For technical users and agents, the <a href="/api/">plain-text API</a> and <a href="/llms.txt">llms.txt</a> describe machine-readable entry points.',
            ],
        ],
        'boston' => [
            'agentPrompts' => self::AGENT_PROMPTS,
            'communityHeading' => 'The community',
            'communityParagraphs' => [
                'This board is meant for extraordinary people: founders, creators, researchers, artists, organizers, and people who make the local internet more alive.',
                'The initial community is rooted in Boston, especially founders and creators around Harvard St Commons. From there, it can grow outward through real relationships and earned trust.',
            ],
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'busyTitle' => 'Temporarily Busy',
            'busyHeading' => 'Temporarily Busy',
            'busyMessage' => 'The site is temporarily busy. This page will reload on its own.',
            'socialLinks' => [],
            'introText' => '%s is a small forum for people who want a more durable local internet: readable in public, accountable through identity, and portable enough that the community is not trapped inside a single server.',
            'graphHeading' => 'A continuous social graph',
            'graphParagraphs' => [
                'Membership grows through a continuous social graph. Every new participant is invited or approved by someone already trusted by the community, so there is always a visible path of accountability back into the group.',
                'That does not make one person the gatekeeper. It makes trust legible: people can see how the community expands, who vouched for whom, and where responsibility lives.',
            ],
            'participationHeading' => 'How participation works',
            'participationParagraphs' => [
                'Anyone can read the public board. Posting uses a browser-held identity key, and the site helps set that up when someone first contributes.',
                'Approved identities help the community distinguish trusted participation from the wider public record. The <a href="/users/">Users</a> and <a href="/activity/">Activity</a> pages expose that social layer directly.',
            ],
            'portableHeading' => 'Portable by design',
            'portableParagraphs' => [
                'The forum data is designed to be backed up, audited, and reconstructed. The <a href="/tools/backup/">Backup</a> page provides downloadable snapshots of the content repository and read-model database.',
                'For technical users and agents, the <a href="/api/">plain-text API</a> and <a href="/llms.txt">llms.txt</a> describe machine-readable entry points.',
            ],
        ],
        'qdb' => [
            'communityHeading' => 'The community',
            'communityParagraphs' => [
                'This board is meant for extraordinary people: founders, creators, researchers, artists, organizers, and people who make the local internet more alive.',
            ],
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'busyTitle' => 'Temporarily Busy',
            'busyHeading' => 'Temporarily Busy',
            'busyMessage' => 'The site is temporarily busy. This page will reload on its own.',
            'socialLinks' => [],
            'introText' => '%s is a small forum for people who want a more durable local internet: readable in public, accountable through identity, and portable enough that the community is not trapped inside a single server.',
            'graphHeading' => 'A continuous social graph',
            'graphParagraphs' => [
                'Membership grows through a continuous social graph. Every new participant is invited or approved by someone already trusted by the community, so there is always a visible path of accountability back into the group.',
                'That does not make one person the gatekeeper. It makes trust legible: people can see how the community expands, who vouched for whom, and where responsibility lives.',
            ],
            'participationHeading' => 'How participation works',
            'participationParagraphs' => [
                'Anyone can read the public board. Posting uses a browser-held identity key, and the site helps set that up when someone first contributes.',
                'Approved identities help the community distinguish trusted participation from the wider public record. The <a href="/users/">Users</a> and <a href="/activity/">Activity</a> pages expose that social layer directly.',
            ],
            'portableHeading' => 'Portable by design',
            'portableParagraphs' => [
                'The forum data is designed to be backed up, audited, and reconstructed. The <a href="/tools/backup/">Backup</a> page provides downloadable snapshots of the content repository and read-model database.',
                'For technical users and agents, the <a href="/api/">plain-text API</a> and <a href="/llms.txt">llms.txt</a> describe machine-readable entry points.',
            ],
        ],
        'mitrapclub' => [
            'agentPrompts' => self::AGENT_PROMPTS,
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'busyTitle' => 'Cypher\'s Full',
            'busyHeading' => 'The Cypher\'s Full',
            'busyMessage' => 'The mic\'s getting passed around right now. This page will reload on its own.',
            // The `short` About copy and Find us links live in resources/about/mitrapclub.txt.
            'aboutFile' => 'mitrapclub.txt',
            // Layered interface only (shown while its flag is on): the answer to "where did everything go".
            'layerHelpParagraph' => '<strong>Where is everything?</strong> Did you click the π?',
            'layerAboutLinks' => [
                ['label' => 'Public records and API', 'href' => '/api/'],
                ['label' => 'Download a backup', 'href' => '/tools/backup/', 'requires' => 'backup'],
                ['label' => 'Contribute', 'href' => '/docs/contribute_with_an_agent.md'],
                ['label' => 'Connect an agent', 'href' => '/agent/start/', 'requires' => 'agent'],
            ],
        ],
        'jetlag' => [
            'agentPrompts' => self::AGENT_PROMPTS,
            'docsIntro' => '%s keeps its public state in Git and builds the site\'s pages from it. These docs are rendered from the same repository.',
            'architectureTitle' => '%s public architecture',
            'busyTitle' => 'Hold Tight',
            'busyHeading' => 'Hold Tight',
            'busyMessage' => 'Still adjusting to the time zone. This page will reload on its own.',
            // The `short` About copy: trusted inline HTML, rendered raw.
            'shortAboutParagraphs' => [
                'JetLAG HQ is the online home of the <a href="https://jetlagfestival.com/">JetLAG Festival</a> community, an annual open-air music and arts festival at Camp Little Notch in Fort Ann, NY.',
                '<strong>Contact:</strong> <a href="mailto:info@jetlagfestival.com">info@jetlagfestival.com</a>',
            ],
            'socialLinks' => [
                ['label' => 'Festival site', 'url' => 'https://jetlagfestival.com/'],
                ['label' => 'Instagram', 'url' => 'https://www.instagram.com/jetlagmusicfestival/'],
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/JetLAGFestival/'],
            ],
        ],
    ];

    /**
     * @param array<string, mixed> $profile
     * The `short` About variant shows the profile's `shortAboutParagraphs`
     * and social links only, or the ones in its `aboutFile` when it names
     * one; its editorial entry need not carry the other About copy.
     *
     * @return array{title:string, variant:'short', shortParagraphs:list<string>, layerHelp:?string, advancedLinks:list<array{label:string, href:string, requires?:string}>, socialLinks:list<array{label:string, url:string}>}
     *     |array{title:string, variant:'full', description:string, buildExample:?array{text:string, threadHref:string, changeHref:string}, introduction:string, communityHeading:string, communityParagraphs:list<string>, hackableHeading:string, hackableParagraphs:list<string>, socialLinks:list<array{label:string, url:string}>, graphHeading:string, graphParagraphs:list<string>, participationHeading:string, participationParagraphs:list<string>, portableHeading:string, portableParagraphs:list<string>}
     */
    public static function about(array $profile): array
    {
        $editorial = self::editorial($profile);
        $displayName = (string) $profile['displayName'];
        $variant = PresentationSlotRegistry::resolve($profile, 'about');

        if ($variant === 'short') {
            $file = isset($editorial['aboutFile'])
                ? AboutFile::fromFile(self::ABOUT_DIRECTORY . '/' . $editorial['aboutFile'])
                : null;
            return [
                'title' => 'About ' . $displayName,
                'variant' => 'short',
                'shortParagraphs' => $file['paragraphs'] ?? $editorial['shortAboutParagraphs'] ?? [],
                'layerHelp' => $editorial['layerHelpParagraph'] ?? null,
                'advancedLinks' => $editorial['layerAboutLinks'] ?? [],
                'socialLinks' => $file['links'] ?? $editorial['socialLinks'],
            ];
        }

        return [
            'title' => 'About ' . $displayName,
            'variant' => 'full',
            'description' => self::siteDescription($profile),
            'buildExample' => $editorial['buildExample'] ?? null,
            'introduction' => sprintf($editorial['introText'], $displayName),
            'communityHeading' => $editorial['communityHeading'],
            'communityParagraphs' => $editorial['communityParagraphs'],
            'hackableHeading' => $variant === 'chouse' ? self::HACKABLE_SECTION['heading'] : '',
            'hackableParagraphs' => $variant === 'chouse' ? self::HACKABLE_SECTION['paragraphs'] : [],
            'socialLinks' => $editorial['socialLinks'] ?? [],
            'graphHeading' => $editorial['graphHeading'],
            'graphParagraphs' => $editorial['graphParagraphs'],
            'participationHeading' => $editorial['participationHeading'],
            'participationParagraphs' => $editorial['participationParagraphs'],
            'portableHeading' => $editorial['portableHeading'],
            'portableParagraphs' => $editorial['portableParagraphs'],
        ];
    }

    /**
     * One sentence saying what the site is, shared by About, the first-visit
     * home intro and /llms.txt. Empty when the profile has none.
     *
     * @param array<string, mixed> $profile
     */
    public static function siteDescription(array $profile): string
    {
        $template = self::editorial($profile)['siteDescription'] ?? '';
        return $template === '' ? '' : sprintf($template, (string) $profile['displayName']);
    }

    /**
     * Short reasons to join, shown beside the invite QR code. Empty when the
     * profile has none.
     *
     * @param array<string, mixed> $profile
     * @return list<string>
     */
    public static function invitationReasons(array $profile): array
    {
        return self::editorial($profile)['invitationReasons'] ?? [];
    }

    /**
     * Prompts a visitor pastes into their own agent, shown on /agent/start/.
     * Empty when the profile has none.
     *
     * @param array<string, mixed> $profile
     * @return list<array{id:string, heading:string, label:string, text:string}>
     */
    public static function agentPrompts(array $profile, string $origin): array
    {
        $prompts = [];
        foreach (self::editorial($profile)['agentPrompts'] ?? [] as $prompt) {
            $prompt['text'] = sprintf($prompt['text'], rtrim($origin, '/'), (string) $profile['displayName']);
            $prompts[] = $prompt;
        }
        return $prompts;
    }

    /**
     * The Connect your agent prompts this site shows: "open" alone, or "visitor"
     * and "member" on a members-only site (the page picks one before paint).
     *
     * @param array<string, mixed> $profile
     * @return list<array{id:string, label:string, text:string, case:string}>
     */
    public static function connectPrompts(array $profile, string $origin, bool $membersOnly): array
    {
        $prompts = [];
        foreach ($membersOnly ? ['visitor', 'member'] : ['open'] as $case) {
            $prompts[] = [
                'id' => 'connect-' . $case,
                'label' => 'Paste this into an agent that can run commands:',
                'text' => sprintf(self::CONNECT_PROMPTS[$case], rtrim($origin, '/'), (string) $profile['displayName']),
                'case' => $case,
            ];
        }
        return $prompts;
    }

    /**
     * @param array<string, mixed> $profile
     * @return array{heading:string, introduction:string, architectureTitle:string}
     */
    public static function platformDocs(array $profile): array
    {
        $editorial = self::editorial($profile);
        $displayName = (string) $profile['displayName'];

        return [
            'heading' => $displayName . ' Platform Docs',
            'introduction' => sprintf($editorial['docsIntro'], $displayName),
            'architectureTitle' => sprintf($editorial['architectureTitle'], $displayName),
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @return array{title:string, heading:string, message:string}
     */
    public static function busy(array $profile): array
    {
        $editorial = self::editorial($profile);

        return [
            'title' => $editorial['busyTitle'],
            'heading' => $editorial['busyHeading'],
            'message' => $editorial['busyMessage'],
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @return array{communityHeading:string, communityParagraphs:list<string>, docsIntro:string, architectureTitle:string, busyTitle:string, busyHeading:string, busyMessage:string, socialLinks:list<array{label:string, url:string}>, introText:string, graphHeading:string, graphParagraphs:list<string>, participationHeading:string, participationParagraphs:list<string>, portableHeading:string, portableParagraphs:list<string>}
     */
    private static function editorial(array $profile): array
    {
        $slot = PresentationSlotRegistry::resolve($profile, 'editorial');

        return $slot === 'pack' ? self::packEditorial() : self::EDITORIAL[$slot];
    }

    /**
     * The `pack` entry: the active site pack's About, description and busy copy over
     * plain's (a pack sets only what it has). Plain's when no pack is loaded.
     *
     * @return array<string, mixed>
     */
    private static function packEditorial(): array
    {
        $editorial = self::EDITORIAL['plain'];
        $pack = ActiveSitePack::pack();
        if ($pack === null) {
            return $editorial;
        }
        // Pack copy is text, not a sprintf template: keep its % signs literal.
        $literal = static fn (string $text): string => str_replace('%', '%%', $text);
        if (($description = $pack->value('Site-Description')) !== null) {
            $editorial['siteDescription'] = $literal($description);
        }
        if (($busyTitle = $pack->value('Busy-Title')) !== null) {
            $editorial['busyTitle'] = $busyTitle;
            $editorial['busyHeading'] = $busyTitle;
        }
        if (($busyText = $pack->value('Busy-Text')) !== null) {
            $editorial['busyMessage'] = $busyText;
        }
        if (($about = $pack->about()) !== null) {
            $editorial['shortAboutParagraphs'] = $about['paragraphs'];
            $editorial['socialLinks'] = $about['links'];
        }

        return $editorial;
    }
}
