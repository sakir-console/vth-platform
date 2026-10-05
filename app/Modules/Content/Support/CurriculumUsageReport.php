<?php

namespace App\Modules\Content\Support;

use App\Modules\Curriculum\Contracts\ReportsCurriculumUsage;
use App\Modules\Curriculum\Models\CurriculumVersion;

/**
 * Content's answer to the curriculum usage report: the published lessons
 * placed under the current version that the candidate version would no
 * longer place (a topic lineage or every concept removed). Read-only.
 * Phase 5 (spec §5.2, D-203): every content kind counts, so an outline
 * change that unplaces a practice set or a question set is reported like
 * a lesson.
 */
final class CurriculumUsageReport implements ReportsCurriculumUsage
{
    public function __construct(private readonly LessonPlacement $placement) {}

    public function lessonsLosingPlacement(CurriculumVersion $current, CurriculumVersion $candidate): int
    {
        $placedNow = $this->placement->placedContentIds($current->curriculum_id, $current->id, LessonPlacement::ALL_KINDS);

        if ($placedNow === []) {
            return 0;
        }

        $placedAfter = $this->placement->placedContentIds($candidate->curriculum_id, $candidate->id, LessonPlacement::ALL_KINDS);

        return count(array_diff($placedNow, $placedAfter));
    }
}
