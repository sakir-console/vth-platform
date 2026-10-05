<?php

namespace App\Modules\Assessment\Actions;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentItemRules;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Validation\ValidationException;

/**
 * T6: a new draft class check of an assignment's section and class subject
 * (spec §5.6 Create, §6.4, §6.6, D-207, D-224). In one teacher transaction
 * (AssessmentLocks):
 *
 * 1. the re-checks (`assessments.manage`, `assigned_classes.view`) and the
 *    assignment S, re-checked active and not self-assigned (404);
 * 2. the create-key replay by (assignment, create_key): the stored draft,
 *    200 + Idempotent-Replayed (a concurrent twin meets the unique key and
 *    its one re-run replays, AssessmentIdempotency);
 * 3. `curricula` S, then the class subject's current published curriculum
 *    version with a locking read (none → 422
 *    curriculum_version.no_published);
 * 4. fewer than `vth.assessment.drafts_per_class_max` drafts of the section
 *    × class subject (422 assessment.draft_limit + max; a plain count, two
 *    concurrent creates may overshoot by one, R12);
 * 5. the title guard: the title names no active child of the section (422
 *    assessment.validation.title_names_child at `title`);
 * 6. the draft (no dates, no items, version 1) and its audit row.
 */
final class CreateAssessment
{
    public function __construct(
        private readonly AssessmentLocks $locks,
        private readonly AssessmentAudit $audit,
    ) {}

    /**
     * @return array{assessment: Assessment, created: bool}
     */
    public function handle(User $actor, string $instituteId, string $assignmentId, string $createKey, string $title, AssessmentDelivery $delivery): array
    {
        return $this->locks->write(function () use ($actor, $instituteId, $assignmentId, $createKey, $title, $delivery): array {
            $membership = $this->locks->recheck($actor, $instituteId);
            $assignment = $this->locks->assignment($membership, $assignmentId);

            $stored = Assessment::query()->where('instructor_assignment_id', $assignment->id)->where('create_key', $createKey)->first();

            if ($stored !== null) {
                return ['assessment' => $stored, 'created' => false];
            }

            $classSubject = $assignment->classSubject;
            $curriculumId = Curriculum::query()
                ->where('academic_level_id', $classSubject->academic_level_id)
                ->where('subject_id', $classSubject->subject_id)
                ->value('id');
            $version = $curriculumId === null ? null : $this->locks->curriculumParents((string) $curriculumId);

            if ($version === null) {
                throw new RefusedRequest(ApiErrorCode::CurriculumVersionNoPublished, 422);
            }

            $max = (int) config('vth.assessment.drafts_per_class_max');
            $drafts = Assessment::query()
                ->where('class_section_id', $assignment->class_section_id)
                ->where('class_subject_id', $assignment->class_subject_id)
                ->where('status', 'draft')
                ->count();

            if ($drafts >= $max) {
                throw new RefusedRequest(ApiErrorCode::AssessmentDraftLimit, 422, ['max' => $max]);
            }

            if (AssessmentItemRules::titleNamesChild($title, TeachingScope::rosterNames($assignment->class_section_id))) {
                throw ValidationException::withMessages(['title' => [(string) __('assessment.validation.title_names_child')]]);
            }

            $assessment = new Assessment;
            $assessment->forceFill([
                'institute_id' => $assignment->institute_id,
                'academic_session_id' => $assignment->academic_session_id,
                'session_class_id' => $assignment->session_class_id,
                'class_section_id' => $assignment->class_section_id,
                'class_subject_id' => $assignment->class_subject_id,
                'academic_level_id' => $classSubject->academic_level_id,
                'subject_id' => $classSubject->subject_id,
                'instructor_assignment_id' => $assignment->id,
                'created_by_membership_id' => $assignment->membership_id,
                'created_by_user_id' => $assignment->instructor_user_id,
                'curriculum_id' => $version->curriculum_id,
                'curriculum_version_id' => $version->id,
                'create_key' => $createKey,
                'title' => $title,
                'delivery' => $delivery,
                'status' => 'draft',
                'item_count' => 0,
                'version' => 1,
            ])->save();

            $this->audit->lifecycle('created', $actor, $assessment, $assignment->id, ['to_status' => 'draft', 'version' => 1]);

            return ['assessment' => $assessment->refresh(), 'created' => true];
        });
    }
}
