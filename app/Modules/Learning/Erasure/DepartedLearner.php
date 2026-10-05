<?php

namespace App\Modules\Learning\Erasure;

use Carbon\CarbonImmutable;

/**
 * One child who left one institute (owner decision O-12): the child's
 * enrolments there as they stood when the erasure was decided (all ended),
 * and the instant the child left. Only rows of these enrolments are erased,
 * so a later re-enrolment's rows are never in scope.
 */
final class DepartedLearner
{
    /**
     * @param  list<string>  $enrollmentIds  sorted ascending
     */
    public function __construct(
        public readonly string $studentId,
        public readonly string $instituteId,
        public readonly array $enrollmentIds,
        public readonly CarbonImmutable $departedAt,
    ) {}
}
