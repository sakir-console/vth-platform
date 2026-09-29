<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;

/**
 * Which concepts a foundation walk is offered for (D-164, C28, spec §6.8),
 * in version order. A concept qualifies when:
 *
 * - it is `struggling` for the student;
 * - it is in the current version V with at least one prerequisite in V;
 * - at least one of those prerequisites is not mastered and has probe
 *   material, so the walk has something to check;
 * - the student has no in-scope, non-stale active walk for the subject (an
 *   active walk in another class, at another institute or under another
 *   version never suppresses an offer; the next start ends it);
 * - no resolved walk for it ended at or after its latest failed evidence
 *   round (the cooldown; abandoned and superseded walks never block).
 *
 * Detection is evidence-based. Reads take no locks and are batched.
 */
final class FoundationOffers
{
    public function __construct(private readonly ConceptMaterial $material) {}

    /**
     * @param  list<string>  $conceptIds  candidate concepts
     * @param  array<string, string>|null  $states  the student's mastery states by concept, when already read
     * @return list<string> the offered concepts, in V order
     */
    public function for(string $studentId, ClassSubject $classSubject, VersionConcepts $version, array $conceptIds, ?StudentEnrollment $current, ?array $states = null): array
    {
        if ($current === null || $conceptIds === []) {
            return [];
        }

        $states ??= self::states($studentId);
        $candidates = array_values(array_filter(
            $version->sort($conceptIds),
            fn (string $id): bool => $version->has($id) && ($states[$id] ?? null) === 'struggling' && $version->prerequisites($id) !== [],
        ));

        if ($candidates === []) {
            return [];
        }

        $blocked = DB::table('learning_remediations')
            ->where('student_user_id', $studentId)
            ->where('subject_id', $classSubject->subject_id)
            ->where('status', 'active')
            ->where('session_class_id', $current->session_class_id)
            ->where('curriculum_version_id', $version->versionId)
            ->exists();

        if ($blocked) {
            return [];
        }

        $lastFailed = DB::table('learning_concept_evidence')
            ->where('student_user_id', $studentId)
            ->whereIn('learning_concept_id', $candidates)
            ->where('passed', false)
            ->groupBy('learning_concept_id')
            ->selectRaw('learning_concept_id, max(occurred_at) as occurred_at')
            ->pluck('occurred_at', 'learning_concept_id');
        $lastResolved = DB::table('learning_remediations')
            ->where('student_user_id', $studentId)
            ->whereIn('root_learning_concept_id', $candidates)
            ->where('status', 'resolved')
            ->groupBy('root_learning_concept_id')
            ->selectRaw('root_learning_concept_id, max(ended_at) as ended_at')
            ->pluck('ended_at', 'root_learning_concept_id');

        $offers = [];

        foreach ($candidates as $id) {
            $failed = $lastFailed[$id] ?? null;
            $resolved = $lastResolved[$id] ?? null;

            if ($resolved !== null && ($failed === null || self::instant((string) $resolved) >= self::instant((string) $failed))) {
                continue;
            }

            foreach ($version->prerequisites($id) as $prerequisite) {
                if (($states[$prerequisite] ?? null) !== 'mastered'
                    && $this->material->probe($version->curriculumId, $version->versionId, $prerequisite) !== null) {
                    $offers[] = $id;

                    break;
                }
            }
        }

        return $offers;
    }

    /**
     * The student's mastery states by concept (no row = not started).
     *
     * @return array<string, string>
     */
    public static function states(string $studentId): array
    {
        return DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->pluck('state', 'learning_concept_id')
            ->map(fn (mixed $state): string => (string) $state)
            ->all();
    }

    private static function instant(string $value): string
    {
        return str_contains($value, '.') ? str_pad($value, 26, '0') : $value.'.000000';
    }
}
