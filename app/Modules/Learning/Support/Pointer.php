<?php

namespace App\Modules\Learning\Support;

/**
 * Where an active foundation walk stands (spec §6.8): probe a
 * prerequisite, learn a concept whose probe failed, or relearn the root.
 * Stored on learning_remediations as current_learning_concept_id,
 * current_action, current_depth and current_attempt.
 */
final readonly class Pointer
{
    public const PROBE = 'probe';

    public const LEARN = 'learn';

    public const RELEARN_ROOT = 'relearn_root';

    public function __construct(
        public string $action,
        public string $concept,
        public int $depth,
        public int $attempt,
    ) {}
}
