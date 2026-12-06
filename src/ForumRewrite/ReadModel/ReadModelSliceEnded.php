<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

/** A time-boxed rebuild reached its deadline after committing its last batch; call it again to continue. */
final class ReadModelSliceEnded extends \RuntimeException
{
}
