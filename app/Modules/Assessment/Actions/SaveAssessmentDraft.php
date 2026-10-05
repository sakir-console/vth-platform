<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentItemRules;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * T8: the whole draft of a class check replaced (spec §5.6 Draft save,
 * §6.4 T8, C41, D-207, D-224, D-226). In one teacher transaction:
 *
 * 1. the re-checks, the assignment S (404), the assessment FOR UPDATE in the
 *    assignment's section and class subject (404), its `version` (409
 *    resource.conflict + version) and status `draft` (409
 *    assessment.invalid_transition + status);
 * 2. `curricula` S, then the current curriculum version V with a locking
 *    read (none → 422 curriculum_version.no_published); the draft is
 *    re-pinned to V;
 * 3. validation against the database (422 at the path): the title guard,
 *    each question a question of a question set placed under V in a
 *    published or superseded version, no lineage twice, a paper check only
 *    choice, blank and number questions, the window;
 * 4. shared locks on the items' `contents`, then `content_versions`
 *    (ascending ids), whose statuses are re-checked on the locked rows (a
 *    version withdrawn meanwhile → question_unavailable at its path);
 * 5. the draft's items deleted, the assessment updated (the new delivery
 *    first, because the items' FK carries it, C41), the new items inserted
 *    in the given order; the audit row.
 */
final class SaveAssessmentDraft
{
    public function __construct(
        private readonly AssessmentLocks $locks,
        private readonly AssessmentItemRules $rules,
        private readonly AssessmentAudit $audit,
    ) {}

    /**
     * @param  array{version: int, title: string, delivery: string, opens_on: string|null, closes_on: string|null, question_ids: list<string>}  $draft
     */
    public function handle(User $actor, string $instituteId, string $assignmentId, string $assessmentId, array $draft): Assessment
    {
        return $this->locks->write(function () use ($actor, $instituteId, $assignmentId, $assessmentId, $draft): Assessment {
            $membership = $this->locks->recheck($actor, $instituteId);
            $assignment = $this->locks->assignment($membership, $assignmentId);
            $assessment = $this->locks->assessment($assignment, $assessmentId);
            AssessmentLocks::version($assessment, $draft['version']);
            AssessmentLocks::status($assessment, 'draft');

            $version = $this->locks->curriculumParents($assessment->curriculum_id);

            if ($version === null) {
                throw new RefusedRequest(ApiErrorCode::CurriculumVersionNoPublished, 422);
            }

            $errors = [];

            if (AssessmentItemRules::titleNamesChild($draft['title'], TeachingScope::rosterNames($assignment->class_section_id))) {
                $errors['title'] = [(string) __('assessment.validation.title_names_child')];
            }

            $resolved = $this->rules->items($assessment->curriculum_id, $version->id, $draft['question_ids'], $draft['delivery']);
            $errors = [
                ...$errors,
                ...$resolved['errors'],
                ...AssessmentItemRules::window($draft['opens_on'], $draft['closes_on'], (int) config('vth.assessment.window_max_days')),
            ];

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $items = $resolved['items'];
            $statuses = $this->locks->contents(array_column($items, 'content_id'), array_column($items, 'content_version_id'));

            foreach ($items as $item) {
                if (! in_array($statuses[$item['content_version_id']] ?? null, ['published', 'superseded'], true)) {
                    $errors[$item['path']] = [(string) __('assessment.validation.question_unavailable')];
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            DB::table('assessment_items')->where('assessment_id', $assessment->id)->delete();

            $assessment->forceFill([
                'title' => $draft['title'],
                'delivery' => $draft['delivery'],
                'opens_on' => $draft['opens_on'],
                'closes_on' => $draft['closes_on'],
                'curriculum_version_id' => $version->id,
                'item_count' => count($items),
                'version' => $assessment->version + 1,
            ])->save();

            $now = now();
            $rows = [];

            foreach ($items as $index => $item) {
                $rows[] = [
                    'id' => strtolower((string) Str::ulid()),
                    'assessment_id' => $assessment->id,
                    'delivery' => $draft['delivery'],
                    'curriculum_id' => $assessment->curriculum_id,
                    'position' => $index + 1,
                    'content_id' => $item['content_id'],
                    'content_anchor' => $item['content_anchor'],
                    'content_kind' => $item['content_kind'],
                    'content_version_id' => $item['content_version_id'],
                    'content_check_question_id' => $item['id'],
                    'question_type' => $item['type'],
                    'question_lineage_id' => $item['lineage_id'],
                    'learning_concept_id' => $item['learning_concept_id'],
                    'created_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('assessment_items')->insert($rows);
            }

            $assessment->refresh();
            $this->audit->lifecycle('updated', $actor, $assessment, $assignment->id, ['item_count' => $assessment->item_count, 'version' => $assessment->version]);

            return $assessment;
        });
    }
}
