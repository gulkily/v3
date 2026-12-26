<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

final class PrivateConfigSchema
{
    /**
     * @return array<string, array{default:mixed,type:string,secret:bool,template:bool,required:bool}>
     */
    public static function definitions(): array
    {
        return [
            // Site-mutable flags use canonical site values or environment overrides, not template defaults.
            'FORUM_LIST_THUMBNAILS_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_IMAGE_GALLERY_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_TAG_LINKS_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_STATIC_PROFILE_PAGES_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_IMAGE_BACKUP_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_TEXT_BACKUP_ENABLED' => self::definition(null, 'boolean'),
            'FORUM_STATUS_URL' => self::definition('', 'string', template: true),
            'FORUM_SOURCE_REPOSITORY_URL' => self::definition('https://github.com/gulkily/v3', 'string', template: true),
            'LLM_PROVIDER' => self::definition('', 'string', template: true, required: true),
            'LLM_API_KEY' => self::definition('replace-with-real-key', 'string', secret: true, template: true),
            'LLM_API_BASE_URL' => self::definition('', 'string', template: true),
            'LLM_MODEL' => self::definition('', 'string', template: true),
            'LLM_TIMEOUT_SECONDS' => self::definition(60, 'integer', template: true),
            'AGENT_REPLY_MAX_COMPLETION_TOKENS' => self::definition(8192, 'integer', template: true),
            'SCRIPTURE_SOURCE_PATH' => self::definition('', 'string', template: true),
            'SCRIPTURE_RESPONSE_GUIDANCE' => self::definition('current', 'string', template: true),
            'SCRIPTURE_RESPONSE_MODEL' => self::definition('', 'string', template: true),
            'SCRIPTURE_RESPONSE_REASONING_EFFORT' => self::definition('', 'string', template: true),
            'SCRIPTURE_RESPONSE_IMMEDIATE_DISPATCH' => self::definition(false, 'boolean', template: true),
            'SCRIPTURE_RESPONSE_TIMING_ENABLED' => self::definition(false, 'boolean'),
            'LLM_EXTRA_HEADERS' => self::definition([], 'map', template: true),
            'LLM_POST_ANALYSIS_PROMPT_PATH' => self::definition('prompts/dedalus_post_analysis_system.txt', 'path', template: true),
            'FASTMOD_AUTOMATIC_TAGGING_ENABLED' => self::definition(null, 'boolean'),
            'FASTMOD_META_TAGGING_ENABLED' => self::definition(false, 'boolean', template: true),
            'FASTMOD_META_THRESHOLD' => self::definition(0.90, 'number', template: true),
            'FAST_SCORING_ENABLED' => self::definition(false, 'boolean', template: true),
            'FAST_SCORING_AUTOMATIC_ENQUEUE_ENABLED' => self::definition(false, 'boolean', template: true),
            'FAST_SCORING_LLM_PROVIDER' => self::definition(null, 'string'),
            'FAST_SCORING_LLM_API_KEY' => self::definition(null, 'string', secret: true),
            'FAST_SCORING_LLM_API_BASE_URL' => self::definition(null, 'string'),
            'FAST_SCORING_LLM_MODEL' => self::definition('', 'string', template: true),
            'FAST_SCORING_LLM_TIMEOUT_SECONDS' => self::definition(null, 'integer'),
            'FAST_SCORING_LLM_EXTRA_HEADERS' => self::definition(null, 'map'),
            'FAST_SCORING_PROMPT_PATH' => self::definition('prompts/fastmod_introduction.txt', 'path', template: true),
            'FAST_SCORING_DATABASE_PATH' => self::definition('', 'path', template: true),
            'FAST_SCORING_INPUT_USD_PER_MILLION' => self::definition(null, 'number'),
            'FAST_SCORING_OUTPUT_USD_PER_MILLION' => self::definition(null, 'number'),
            'DEDALUS_API_KEY' => self::definition(null, 'string', secret: true),
            'DEDALUS_API_BASE_URL' => self::definition(null, 'string'),
            'DEDALUS_MODEL' => self::definition(null, 'string'),
            'DEDALUS_TIMEOUT_SECONDS' => self::definition(null, 'integer'),
            'DEDALUS_POST_ANALYSIS_PROMPT_PATH' => self::definition(null, 'path'),
            'DEDALUS_ANALYSIS_MODE' => self::definition(null, 'string'),
            'DEDALUS_AGENT_REPLIES_ENABLED' => self::definition(false, 'boolean', template: true),
            'DEDALUS_AGENT_REPLIES_AUTOMATIC_ENABLED' => self::definition(false, 'boolean', template: true),
            'AGENT_RESPONSE_REQUESTS_ENABLED' => self::definition(false, 'boolean', template: true),
            'LLM_CONVERSATION_RECORDING_ENABLED' => self::definition(true, 'boolean', template: true),
            'LLM_CONVERSATION_UI_ENABLED' => self::definition(true, 'boolean', template: true),
            'LLM_EXCHANGE_DATABASE_PATH' => self::definition(null, 'path'),
            'VISITOR_STATISTICS_DATABASE_PATH' => self::definition(null, 'path'),
            'USAGE_REPORTS_DATABASE_PATH' => self::definition(null, 'path'),
            'PUSH_DATABASE_PATH' => self::definition(null, 'path'),
            'PRIVATE_MESSAGE_DATABASE_PATH' => self::definition(null, 'path'),
            'PRIVATE_MESSAGE_HISTORY_SYNC_DATABASE_PATH' => self::definition(null, 'path'),
            'VIEWER_SESSION_DATABASE_PATH' => self::definition(null, 'path'),
            'FORUM_EXECUTION_LOCK_TIMEOUT_SECONDS' => self::definition(5, 'integer'),
            // Deployment identity and instance paths (DeploymentSettings); absent means the built-in default.
            'FORUM_SITE_ID' => self::definition(null, 'string'),
            // A site pack folder (docs/reference/site_pack.md); while it loads, it is the site and FORUM_SITE_ID is ignored.
            'FORUM_SITE_PACK' => self::definition(null, 'string'),
            // Toy pack folders (docs/reference/toy_pack.md), separated by commas.
            'FORUM_TOY_PACKS' => self::definition(null, 'string'),
            'FORUM_REPOSITORY_ROOT' => self::definition(null, 'string'),
            'FORUM_DATABASE_PATH' => self::definition(null, 'string'),
            'FORUM_STATIC_HTML_ROOT' => self::definition(null, 'string'),
            'FORUM_PUBLIC_ARTIFACT_ROOT' => self::definition(null, 'string'),
            'FORUM_IMAGE_ROOT' => self::definition(null, 'string'),
            'FORUM_PUBLISHED_IMAGE_ROOT' => self::definition(null, 'string'),
            'FORUM_AUDIO_ROOT' => self::definition(null, 'string'),
        ];
    }

