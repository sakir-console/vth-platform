<?php

namespace App\Modules\Learning\Support;

use Illuminate\Support\Facades\DB;

/**
 * The foundation walker's view of one student under a walk's pinned
 * curriculum version (spec §6.8): whether a concept is mastered (the
 * student's L8 states, read once), and whether it has probe, learn or
 * relearn material (ConceptMaterial, whose placed contents are read once
 * per version). One instance serves one transaction, so the start
 * conditions, advance() and the run it creates all see one snapshot. The
 * reads are plain: under the profile lock the student's own rows are exact.
 */
final class WalkOracle implements Oracle
{
    /** @var array<string, string> concept id => mastery state */
    private readonly array $states;

    public function __construct(
        private readonly ConceptMaterial $material,
        public readonly string $studentId,
        public readonly string $curriculumId,
        public readonly string $versionId,
        public readonly ?string $originContentId = null,
        ?array $states = null,
    ) {
        $this->states = $states ?? self::statesOf($studentId);
    }

    /**
     * The student's mastery states by concept (no row = not started).
     *
     * @return array<string, string>
     */
    public static function statesOf(string $studentId): array
    {
        return DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->pluck('state', 'learning_concept_id')
            ->map(fn (mixed $state): string => (string) $state)
            ->all();
    }

    public function state(string $conceptId): string
    {
        return $this->states[$conceptId] ?? 'not_started';
    }

    public function mastered(string $conceptId): bool
    {
        return $this->state($conceptId) === 'mastered';
    }

    public function probeMaterial(string $conceptId): bool
    {
        return $this->probe($conceptId) !== null;
    }

    public function learnMaterial(string $conceptId): bool
    {
        return $this->learn($conceptId) !== null;
    }

    public function relearnMaterial(string $conceptId): bool
    {
        return $this->relearn($conceptId) !== null;
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function probe(string $conceptId): ?array
    {
        return $this->material->probe($this->curriculumId, $this->versionId, $conceptId);
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function learn(string $conceptId): ?array
    {
        return $this->material->learn($this->curriculumId, $this->versionId, $conceptId);
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function relearn(string $rootId): ?array
    {
        return $this->material->relearn($this->curriculumId, $this->versionId, $rootId, $this->originContentId);
    }

    /**
     * The material of a walk pointer's run: probe → probe material, learn
     * → learn material, relearn_root → relearn material.
     *
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function materialFor(Pointer $pointer): ?array
    {
        return match ($pointer->action) {
            Pointer::PROBE => $this->probe($pointer->concept),
            Pointer::LEARN => $this->learn($pointer->concept),
            default => $this->relearn($pointer->concept),
        };
    }
}
