<?php

declare(strict_types=1);

namespace ForumRewrite\Deploy;

/** A prebuild step failed; its message says which step and what it printed last. */
final class PrebuildFailed extends \RuntimeException
{
}
