<?php

declare(strict_types=1);

namespace ForumRewrite\Images;

use RuntimeException;

/**
 * Why a stored image cannot be used, named so callers and operators can tell a
 * missing file from a damaged one. Messages stay free of filesystem paths; the
 * object is the content-addressed filename when known.
 */
final class ImageProblem extends RuntimeException
{
    public const MISSING = 'missing';
    public const UNSAFE = 'unsafe';
    public const UNREADABLE = 'unreadable';
    public const OVERSIZED = 'oversized';
    public const UNSUPPORTED = 'unsupported';
    public const MISMATCH = 'mismatch';

    public function __construct(public readonly string $kind, string $message, public readonly string $object = '')
    {
        parent::__construct($message);
    }

    /** Same problem, now naming the stored object it is about. */
    public function about(string $object): self
    {
        return new self($this->kind, 'Image ' . $object . ': ' . $this->getMessage(), $object);
    }
}
