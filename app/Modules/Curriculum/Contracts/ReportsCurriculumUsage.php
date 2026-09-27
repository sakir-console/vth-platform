<?php

namespace App\Modules\Curriculum\Contracts;

use App\Modules\Curriculum\Models\CurriculumVersion;

/**
 * The only extension point from Curriculum to modules that build on it
 * (D-142): a read-only report of how a candidate version would affect
 * material placed under the curriculum's current version. Implementations
 * are tagged with self::TAG. It never blocks a write, and drafts are never
 * anchored by other modules.
 */
interface ReportsCurriculumUsage
{
    public const TAG = 'curriculum.usage_reports';

    /**
     * How many published lessons placed under the current version would lose
     * their placement if the candidate version became current.
     */
    public function lessonsLosingPlacement(CurriculumVersion $current, CurriculumVersion $candidate): int;
}
