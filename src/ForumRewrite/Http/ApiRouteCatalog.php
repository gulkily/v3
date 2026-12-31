<?php

declare(strict_types=1);

namespace ForumRewrite\Http;

/**
 * The one list of `/api/` routes. The `/api/` index and `/llms.txt` render
 * from it, and ApiRouteCatalogTest compares it with the router so a new or
 * removed route cannot go unlisted.
 */
final class ApiRouteCatalog
{
    public const ACCESS_LEGEND = [
        'public' => 'no identity needed',
        'anonymous' => 'unsigned write; never attributed to an identity',
        'signed' => 'detached armored OpenPGP signature; prepare returned bytes or construct the documented client-signed bundle',
        'hint' => 'unsigned; uses the identity hint cookie',
        'session' => 'authenticated identity (signed auth_challenge)',
        'member' => 'approved identity',
        'operator' => 'root-approved operator identity',
        'testing' => 'test instances only',
        'retired' => 'always returns an error; kept for old clients',
    ];

    /**
     * @return list<array{method:string,path:string,access:string,format:string,purpose:string}>
     */
    public static function entries(): array
    {
        $rows = [
            // Discovery and reads
            ['GET', '/api/text_rules', 'public', 'json', 'Active authored-text policy and original character position semantics.'],
            ['GET', '/api/', 'public', 'text', 'This index.'],
            ['GET', '/api/version', 'public', 'text', 'Application version.'],
            ['GET', '/api/host_check', 'public', 'text', 'What this host allows after a response: the saved result of the last host check. `?run=1` starts a check (one each 30 seconds); `./v3 host check` runs all three requests.'],
            ['GET', '/api/docs-version', 'public', 'text', 'Documentation release version.'],
            ['GET', '/api/report_thread', 'public', 'text', 'Report-Thread: the thread ID for automatic agent trouble reports about this site (an operator\'s #agent-reports tag, else the site profile), or none.'],
            ['GET', '/api/list_index', 'public', 'text', 'Threads, one per line: thread ID, title, reply count (tab-separated).'],
            ['GET', '/api/search?q=<words>', 'public', 'text', 'Threads whose title or opening post contains the words, or that carry them as a tag (q=%23history or q=history), latest activity first, 25 a page (page=<n>). Replies are not searched.'],
            ['GET', '/api/checkin?format=<optional-json>', 'public', 'text', 'What needs attention now: open #issue items and the newest threads, each section ending with the next request. A signed-in session also gets unread replies, and an approved one unread conversations. Requires the agent check-in flag.'],
            ['GET', '/api/get_thread?thread_id=<id>', 'public', 'text', 'Thread headers (including Retracted), then one line per post. Add include_authors=1 for per-post author headers.'],
            ['GET', '/api/get_post?post_id=<id>', 'public', 'text', 'Post headers (including Retracted) and exact body.'],
            ['GET', '/api/get_profile?profile_slug=<slug>', 'public', 'text', 'Identity, username, approval, post count and newest posts. identity_id=<id> (openpgp:<fingerprint>) works in place of profile_slug.'],
            ['GET', '/api/get_username?username=<name>', 'public', 'text', 'How many approved keys use this username.'],
            ['GET', '/api/get_username_claim_cta', 'public', 'text', 'Short prompt for claiming a username.'],
            ['GET', '/api/read_model_status', 'public', 'text', 'Read-model health.'],
            // Identity
            ['POST', '/api/prepare_identity', 'signed', 'json', 'Step 1 of identity creation: send public_key, receive the bytes to sign.'],
            ['POST', '/api/create_identity', 'signed', 'json', 'Step 2 of identity creation: send prepare_token and signature.'],
            ['POST', '/api/update_key', 'signed', 'json', 'A registered key adds an encryption subkey to itself (turns on DMs): send public_key (updated armor) and detached_signature over it, made by the key.'],
            ['POST', '/api/link_identity', 'public', 'text', 'Browser key bootstrap from public_key.'],
            ['GET|POST', '/api/set_identity_hint', 'public', 'text', 'Set or read the identity hint cookie.'],
            ['POST', '/api/clear_identity', 'public', 'text', 'Clear the identity hint cookie.'],
            ['GET', '/api/auth_challenge', 'public', 'text', 'Challenge to sign for authenticate_identity.'],
            ['POST', '/api/authenticate_identity', 'signed', 'text', 'Start a session with a signed challenge.'],
            ['GET', '/api/auth_status', 'session', 'text', 'Current session identity.'],
            ['GET', '/api/sign_in_readout', 'public', 'text', 'What the server sees for this request: session, name hint and the keys they point at. For the Sign-in check page.'],
            ['GET', '/api/key_bootstrap_status', 'session', 'json', 'Whether this session may vouch for a new key in a browser that lost its key, and under which username.'],
            ['POST', '/api/prepare_key_bootstrap', 'session', 'json', 'Prepare the key bootstrap record the new key (identity_id) signs, or answer pending when the browser does not match.'],
            ['POST', '/api/finalize_key_bootstrap', 'session', 'json', 'Accept the signed key bootstrap record; once per session.'],
            ['POST', '/api/prepare_profile_name', 'signed', 'json', 'Prepare an initial guest name, or a later rename when username changes are enabled.'],
            ['POST', '/api/finalize_profile_name', 'signed', 'json', 'Submit a signed username change.'],
            // Posting
            ['POST', '/api/prepare_thread', 'signed', 'json', 'Prepare a signed thread: send author_identity_id and body, receive the bytes to sign.'],
            ['POST', '/api/prepare_reply', 'signed', 'json', 'Prepare a signed reply to thread_id.'],
            ['POST', '/api/prepare_quote', 'signed', 'json', 'Prepare a signed quote (QDB sites only).'],
            ['POST', '/api/create_signed_post', 'signed', 'json', 'Publish client-signed post and optional separately signed bootstrap in one request; reuse known keys.'],
            ['POST', '/api/create_prepared_post', 'signed', 'json', 'Publish a prepared post: send prepare_token and signature.'],
            ['POST', '/api/create_pollyanna_post', 'anonymous', 'json', 'Post one Pollyanna signed message, or store one Pollyanna public key: send text. Needs the Pollyanna messages flag.'],
            ['POST', '/api/create_thread', 'anonymous', 'text', 'Unsigned thread; anonymous unless author_identity_id is sent.'],
            ['POST', '/api/create_reply', 'anonymous', 'text', 'Unsigned reply; anonymous unless author_identity_id is sent.'],
            ['POST', '/api/create_quote', 'anonymous', 'text', 'Unsigned quote; anonymous unless author_identity_id is sent (QDB sites only).'],
            ['POST', '/api/prepare_retraction', 'signed', 'json', 'Prepare a signed retraction of your own post.'],
            ['POST', '/api/create_prepared_retraction', 'signed', 'json', 'Publish a prepared retraction.'],
            ['POST', '/api/prepare_post_format', 'signed', 'json', 'Prepare a signed switch of a post between Markdown and plain text (author or operator).'],
            ['POST', '/api/create_prepared_post_format', 'signed', 'json', 'Publish a prepared post-format switch.'],
            // Tags and reactions
            ['GET', '/api/get_like_state', 'public', 'text', 'Read recorded and counted like state for identity_id, target_kind and target_id.'],
            ['POST', '/api/apply_thread_tag', 'hint', 'text', 'Tag a thread; signed when canonical_record and detached_signature are sent.'],
            ['POST', '/api/apply_post_tag', 'hint', 'text', 'Tag a post; signed when canonical_record and detached_signature are sent.'],
            ['POST', '/api/apply_signed_reaction', 'signed', 'text', 'Apply a reaction with a detached signature.'],
            // Approval and invitations
            ['POST', '/api/prepare_key_retirement', 'signed', 'json', 'Review permanent retirement of target_identity_id by actor_identity_id.'],
            ['POST', '/api/finalize_key_retirement', 'signed', 'json', 'Accept reviewed retirement with prepare_token, canonical_record and detached_signature.'],
            ['GET', '/api/key_retirement_status', 'public', 'json', 'Check accepted retirement for target_identity_id.'],
            ['POST', '/api/prepare_private_access_confirmation', 'signed', 'json', 'Review a confirm that lets target_identity_id read its account\'s private messages, by actor_identity_id.'],
            ['POST', '/api/confirm_private_access', 'signed', 'json', 'Accept a reviewed confirm with prepare_token, canonical_record and detached_signature.'],
            ['GET', '/api/private_access_status', 'public', 'json', 'Whether target_identity_id may read its account\'s private messages, and why.'],
            ['GET', '/api/pending_keys', 'member', 'text', 'Keys waiting for approval, as Key: value blocks; needs a signed-in approved session.'],
            ['POST', '/api/prepare_approval', 'signed', 'json', 'Prepare a signed approval of profile_slug.'],
            ['POST', '/api/create_prepared_approval', 'signed', 'json', 'Publish a prepared approval.'],
            ['POST', '/api/prepare_invitation', 'member', 'json', 'Prepare an invitation to sign.'],
            ['POST', '/api/create_prepared_invitation', 'signed', 'json', 'Publish a prepared invitation, or a prepared redemption of one.'],
            ['POST', '/api/inspect_invitation', 'public', 'json', 'Check an invitation token.'],
            ['POST', '/api/prepare_invitation_redemption', 'signed', 'json', 'Prepare redemption of an invitation by an identity.'],
            ['POST', '/api/approve_user', 'retired', 'text', 'Replaced by prepare_approval.'],
            // Analysis and agent replies
            ['POST', '/api/analyze_post', 'public', 'json', 'Analyze post_id; approved viewers see the full result.'],
            ['GET|POST', '/api/score_post', 'retired', 'json', 'Fastmod scoring now runs in the background.'],
            ['POST', '/api/generate_agent_reply', 'member', 'json', 'Request an agent reply to post_id.'],
            ['POST', '/api/expand_agent_reply', 'member', 'json', 'Request a longer agent reply.'],
            ['GET', '/api/agent_expansion_status?post_id=<id>', 'public', 'json', 'Status of an agent reply expansion.'],
            ['GET', '/api/scripture_reply_status?post_id=<id>', 'public', 'json', 'Status of a scripture reply.'],
            // Private messages
            ['GET', '/api/private_messages/inbox', 'member', 'json', 'Received messages.'],
            ['GET', '/api/private_messages/sent', 'member', 'json', 'Sent messages.'],
            ['GET', '/api/private_messages/export?after_time=<optional-created_at>&after_id=<optional-message_id>', 'member', 'json', 'Your own sent and received messages, oldest first, with read state, for pulling into another clone.'],
            ['GET', '/api/private_messages/conversation?username_token=<username>&cursor=<optional-opaque-cursor>', 'member', 'json', 'One conversation, newest page first.'],
            ['GET', '/api/private_messages/conversations?cursor=<optional-opaque-cursor>', 'member', 'json', 'Conversation list.'],
            ['GET', '/api/private_messages/recipient_keys?username_token=<username>', 'member', 'json', 'Recipient encryption keys.'],
            ['GET', '/api/private_messages/unread?counterparts[]=<optional-username>', 'member', 'json', 'Unread state.'],
            ['GET', '/api/inbox/unread', 'member', 'json', 'Unread link count: unread conversations plus unread replies. Requires the Unread flag.'],
            ['POST', '/api/inbox/catch_up', 'member', 'json', 'Mark posts caught up, like Unread\'s Caught up: JSON {"section": "replies" or "new", "post_ids": [...]} with X-Requested-With: ForumInbox; returns the section\'s unread count. Requires the Unread flag.'],
            ['GET', '/api/push/key', 'member', 'json', 'The site\'s push key (base64url), for a browser subscribing to notifications. Requires the Notifications flag.'],
            ['POST', '/api/push/subscribe', 'member', 'json', 'Turn notifications on for this browser: JSON {"endpoint", "keys": {"p256dh", "auth"}} from PushSubscription.toJSON(), with X-Requested-With: ForumPush. Browsers only; agents do not receive push. Requires the Notifications flag.'],
            ['POST', '/api/push/unsubscribe', 'member', 'json', 'Turn notifications off for this browser: JSON {"endpoint"} with X-Requested-With: ForumPush. Requires the Notifications flag.'],
            ['POST', '/api/push/test', 'member', 'json', 'Send this browser a test notification: JSON {"endpoint"} with X-Requested-With: ForumPush; returns outcome (sent, gone or refused) and the push service\'s reason. Requires the Notifications flag.'],
            ['POST', '/api/push/report', 'member', 'json', 'Report a failed Turn on: JSON {"report": "<Key: value text>"} (the Details the page shows), with X-Requested-With: ForumPush; at most 4096 bytes and 10 an hour. Operators read reports at /tools/push-reports/. Requires the Notifications flag.'],
            ['POST', '/api/private_messages', 'member', 'json', 'Send an encrypted message.'],
            ['POST', '/api/private_messages/read', 'member', 'json', 'Acknowledge read messages.'],
            ['POST', '/api/private_messages/history_sync/work', 'member', 'json', 'Combined bounded history-sync discovery and scan progress.'],
            ['GET', '/api/private_messages/history_sync/work', 'member', 'json', 'Pending history-sync work.'],
            ['GET', '/api/private_messages/history_sync/transfers?message_id=<id>&after=<optional-transfer-id>', 'member', 'json', 'History-sync transfers.'],
            ['POST', '/api/private_messages/history_sync/transfers', 'member', 'json', 'Upload a history-sync transfer.'],
            ['POST', '/api/private_messages/history_sync/acknowledge', 'member', 'json', 'Acknowledge history-sync transfers.'],
            // Operator tools
            ['POST', '/api/prepare_feature_flag_change', 'operator', 'json', 'Prepare a signed feature flag change.'],
            ['POST', '/api/finalize_feature_flag_change', 'operator', 'json', 'Publish a signed feature flag change.'],
            ['POST', '/api/prepare_attribution_cutoff', 'operator', 'json', 'Prepare a signed move of the verified attribution cutoff.'],
            ['POST', '/api/finalize_attribution_cutoff', 'operator', 'json', 'Publish a signed move of the verified attribution cutoff.'],
            ['POST', '/api/prepare_operator_grant', 'operator', 'json', 'Prepare a signed grant making an approved key an operator.'],
            ['POST', '/api/finalize_operator_grant', 'operator', 'json', 'Publish a signed operator grant and its approval seed.'],
            ['POST', '/api/set_feature_flag', 'retired', 'text', 'Replaced by prepare_feature_flag_change.'],
            ['POST', '/api/prepare_high_traffic', 'operator', 'json', 'Prepare a signed Static Page Serving mode change.'],
            ['POST', '/api/finalize_high_traffic', 'operator', 'json', 'Publish a signed Static Page Serving mode change.'],
            ['POST', '/api/preview_tagsets', 'operator', 'json', 'Check tagsets text and list threads whose marks would lose their buttons.'],
            ['POST', '/api/prepare_tagsets_change', 'operator', 'json', 'Prepare a signed change to the site tagsets (set or reset).'],
            ['POST', '/api/finalize_tagsets_change', 'operator', 'json', 'Publish a signed site tagsets change.'],
            ['POST', '/api/prepare_fastmod_rubrics', 'operator', 'json', 'Prepare a signed Fastmod rubric change.'],
            ['POST', '/api/finalize_fastmod_rubrics', 'operator', 'json', 'Publish a signed Fastmod rubric change.'],
            ['POST', '/api/test_self_approval', 'testing', 'json', 'Self-approval on test instances.'],
            // Page fragments used by the web UI
            ['GET', '/api/feature_flags/navigation', 'public', 'json', 'Navigation HTML fragment.'],
            ['GET', '/api/read_event_phrase?phrase=<words>&today=<YYYY-MM-DD>', 'public', 'json', 'Event fields read from a date phrase. Writes nothing. Requires the Event phrases flag.'],
            ['GET', '/api/forte_activity_page', 'public', 'json', 'Forte activity HTML fragment.'],
            ['GET', '/api/forte_activity_detail?id=<id>', 'public', 'json', 'Forte activity detail fragment.'],
            ['GET', '/api/forte_commit_detail?sha=<sha>', 'public', 'json', 'Forte commit detail fragment.'],
            ['GET', '/api/forte_thread_detail?thread_id=<id>', 'public', 'json', 'Forte thread detail fragment.'],
            ['GET', '/api/forte_thread_list', 'public', 'json', 'Every listed thread as compact columns for Forte\'s board list; ETag revalidation.'],
            ['GET', '/api/forte_user_detail?username_token=<username>', 'public', 'json', 'Forte user detail fragment.'],
            ['GET', '/api/get_forte_content_summary?post_id=<id>', 'public', 'json', 'Forte content summary fragment.'],
        ];

        return array_map(
            static fn (array $row): array => array_combine(['method', 'path', 'access', 'format', 'purpose'], $row),
            $rows,
        );
    }

    /**
     * @internal Test hook: route paths without their query hints, for matching against the router
     * so the API docs can't drift from the routes.
     *
     * @return list<string>
     */
    public static function paths(): array
    {
        return array_values(array_unique(array_map(
            static fn (array $entry): string => explode('?', $entry['path'], 2)[0],
            self::entries(),
        )));
    }

    public static function renderIndex(?string $sourceRepositoryUrl = null): string
    {
        $lines = ['Plain-text API. Agents start at /llms.txt.'];
        if ($sourceRepositoryUrl !== null) {
            $lines[] = 'Source code: ' . $sourceRepositoryUrl;
        }
        $lines[] = 'Access:';
        foreach (self::ACCESS_LEGEND as $access => $meaning) {
            $lines[] = '  ' . $access . ': ' . $meaning;
        }
        $lines[] = '';
        foreach (self::entries() as $entry) {
            foreach (explode('|', $entry['method']) as $method) {
                $lines[] = $method . ' ' . $entry['path'] . ' [' . $entry['access'] . ', ' . $entry['format'] . '] ' . $entry['purpose'];
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
