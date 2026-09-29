<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonInterface;

/**
 * Whether an open run can still be answered (D-159, spec §6.1), pure: the
 * caller reads the facts and passes the instant and the idle hours
 * (vth.learning.run_idle_hours). The first matching reason wins; null means
 * usable. An open run with a reason is presented as expired and refuses
 * writes with 409 learning_run.unavailable; its row is expired only when the
 * same target is started again.
 *
 * walkEnding() is the matching rule for a foundation walk: a walk left in
 * another session class or on an inactive class subject is abandoned
 * (enrollment_changed); a walk whose pinned curriculum version is no longer
 * current is superseded (curriculum_changed).
 */
final class RunUsability
{
    public static function reasonFor(
        LearningRun $run,
        ?StudentEnrollment $current,
        ?string $classSubjectStatus,
        ?string $contentVersionStatus,
        bool $contentPlaced,
        ?string $remediationStatus,
        bool $walkStale,
        CarbonInterface $now,
        int $idleHours,
    ): ?string {
        return match (true) {
            $current === null || $current->session_class_id !== $run->session_class_id => 'enrollment_changed',
            $classSubjectStatus !== 'active' => 'class_subject_unavailable',
            $contentVersionStatus === 'withdrawn' => 'content_withdrawn',
            $run->learning_remediation_id !== null && ($remediationStatus !== 'active' || $walkStale) => 'remediation_ended',
            ! $contentPlaced => 'content_unplaced',
            $run->last_activity_at->lessThan($now->toImmutable()->subHours($idleHours)) => 'idle',
            default => null,
        };
    }

    /**
     * How a stale walk ends, or null while it is in scope and current.
     *
     * @return array{status: string, resolution: string}|null
     */
    public static function walkEnding(string $walkSessionClassId, string $walkVersionId, ?StudentEnrollment $current, ?string $classSubjectStatus, ?string $currentVersionId): ?array
    {
        if ($current === null || $current->session_class_id !== $walkSessionClassId || $classSubjectStatus !== 'active') {
            return ['status' => 'abandoned', 'resolution' => 'enrollment_changed'];
        }

        if ($currentVersionId !== $walkVersionId) {
            return ['status' => 'superseded', 'resolution' => 'curriculum_changed'];
        }

        return null;
    }
}
