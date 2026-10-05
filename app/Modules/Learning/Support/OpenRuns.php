<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the facts RunUsability needs for many runs at once (spec §6.1,
 * §6.4): class subject statuses, pinned version statuses, walks, and the
 * placement under each curriculum's current version, in a fixed number of
 * plain queries whatever the number of runs. Also finds the question
 * lineages that wait unanswered in the student's other open, usable runs
 * (`openElsewhere`), which the draw ranks last and the end-of-run review
 * withholds. One instance serves one request; it caches only what that
 * request reads.
 */
final class OpenRuns
{
    /** @var array<string, string|null> */
    private array $currentVersions = [];

    /** @var array<string, array<string, true>> */
    private array $placed = [];

    public function __construct(private readonly LessonPlacement $placement) {}

    /**
     * The current published curriculum version of a curriculum, or null.
     */
    public function currentVersionId(string $curriculumId): ?string
    {
        if (! array_key_exists($curriculumId, $this->currentVersions)) {
            $this->currentVersions[$curriculumId] = AnchorMapper::current($curriculumId)?->id;
        }

        return $this->currentVersions[$curriculumId];
    }

    /**
     * The contents a run may play that are placed under a curriculum version
     * (lessons, refreshers and, Phase 5, practice sets: RUN_KINDS).
     *
     * @return array<string, true>
     */
    public function placed(string $curriculumId, string $versionId): array
    {
        return $this->placed[$versionId] ??= array_fill_keys($this->placement->placedContentIds($curriculumId, $versionId, LessonPlacement::RUN_KINDS), true);
    }

    public function isPlaced(string $curriculumId, string $contentId): bool
    {
        $current = $this->currentVersionId($curriculumId);

        return $current !== null && isset($this->placed($curriculumId, $current)[$contentId]);
    }

    /**
     * The usability reason of every run (null = usable), by run id.
     *
     * @param  iterable<LearningRun>  $runs
     * @return array<string, string|null>
     */
    public function reasons(iterable $runs, ?StudentEnrollment $current, CarbonInterface $now): array
    {
        $runs = collect($runs);

        if ($runs->isEmpty()) {
            return [];
        }

        $classSubjects = DB::table('class_subjects')->whereIn('id', $runs->pluck('class_subject_id')->unique()->values()->all())->pluck('status', 'id');
        $versions = DB::table('content_versions')->whereIn('id', $runs->pluck('content_version_id')->unique()->values()->all())->pluck('status', 'id');
        $walks = $this->walks($runs->pluck('learning_remediation_id')->filter()->unique()->values()->all());
        $walkStatuses = $walks->isEmpty() ? collect() : DB::table('class_subjects')->whereIn('id', $walks->pluck('class_subject_id')->unique()->values()->all())->pluck('status', 'id');
        $idleHours = (int) config('vth.learning.run_idle_hours');
        $reasons = [];

        foreach ($runs as $run) {
            $walk = $run->learning_remediation_id === null ? null : $walks->get($run->learning_remediation_id);
            $stale = $walk !== null && RunUsability::walkEnding(
                (string) $walk->session_class_id,
                (string) $walk->curriculum_version_id,
                $current,
                $walkStatuses[$walk->class_subject_id] ?? null,
                $this->currentVersionId((string) $walk->curriculum_id),
            ) !== null;

            $reasons[$run->id] = RunUsability::reasonFor(
                $run,
                $current,
                $classSubjects[$run->class_subject_id] ?? null,
                $versions[$run->content_version_id] ?? null,
                $this->isPlaced($run->curriculum_id, $run->content_id),
                $walk?->status,
                $stale,
                $now,
                $idleHours,
            );
        }

        return $reasons;
    }

    public function reason(LearningRun $run, ?StudentEnrollment $current, CarbonInterface $now): ?string
    {
        return $this->reasons([$run], $current, $now)[$run->id] ?? null;
    }

    /**
     * How a walk ends because it is stale, or null while it is in scope and
     * current (spec §6.1 walk usability).
     *
     * @return array{status: string, resolution: string}|null
     */
    public function walkEnding(object $walk, ?StudentEnrollment $current): ?array
    {
        return RunUsability::walkEnding(
            (string) $walk->session_class_id,
            (string) $walk->curriculum_version_id,
            $current,
            DB::table('class_subjects')->where('id', $walk->class_subject_id)->value('status'),
            $this->currentVersionId((string) $walk->curriculum_id),
        );
    }

    /**
     * The student's open runs (explaining or checking), newest activity first.
     *
     * @return Collection<int, LearningRun>
     */
    public function openRuns(string $studentId, ?string $sessionClassId = null): Collection
    {
        return LearningRun::query()
            ->where('student_user_id', $studentId)
            ->whereIn('status', ['explaining', 'checking'])
            ->when($sessionClassId !== null, fn ($query) => $query->where('session_class_id', $sessionClassId))
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The student's open runs that can still be answered, keyed by id.
     *
     * @return Collection<string, LearningRun>
     */
    public function usableOpenRuns(string $studentId, ?StudentEnrollment $current, CarbonInterface $now): Collection
    {
        if ($current === null) {
            return collect();
        }

        $runs = $this->openRuns($studentId, $current->session_class_id);
        $reasons = $this->reasons($runs, $current, $now);

        return $runs->filter(fn (LearningRun $run): bool => $reasons[$run->id] === null)->keyBy('id');
    }

    /**
     * The question lineages drawn and still unanswered in another open,
     * usable run of the student (spec §6.4 `openElsewhere`).
     *
     * @return list<string>
     */
    public function openElsewhere(string $studentId, ?StudentEnrollment $current, CarbonInterface $now, string $exceptRunId): array
    {
        $runIds = $this->usableOpenRuns($studentId, $current, $now)->keys()->reject(fn (string $id): bool => $id === $exceptRunId)->values()->all();

        if ($runIds === []) {
            return [];
        }

        return DB::table('learning_run_questions as q')
            ->leftJoin('learning_responses as r', 'r.learning_run_question_id', '=', 'q.id')
            ->whereIn('q.learning_run_id', $runIds)
            ->whereNull('r.id')
            ->distinct()
            ->pluck('q.question_lineage_id')
            ->map(fn (mixed $lineage): string => (string) $lineage)
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, object>
     */
    private function walks(array $ids): Collection
    {
        return $ids === [] ? collect() : DB::table('learning_remediations')->whereIn('id', $ids)->get()->keyBy('id');
    }
}
