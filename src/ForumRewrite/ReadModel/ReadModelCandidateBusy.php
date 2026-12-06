<?php

declare(strict_types=1);

namespace ForumRewrite\ReadModel;

/** Another process holds the lock on this resumable read-model candidate. */
final class ReadModelCandidateBusy extends \RuntimeException
{
}
