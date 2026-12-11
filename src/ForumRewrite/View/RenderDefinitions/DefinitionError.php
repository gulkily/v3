<?php

declare(strict_types=1);

namespace ForumRewrite\View\RenderDefinitions;

/** A render definition that cannot be compiled: the message names the line and the problem. */
final class DefinitionError extends \RuntimeException
{
}
