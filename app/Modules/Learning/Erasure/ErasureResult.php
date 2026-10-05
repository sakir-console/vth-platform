<?php

namespace App\Modules\Learning\Erasure;

/**
 * What one erasure (or its dry run) did: counts only, never ids or values.
 */
final class ErasureResult
{
    public const COMPLETE = 'complete';

    public const INTERRUPTED = 'interrupted';

    public const FAILED = 'failed';

    public const DRY_RUN = 'dry_run';

    /**
     * @param  array<string, int>  $erased  table => rows deleted (or that would be)
     * @param  array{recomputed: int, removed: int, evidence_restated: int}  $mastery
     */
    public function __construct(
        public array $erased,
        public array $mastery = ['recomputed' => 0, 'removed' => 0, 'evidence_restated' => 0],
        public string $outcome = self::COMPLETE,
        public bool $profileRemoved = false,
    ) {}

    public function total(): int
    {
        return array_sum($this->erased) + ($this->profileRemoved ? 1 : 0);
    }
}