    /** @return array<string, mixed> */
    public static function templateDefaults(): array
    {
        $defaults = [];
        foreach (self::definitions() as $key => $definition) {
            if ($definition['template']) {
                $defaults[$key] = $definition['default'];
            }
        }

        return $defaults;
    }

    /**
     * Optional file settings that refresh-template shows as commented-out examples
     * when the file does not set them. Values set in the file are kept as live lines.
     *
     * @return list<array{comment:string,examples:array<string,mixed>}>
     */
    public static function optionalTemplateExamples(): array
    {
        return [
            [
                'comment' => 'Deployment identity and instance paths. Omit for the built-in defaults; an environment variable still overrides.',
                'examples' => [
                    'FORUM_SITE_ID' => 'qdb',
                    'FORUM_SITE_PACK' => '/home/forum/my-site-pack',
                    'FORUM_TOY_PACKS' => '/home/forum/v3-toy-trains, /home/forum/another-toy',
                    'FORUM_REPOSITORY_ROOT' => '/home/forum/repository',
                    'FORUM_DATABASE_PATH' => '/home/forum/state/read_model.sqlite3',
                    'FORUM_STATIC_HTML_ROOT' => '/home/forum/state/static_html',
                    'FORUM_PUBLIC_ARTIFACT_ROOT' => '/home/forum/public_html',
                    'FORUM_IMAGE_ROOT' => '/home/forum/images',
                    'FORUM_PUBLISHED_IMAGE_ROOT' => '/home/forum/public_html/.published-images',
                    'FORUM_AUDIO_ROOT' => '/home/forum/audio',
                ],
            ],
            [
                'comment' => 'Private database locations. Omit to keep them under state/private/.',
                'examples' => [
                    'LLM_EXCHANGE_DATABASE_PATH' => '/home/forum/private/llm_exchanges.sqlite3',
                    'VISITOR_STATISTICS_DATABASE_PATH' => '/home/forum/private/visitor_statistics.sqlite3',
                    'USAGE_REPORTS_DATABASE_PATH' => '/home/forum/private/usage_reports.sqlite3',
                    'PUSH_DATABASE_PATH' => '/home/forum/private/push.sqlite3',
                    'PRIVATE_MESSAGE_DATABASE_PATH' => '/home/forum/private/messages.sqlite3',
                    'PRIVATE_MESSAGE_HISTORY_SYNC_DATABASE_PATH' => '/home/forum/private/message_history_sync.sqlite3',
                    'VIEWER_SESSION_DATABASE_PATH' => '/home/forum/private/viewer_sessions.sqlite3',
                ],
            ],
            [
                'comment' => 'Fastmod overrides. Each falls back to the matching LLM_* value; pricing enables cost reports.',
                'examples' => [
                    'FAST_SCORING_LLM_PROVIDER' => 'openrouter',
                    'FAST_SCORING_LLM_API_KEY' => 'replace-with-real-key',
                    'FAST_SCORING_LLM_API_BASE_URL' => 'https://openrouter.ai/api',
                    'FAST_SCORING_LLM_TIMEOUT_SECONDS' => 60,
                    'FAST_SCORING_LLM_EXTRA_HEADERS' => [],
                    'FAST_SCORING_INPUT_USD_PER_MILLION' => 0.05,
                    'FAST_SCORING_OUTPUT_USD_PER_MILLION' => 0.40,
                    'FAST_SCORING_RUBRICS' => ['moderation', 'meta'],
                ],
            ],
            [
                'comment' => 'Operational tuning.',
                'examples' => [
                    'FORUM_EXECUTION_LOCK_TIMEOUT_SECONDS' => 5,
                    'SCRIPTURE_RESPONSE_TIMING_ENABLED' => true,
                ],
            ],
        ];
    }

