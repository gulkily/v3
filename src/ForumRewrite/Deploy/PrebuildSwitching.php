<?php

declare(strict_types=1);

namespace ForumRewrite\Deploy;

/** A page request arrived while code and site data switch; it gets the busy page and retries. */
final class PrebuildSwitching extends \RuntimeException
{
}
