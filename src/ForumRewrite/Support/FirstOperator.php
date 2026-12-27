<?php

declare(strict_types=1);

namespace ForumRewrite\Support;

use ForumRewrite\Canonical\ApprovalSeedRecordParser;
use RuntimeException;
use Throwable;

/**
 * The first operator of a local copy: the welcome's "Become the operator" step. An approval seed
 * makes a key an operator (ApprovalPolicy::isOperator); this copy is open for a first operator while
 * it holds no seed besides the demo key's from resources/local_seed. Search: first operator, become
 * the operator, first root bootstrap.
 */
final class FirstOperator
{
    public const REASON = 'First operator, from the welcome on this machine';

    public function __construct(
        private readonly string $repositoryRoot,
        private readonly string $seedRoot,
    ) {}

    public static function forProject(string $projectRoot, string $repositoryRoot): self
    {
        return new self($repositoryRoot, $projectRoot . '/resources/local_seed');
    }

    /** True while no operator exists besides the demo key. An unreadable seed counts as an operator. */
    public function isOpen(): bool
    {
        return $this->operators() === [];
    }

    /** @return list<string> identity ids seeded in this copy, without the demo key's */
    public function operators(): array
    {
        $demo = $this->seededIn($this->seedRoot);
        $operators = [];
        foreach ($this->seededIn($this->repositoryRoot) as $identityId) {
            if (!in_array($identityId, $demo, true)) {
                $operators[] = $identityId;
            }
        }

        return $operators;
    }

    /**
     * Seeds $identityId as the first operator, rechecking under a lock so two tabs can't both claim.
     *
     * @param callable(string $identityId, string $reason): mixed $seed LocalWriteService::seedApprovedIdentity
     * @throws FirstOperatorTaken when an operator already exists
     */
    public function claim(string $identityId, callable $seed): void
    {
        $lockPath = $this->repositoryRoot . '/.git/first-operator.lock';
        $lock = @fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Could not lock ' . $lockPath . '.');
        }
        try {
            if (!$this->isOpen()) {
                throw new FirstOperatorTaken();
            }
            $seed($identityId, self::REASON);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<string> */
    private function seededIn(string $root): array
    {
        $ids = [];
        foreach (glob($root . '/records/approval-seeds/*.txt') ?: [] as $path) {
            try {
                $ids[] = (new ApprovalSeedRecordParser())->parse((string) file_get_contents($path))->approvedIdentityId;
            } catch (Throwable) {
                $ids[] = 'unreadable:' . basename($path);
            }
        }

        return $ids;
    }
}