    /**
     * @internal Test hook: lets a test keep the private config template and this schema in sync.
     *
     * Schema keys deliberately absent from the template: site feature flags are
     * changed in Tools, and DEDALUS_* names are legacy fallbacks for LLM_* settings.
     *
     * @return list<string>
     */
    public static function keysOmittedFromTemplate(): array
    {
        return [
            'FORUM_LIST_THUMBNAILS_ENABLED',
            'FORUM_IMAGE_GALLERY_ENABLED',
            'FORUM_TAG_LINKS_ENABLED',
            'FORUM_STATIC_PROFILE_PAGES_ENABLED',
            'FORUM_IMAGE_BACKUP_ENABLED',
            'FORUM_TEXT_BACKUP_ENABLED',
            'FASTMOD_AUTOMATIC_TAGGING_ENABLED',
            'DEDALUS_API_KEY',
            'DEDALUS_API_BASE_URL',
            'DEDALUS_MODEL',
            'DEDALUS_TIMEOUT_SECONDS',
            'DEDALUS_POST_ANALYSIS_PROMPT_PATH',
            'DEDALUS_ANALYSIS_MODE',
        ];
    }

    /** @return list<string> */
    public static function environmentKeys(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * @param array<string, mixed> $fileValues
     * @param null|array<string, mixed> $environment
     * @return array<string, array{value:mixed,source:string,definition:array{default:mixed,type:string,secret:bool,template:bool,required:bool}}>
     */
    public static function resolve(array $fileValues, ?array $environment = null): array
    {
        $environment ??= self::environmentValues();
        $resolved = [];

        foreach (self::definitions() as $key => $definition) {
            $value = $definition['default'];
            $source = 'default';
            if (array_key_exists($key, $fileValues)) {
                $value = $fileValues[$key];
                $source = 'file';
            } elseif (($legacyKey = self::legacyFallbackKey($key)) !== null
                && array_key_exists($legacyKey, $fileValues)
                && !self::isBlank($fileValues[$legacyKey])) {
                $value = $fileValues[$legacyKey];
                $source = 'legacy ' . $legacyKey;
            } elseif ($key === 'LLM_PROVIDER'
                && strtolower(trim((string) ($fileValues['DEDALUS_ANALYSIS_MODE'] ?? ''))) === 'stub') {
                $value = 'stub';
                $source = 'legacy DEDALUS_ANALYSIS_MODE';
            }

            if (array_key_exists($key, $environment)) {
                $value = $environment[$key];
                $source = 'environment override';
            }

            $resolved[$key] = [
                'value' => $value,
                'source' => $source,
                'definition' => $definition,
            ];
        }

        return $resolved;
    }

    public static function legacyFallbackKey(string $key): ?string
    {
        return match ($key) {
            'LLM_API_KEY' => 'DEDALUS_API_KEY',
            'LLM_API_BASE_URL' => 'DEDALUS_API_BASE_URL',
            'LLM_MODEL' => 'DEDALUS_MODEL',
            'LLM_TIMEOUT_SECONDS' => 'DEDALUS_TIMEOUT_SECONDS',
            'LLM_POST_ANALYSIS_PROMPT_PATH' => 'DEDALUS_POST_ANALYSIS_PROMPT_PATH',
            default => null,
        };
    }

    public static function formatValue(string $key, mixed $value): string
    {
        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $name => $item) {
                $redacted[$name] = trim((string) $item) === '' ? '<empty>' : '<set>';
            }

            return var_export($redacted, true);
        }

