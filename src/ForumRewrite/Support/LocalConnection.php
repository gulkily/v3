<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Messaging\PrivateMessageDatabaseConfig;
use RuntimeException;

/**
 * The local development copy's note that Connect succeeded: which source it reads from and for
 * which key. Messages sends through that source only while this file exists and the request is
 * a loopback local-development request (LocalDevelopmentImport::enabled). Never on a real site.
 */
final class LocalConnection
{
    public function __construct(private readonly string $path) {}

    /** @param array<string, mixed> $privateConfig */
    public static function forProject(string $projectRoot, array $privateConfig = []): self
    {
        return new self(dirname(PrivateMessageDatabaseConfig::path($projectRoot, $privateConfig)) . '/local_connection.json');
    }

    /** @return array{source:string,identity_id:string,username_token:string,connected_at:string}|null */
    public function read(): ?array
    {
        if (!is_file($this->path)) return null;
        $data = json_decode((string) file_get_contents($this->path), true);
        if (!is_array($data)) return null;
        foreach (['source', 'identity_id', 'username_token', 'connected_at'] as $field) {
            if (!is_string($data[$field] ?? null) || $data[$field] === '') return null;
        }
        return array_intersect_key($data, array_flip(['source', 'identity_id', 'username_token', 'connected_at']));
    }

    /**
     * @param array<string, mixed> $server
     * @return array{source:string,identity_id:string,username_token:string,connected_at:string}|null
     */
    public function activeFor(array $server): ?array
    {
        return LocalDevelopmentImport::enabled($server) ? $this->read() : null;
    }

    public function write(string $source, string $identityId, string $usernameToken): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot save the connection note in ' . $directory . '.');
        }
        $json = json_encode(['source' => $source, 'identity_id' => strtolower($identityId), 'username_token' => strtolower($usernameToken),
            'connected_at' => gmdate('Y-m-d\TH:i:s\Z')], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $temporary = $this->path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, $json) === false || !chmod($temporary, 0600) || !rename($temporary, $this->path)) {
            @unlink($temporary);
            throw new RuntimeException('Cannot save the connection note in ' . $directory . '.');
        }
    }
}
