<?php

namespace App\Modules\Learning\Support;

/**
 * One frame of a foundation walk's stack (spec §6.8): a concept whose
 * probe failed (or the root at depth 0), with the number of failed learn
 * attempts on it.
 */
final readonly class Frame
{
    public function __construct(
        public string $concept,
        public int $depth,
        public int $attempts = 0,
    ) {}

    public function withAttempt(): self
    {
        return new self($this->concept, $this->depth, $this->attempts + 1);
    }
}