        $definition = self::definitions()[$key] ?? null;
        if (($definition['secret'] ?? false) || preg_match('/(API_KEY|SECRET|TOKEN|PASSWORD|PRIVATE_KEY)/i', $key) === 1) {
            $stringValue = trim((string) $value);
            if ($stringValue === '') {
                return '<empty>';
            }
            if ($stringValue === 'replace-with-real-key') {
                return '<placeholder>';
            }

            return '<set>';
        }

        return var_export($value, true);
    }

    /** @param array<string, mixed> $fileValues */
    public static function additionalFileValues(array $fileValues): array
    {
        $additional = array_values(array_diff(array_keys($fileValues), array_keys(self::templateDefaults())));
        sort($additional);

        return $additional;
    }

    /** @return array<string, array<string, mixed>> */
    public static function llmPresets(): array
    {
        return [
            'openai' => ['LLM_PROVIDER' => 'openai', 'LLM_API_BASE_URL' => 'https://api.openai.com', 'LLM_MODEL' => 'gpt-5-nano'],
            'openrouter' => ['LLM_PROVIDER' => 'openrouter', 'LLM_API_BASE_URL' => 'https://openrouter.ai/api', 'LLM_MODEL' => 'openai/gpt-5-nano'],
            'anthropic' => ['LLM_PROVIDER' => 'anthropic', 'LLM_API_BASE_URL' => 'https://api.anthropic.com', 'LLM_MODEL' => 'claude-haiku-4-5-20251001'],
            'stub' => ['LLM_PROVIDER' => 'stub', 'LLM_API_BASE_URL' => '', 'LLM_MODEL' => ''],
            'custom' => ['LLM_PROVIDER' => '', 'LLM_API_BASE_URL' => '', 'LLM_MODEL' => ''],
        ];
    }

    /** @return list<string> */
    public static function llmEditableKeys(): array
    {
        return ['LLM_PROVIDER', 'LLM_API_KEY', 'LLM_API_BASE_URL', 'LLM_MODEL', 'LLM_TIMEOUT_SECONDS'];
    }

    /** @param array<string, mixed> $values @return list<string> */
    public static function validateLlmConnection(array $values): array
    {
        $provider = strtolower(trim((string) ($values['LLM_PROVIDER'] ?? '')));
        $baseUrl = trim((string) ($values['LLM_API_BASE_URL'] ?? ''));
        $model = trim((string) ($values['LLM_MODEL'] ?? ''));
        $timeout = filter_var($values['LLM_TIMEOUT_SECONDS'] ?? null, FILTER_VALIDATE_INT);
        $errors = [];
        if ($provider === '') {
            $errors[] = 'Provider is required.';
        }
        if ($provider !== 'stub' && $baseUrl === '') {
            $errors[] = 'Base URL is required unless the provider is stub.';
        }
        if ($provider !== 'stub' && $model === '') {
            $errors[] = 'Model is required unless the provider is stub.';
        }
        if ($timeout === false || $timeout < 1) {
            $errors[] = 'Timeout must be a positive whole number.';
        }

        return $errors;
    }

    /** @param array<string, mixed> $fileValues @param array<string, mixed> $environment @return list<string> */
    public static function lockedLlmKeys(array $fileValues, ?array $environment = null): array
    {
        $resolved = self::resolve($fileValues, $environment);
        return array_values(array_filter(self::llmEditableKeys(), static fn (string $key): bool => $resolved[$key]['source'] === 'environment override'));
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @return array<string, array{before:string,after:string}> */
    public static function redactedLlmDiff(array $before, array $after): array
    {
        $diff = [];
        foreach (self::llmEditableKeys() as $key) {
            $old = $before[$key] ?? self::definitions()[$key]['default'];
            $new = $after[$key] ?? $old;
            if ($old !== $new) {
                $diff[$key] = ['before' => self::formatValue($key, $old), 'after' => self::formatValue($key, $new)];
            }
        }

        return $diff;
    }

    /** Shared preview/save policy. Secret values remain internal, never rendered raw.
     * @param array<string,mixed> $fileValues
     * @param array<string,mixed> $changes
     * @return array{values:array<string,mixed>,diff:array,errors:list<string>}
     */
    public static function llmUpdate(array $fileValues, array $changes): array
    {
        $resolved = self::resolve($fileValues);
        $before = array_map(static fn (array $field): mixed => $field['value'], $resolved);
        $values = [];
        $errors = [];
        foreach ($changes as $key => $value) {
            if (!in_array($key, self::llmEditableKeys(), true) || !is_scalar($value)) {
                $errors[] = 'LLM update contains an unsupported field or value.';
                continue;
            }
            if ($key === 'LLM_API_KEY' && trim((string) $value) === '') {
                continue;
            }
            if ((string) $value === (string) $before[$key]) {
                continue;
            }
            if ($resolved[$key]['source'] === 'environment override') {
                $errors[] = 'An LLM setting is locked by an environment override.';
                continue;
            }
            $values[$key] = $key === 'LLM_TIMEOUT_SECONDS' && filter_var($value, FILTER_VALIDATE_INT) !== false
                ? (int) $value : (string) $value;
        }
        $after = array_replace($before, $values);
        return ['values' => $values, 'diff' => self::redactedLlmDiff($before, $after),
            'errors' => array_values(array_unique([...$errors, ...self::validateLlmConnection($after)]))];
    }

    /**
     * @return array{default:mixed,type:string,secret:bool,template:bool,required:bool}
     */
    private static function definition(mixed $default, string $type, bool $secret = false, bool $template = false, bool $required = false): array
    {
        return compact('default', 'type', 'secret', 'template', 'required');
    }

    /** @return array<string, mixed> */
    private static function environmentValues(): array
    {
        $values = [];
        foreach (self::environmentKeys() as $key) {
            $value = getenv($key);
            if ($value !== false) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    private static function isBlank(mixed $value): bool
    {
        return trim((string) $value) === '';
    }
}
