<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use RuntimeException;

/** Thrown by FirstOperator::claim when this copy already has an operator. */
final class FirstOperatorTaken extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This copy already has an operator.');
    }
}
