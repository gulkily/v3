<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

final class ReadModelSchema
{
    /**
     * @return list<string>
     */
    public static function statements(): array
    {
        return [
            'CREATE TABLE metadata (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            )',
            'CREATE TABLE reaction_signatures (
                source_path TEXT PRIMARY KEY,
                author_identity_id TEXT NULL,
                signature_status TEXT NOT NULL
            )',
            'CREATE TABLE posts (
                post_id TEXT PRIMARY KEY,
                created_at TEXT NOT NULL,
                thread_id TEXT NOT NULL,
                parent_id TEXT NULL,
                subject TEXT NULL,
                body TEXT NOT NULL,
                board_tags_json TEXT NOT NULL,
                thread_type TEXT NULL,
                agent_response_json TEXT NULL,
                body_format TEXT NULL,
                theme TEXT NULL,
                author_identity_id TEXT NULL,
                author_profile_slug TEXT NULL,
                author_label TEXT NOT NULL DEFAULT \'guest\',
                post_tags_json TEXT NOT NULL DEFAULT \'[]\',
                resolution_state TEXT NULL,
                resolution_set_at TEXT NULL,
                resolution_set_by TEXT NULL,
                post_score_total INTEGER NOT NULL DEFAULT 0,
                approved_flag_count INTEGER NOT NULL DEFAULT 0,
                attribution_verified INTEGER NOT NULL DEFAULT 1,
                attribution_counted INTEGER NOT NULL DEFAULT 1,
                claimed_post_score_total INTEGER NOT NULL DEFAULT 0,
                verified_post_score_total INTEGER NOT NULL DEFAULT 0,
                claimed_approved_flag_count INTEGER NOT NULL DEFAULT 0,
                verified_approved_flag_count INTEGER NOT NULL DEFAULT 0,
                is_hidden INTEGER NOT NULL DEFAULT 0,
                hidden_reason TEXT NULL,
                retracted_at TEXT NULL,
                retraction_class TEXT NULL,
                retraction_attribution TEXT NULL,
                ported_from TEXT NULL,
                ported_author TEXT NULL,
                ported_created_at TEXT NULL,
                ported_by TEXT NULL,
                agent_declared INTEGER NULL,
                agent_tagged INTEGER NOT NULL DEFAULT 0,
                sequence_number INTEGER NOT NULL
            )',
            'CREATE INDEX posts_agent_declared_idx ON posts (author_identity_id, created_at) WHERE agent_declared IS NOT NULL',
            'CREATE INDEX posts_recent_idx ON posts (created_at DESC, post_id DESC) WHERE is_hidden = 0 AND retracted_at IS NULL',
            'CREATE INDEX posts_author_identity_idx ON posts (author_identity_id)',
            'CREATE INDEX posts_parent_idx ON posts (parent_id)',
            'CREATE TABLE threads (
                root_post_id TEXT PRIMARY KEY,
                root_post_created_at TEXT NOT NULL,
                last_activity_at TEXT NOT NULL,
                subject TEXT NULL,
                subject_author_identity_id TEXT NULL,
                body_preview TEXT NOT NULL,
                reply_count INTEGER NOT NULL,
                last_post_id TEXT NOT NULL,
                board_tags_json TEXT NOT NULL,
                thread_labels_json TEXT NOT NULL,
                score_total INTEGER NOT NULL DEFAULT 0,
                claimed_score_total INTEGER NOT NULL DEFAULT 0,
                verified_score_total INTEGER NOT NULL DEFAULT 0,
                vote_count INTEGER NOT NULL DEFAULT 0,
                event_date TEXT NULL,
                event_location TEXT NULL,
                event_link TEXT NULL,
                event_time TEXT NULL,
                event_end_date TEXT NULL,
                event_when TEXT NULL,
                event_end_time TEXT NULL,
                retracted_at TEXT NULL,
                retraction_class TEXT NULL,
                retraction_attribution TEXT NULL
            )',
            'CREATE TABLE profiles (
                identity_id TEXT PRIMARY KEY,
                profile_slug TEXT NOT NULL UNIQUE,
                username TEXT NOT NULL,
                username_token TEXT NOT NULL,
                fallback_label TEXT NOT NULL,
                signer_fingerprint TEXT NOT NULL,
                bootstrap_post_id TEXT NOT NULL,
                bootstrap_thread_id TEXT NOT NULL,
                public_key TEXT NOT NULL,
                is_approved INTEGER NOT NULL DEFAULT 0,
                was_approved INTEGER NOT NULL DEFAULT 0,
                retired_at TEXT NULL,
                retired_by_identity_id TEXT NULL,
                bootstrap_username_token TEXT NOT NULL DEFAULT \'\',
                has_name_history INTEGER NOT NULL DEFAULT 0,
                approved_by_identity_id TEXT NULL,
                approved_by_profile_slug TEXT NULL,
                approved_by_label TEXT NULL,
                post_count INTEGER NOT NULL DEFAULT 0,
                thread_count INTEGER NOT NULL DEFAULT 0,
                claimed_post_count INTEGER NOT NULL DEFAULT 0,
                verified_post_count INTEGER NOT NULL DEFAULT 0,
                claimed_thread_count INTEGER NOT NULL DEFAULT 0,
                verified_thread_count INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE INDEX profiles_sync_keys ON profiles(username_token,is_approved,identity_id)',
            ...\ForumRewrite\Messaging\PrivateMessageHistoryRevision::profileStatements(),
            'CREATE TABLE username_routes (
                username_token TEXT PRIMARY KEY,
                identity_id TEXT NOT NULL
            )',
            'CREATE TABLE instance_public (
                singleton INTEGER PRIMARY KEY CHECK (singleton = 1),
                instance_name TEXT NOT NULL,
                admin_name TEXT NOT NULL,
                admin_contact TEXT NOT NULL,
                retention_policy TEXT NOT NULL,
                install_date TEXT NOT NULL,
                body TEXT NOT NULL
            )',
            'CREATE TABLE activity (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                created_at TEXT NOT NULL,
                kind TEXT NOT NULL,
                record_family TEXT NOT NULL DEFAULT \'post\',
                action_key TEXT NULL,
                post_id TEXT NULL,
                thread_id TEXT NULL,
                label TEXT NOT NULL,
                board_tags_json TEXT NOT NULL,
                author_identity_id TEXT NULL,
                author_profile_slug TEXT NULL,
                author_username_token TEXT NULL,
                author_label TEXT NOT NULL,
                author_is_approved INTEGER NOT NULL DEFAULT 0,
                source_path TEXT NULL,
                source_commit_sha TEXT NULL,
                evidence_json TEXT NULL,
                attribution_verified INTEGER NOT NULL DEFAULT 1,
                attribution_counted INTEGER NOT NULL DEFAULT 1
            )',
            "CREATE INDEX activity_pending_evidence_idx ON activity (source_commit_sha) WHERE evidence_json IS NULL",
            "CREATE TRIGGER activity_evidence_insert AFTER INSERT ON activity WHEN COALESCE(NEW.source_path, '') = '' BEGIN
                UPDATE activity SET evidence_json = '[\"\",\"\",[]]' WHERE id = NEW.id;
             END",
            "CREATE TRIGGER activity_evidence_update AFTER UPDATE OF source_path, source_commit_sha, author_identity_id, record_family ON activity BEGIN
                UPDATE activity SET evidence_json = CASE WHEN COALESCE(NEW.source_path, '') = '' THEN '[\"\",\"\",[]]' ELSE NULL END WHERE id = NEW.id;
             END",
            'CREATE INDEX activity_recent_idx ON activity (created_at DESC, post_id DESC, id DESC)',
            'CREATE INDEX activity_post_id_idx ON activity (post_id)',
            'CREATE INDEX activity_action_key_idx ON activity (action_key)',
            'CREATE INDEX activity_author_identity_idx ON activity (author_identity_id)',
            'CREATE TABLE commits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sha TEXT NOT NULL UNIQUE,
                author_name TEXT NOT NULL,
                author_email TEXT NOT NULL,
                committed_at TEXT NOT NULL,
                subject TEXT NOT NULL,
                file_count INTEGER NOT NULL
            )',
            'CREATE INDEX commits_committed_at_idx ON commits (committed_at DESC, id DESC)',
            'CREATE INDEX posts_thread_sequence_idx ON posts (thread_id, sequence_number)',
            'CREATE INDEX threads_last_activity_idx ON threads (last_activity_at DESC, root_post_id DESC)',
            'CREATE TABLE viewer_tags (
                record_family TEXT NOT NULL,
                target_id TEXT NOT NULL,
                author_identity_id TEXT NOT NULL,
                tag TEXT NOT NULL,
                eligible INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (record_family, target_id, author_identity_id, tag)
            )',
            'CREATE INDEX viewer_tags_identity_idx ON viewer_tags (author_identity_id, record_family, tag, target_id)',
            'CREATE TABLE thread_label_files (
                record_path TEXT PRIMARY KEY,
                thread_id TEXT NOT NULL
            )',
            'CREATE INDEX thread_label_files_thread_idx ON thread_label_files (thread_id)',
            ...ActivityCounterSchema::statements(),
        ];
    }

    public static function fingerprint(): string
    {
        return hash('sha256', implode("\n", self::statements()));
    }

    /**
     * Names of every table the schema creates, in creation order, parsed from the
     * CREATE TABLE statements. Single source of truth for callers that must act on
     * all tables (e.g. ReadModelBuilder::dropSchema()), so a new table added to
     * statements() is covered automatically without a parallel hand-maintained list.
     *
     * @return list<string>
     */
    public static function tableNames(): array
    {
        $names = [];
        foreach (self::statements() as $statement) {
            if (preg_match('/^\s*CREATE TABLE\s+([A-Za-z_][A-Za-z0-9_]*)/', $statement, $match) === 1) {
                $names[] = $match[1];
            }
        }

        return $names;
    }
}
