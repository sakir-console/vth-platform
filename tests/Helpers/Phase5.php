<?php

/*
| Shared helpers for Phase 5 tests (spec §10.1): p5World(), a class of an
| institute with `learning`, `assessments` and `class_insights` on
| (`class_insights` switched on at a given instant, by default a year before
| the world's first learner row, so D-235 folds the world's rows unless a
| test moves it), an active session, Class 3 with section ক and its Bangla
| class subject, an active assignment made by the Institute Admin (not the
| instructor), a roster in roll order with learning profiles, and a
| published Bangla curriculum with a misconception catalogue and a
| published topic lesson; and raw builders of every Phase 5 row (catalogue,
| links, practice targets, observations, question sets, assessments, items,
| attempts, answers, paper sheets and marks), written directly (not
| through the Actions) so schema and rule tests do not depend on the API.
| All text is synthetic. Each test file opts in to a database trait itself.
*/

require_once __DIR__.'/Learning.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentAnswer;
use App\Modules\Assessment\Models\AssessmentAttempt;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Assessment\Models\AssessmentPaperMark;
use App\Modules\Assessment\Models\AssessmentPaperSheet;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentCheckMisconceptionLink;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\CurriculumVersionMisconception;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\Curriculum\Models\LearningMisconception;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Learning\Models\LearningMisconceptionObservation;
use App\Modules\Learning\Models\LearningResponse;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

if (! function_exists('p5World')) {
    /**
     * The Global Admin who switches the Phase 5 features on, created once
     * per test.
     */
    function p5GlobalAdmin(): User
    {
        $existing = UserIdentity::query()->where('type', IdentityType::Email->value)->where('identifier', 'p5-global@example.com')->value('user_id');

        return $existing !== null ? User::query()->findOrFail($existing) : globalAdmin('p5-global@example.com');
    }

    /**
     * Stores a feature state of an institute at an instant (a raw row, as
     * UpdateInstituteFeature leaves it).
     */
    function p5FeatureAt(Institute $institute, FeatureKey $feature, bool $enabled, CarbonInterface $at, ?User $by = null): void
    {
        $by ??= p5GlobalAdmin();
        $current = DB::table('institute_feature_states')->where('institute_id', $institute->id)->where('feature_key', $feature->value)->first();
        $row = [
            'enabled' => $enabled,
            'reason' => $enabled ? null : 'Paused for a test reason.',
            'changed_by_user_id' => $by->id,
            'changed_at' => $at->copy()->utc()->format('Y-m-d H:i:s'),
            'updated_at' => now(),
        ];

        $current === null
            ? DB::table('institute_feature_states')->insert(['id' => newUlid(), 'institute_id' => $institute->id, 'feature_key' => $feature->value, 'version' => 1, 'created_at' => now(), ...$row])
            : DB::table('institute_feature_states')->where('id', $current->id)->update([...$row, 'version' => $current->version + 1]);
    }

    /**
     * A misconception of the registry (created when missing) declared by a
     * curriculum version under one of its concepts, with Bangla texts
     * (overridden by $bn; null leaves a text out) and optional English ones.
     *
     * @param  array<string, string|null>  $bn
     * @param  array<string, string|null>|null  $en
     */
    function p5MisconceptionFor(CurriculumVersion $version, LearningConcept $concept, string $key, User $by, ?int $position = null, array $bn = [], ?array $en = null): CurriculumVersionMisconception
    {
        $registry = LearningMisconception::query()->where('subject_id', $version->subject_id)->where('key', $key)->first();

        if (! $registry instanceof LearningMisconception) {
            $registry = new LearningMisconception;
            $registry->forceFill(['subject_id' => $version->subject_id, 'key' => $key, 'created_by_user_id' => $by->id])->save();
        }

        $row = new CurriculumVersionMisconception;
        $row->forceFill([
            'curriculum_version_id' => $version->id,
            'subject_id' => $version->subject_id,
            'learning_misconception_id' => $registry->id,
            'learning_concept_id' => $concept->id,
            'position' => $position ?? ((int) CurriculumVersionMisconception::query()->where('curriculum_version_id', $version->id)->max('position')) + 1,
        ])->save();

        $texts = [
            'bn' => [
                'title' => 'পরীক্ষামূলক ভুল ক',
                'learner_title' => 'পরীক্ষামূলক অনুশীলন ক',
                'teacher_tip' => 'পরীক্ষামূলক শিক্ষক পরামর্শ',
                'guardian_tip' => 'পরীক্ষামূলক বাড়ির কাজ',
                ...$bn,
            ],
        ];

        if ($en !== null) {
            $texts['en'] = $en;
        }

        foreach ($texts as $locale => $values) {
            DB::table('curriculum_misconception_translations')->insert([
                'curriculum_version_misconception_id' => $row->id, 'locale' => $locale, ...$values, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $row->refresh();
    }

    /**
     * A catalogue of three misconceptions in a curriculum version: two
     * under the outline's first concept and one under its second.
     *
     * @param  array<string, mixed>  $outline  as publishedOutline() returns it
     * @return array{m1: CurriculumVersionMisconception, m2: CurriculumVersionMisconception, m3: CurriculumVersionMisconception}
     */
    function p5CatalogueFor(array $outline, User $by, string $prefix = 'p5'): array
    {
        return [
            'm1' => p5MisconceptionFor($outline['version'], $outline['concepts']['first'], "{$prefix}_m1", $by),
            'm2' => p5MisconceptionFor($outline['version'], $outline['concepts']['first'], "{$prefix}_m2", $by, null, ['title' => 'পরীক্ষামূলক ভুল খ', 'learner_title' => 'পরীক্ষামূলক অনুশীলন খ']),
            'm3' => p5MisconceptionFor($outline['version'], $outline['concepts']['second'], "{$prefix}_m3", $by, null, ['title' => 'পরীক্ষামূলক ভুল গ', 'learner_title' => 'পরীক্ষামূলক অনুশীলন গ']),
        ];
    }

    /**
     * A Phase 5 class: see the file header. Several worlds may share one
     * curriculum (pass `curriculum` from an earlier world) and one pair of
     * content staff; phones, EIINs and usernames must differ.
     *
     * @param  array{outline: array<string, mixed>, catalogue: array<string, CurriculumVersionMisconception>}|null  $curriculum
     * @return array<string, mixed>
     */
    function p5World(
        string $adminPhone = '01811111155',
        string $eiin = '055555',
        string $instructorPhone = '01977777755',
        string $usernamePrefix = 'sp5kid',
        int $rosterSize = 3,
        ?CarbonInterface $insightsSince = null,
        ?User $author = null,
        ?User $reviewer = null,
        ?array $curriculum = null,
    ): array {
        [$institute, $admin] = readyInstitute($adminPhone, $eiin);
        p5FeatureAt($institute, FeatureKey::Learning, true, now()->subYear());
        p5FeatureAt($institute, FeatureKey::Assessments, true, now()->subYear());
        p5FeatureAt($institute, FeatureKey::ClassInsights, true, $insightsSince ?? now()->subYear());

        $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
        $class = sessionClassFor($session, $admin);
        $section = sectionFor($class, $admin);
        $classSubject = classSubjectFor($class, $admin, 'bangla');
        [$instructor, $instructorMembership] = instructorMember($institute, $instructorPhone);
        $assignment = assignmentFor($section, $classSubject, $instructorMembership, $admin, ['status' => InstructorAssignmentStatus::Active]);

        $students = [];
        $enrollments = [];

        for ($roll = 1; $roll <= $rosterSize; $roll++) {
            $student = studentMemberOf($institute, $usernamePrefix.$roll);
            $students[] = $student;
            $enrollments[] = enrollmentFor($section, membershipOf($student, $institute), $admin, ['status' => EnrollmentStatus::Active, 'roll_number' => (string) $roll]);
            learnerFor($student);
        }

        $author ??= curriculumAuthor();
        $reviewer ??= curriculumReviewer();

        if ($curriculum === null) {
            $outline = publishedOutline(curriculumFor($author, 'bangla'), $author, $reviewer, 'p5');
            $curriculum = ['outline' => $outline, 'catalogue' => p5CatalogueFor($outline, $author)];
        }

        $outline = $curriculum['outline'];
        $curriculumVersion = $outline['version'];
        $content = contentFor($curriculumVersion->curriculum, $author);
        $version = contentVersionFor($content, $curriculumVersion, $author, $outline['topics'][0], ['status' => ContentVersionStatus::Published], $reviewer);
        contentConceptFor($version, $outline['concepts']['first']);

        return [
            'institute' => $institute, 'admin' => $admin, 'globalAdmin' => p5GlobalAdmin(), 'session' => $session, 'class' => $class, 'section' => $section,
            'classSubject' => $classSubject, 'instructor' => $instructor, 'instructorMembership' => $instructorMembership, 'assignment' => $assignment,
            'students' => $students, 'enrollments' => $enrollments, 'student' => $students[0] ?? null, 'enrollment' => $enrollments[0] ?? null,
            'author' => $author, 'reviewer' => $reviewer, 'outline' => $outline, 'catalogue' => $curriculum['catalogue'],
            'curriculum' => $curriculumVersion->curriculum, 'curriculumVersion' => $curriculumVersion, 'content' => $content, 'version' => $version,
            'insightsSince' => $insightsSince ?? now()->subYear(),
        ];
    }

    /**
     * The world seen from another roster child (index into the roster).
     *
     * @param  array<string, mixed>  $world
     * @return array<string, mixed>
     */
    function p5Child(array $world, int $index): array
    {
        return [...$world, 'student' => $world['students'][$index], 'enrollment' => $world['enrollments'][$index]];
    }

    /**
     * A wrong-answer link (raw insert): a wrong option of a choice or blank
     * question, or a wrong number of a number question, of the question's
     * own version and its pin.
     *
     * @param  array<string, mixed>  $state
     */
    function p5LinkFor(ContentCheckQuestion $question, CurriculumVersionMisconception $misconception, ?ContentCheckOption $option = null, ?int $number = null, array $state = []): ContentCheckMisconceptionLink
    {
        $id = newUlid();
        DB::table('content_check_misconception_links')->insert([
            'id' => $id,
            'content_version_id' => $question->content_version_id,
            'curriculum_version_id' => (string) DB::table('content_versions')->where('id', $question->content_version_id)->value('curriculum_version_id'),
            'content_check_question_id' => $question->id,
            'question_type' => $question->type->value,
            'content_check_option_id' => $option?->id,
            'option_correct' => $option === null ? null : $option->is_correct,
            'number_value' => $number,
            'learning_misconception_id' => $misconception->learning_misconception_id,
            ...$state,
        ]);

        return ContentCheckMisconceptionLink::query()->findOrFail($id);
    }

    /**
     * The practice target of a practice version (raw insert).
     *
     * @param  array<string, mixed>  $state
     */
    function p5PracticeTargetFor(ContentVersion $version, CurriculumVersionMisconception $misconception, array $state = []): void
    {
        DB::table('content_practice_targets')->insert([
            'content_version_id' => $version->id,
            'content_id' => $version->content_id,
            'content_kind' => (string) DB::table('contents')->where('id', $version->content_id)->value('kind'),
            'curriculum_version_id' => $version->curriculum_version_id,
            'learning_misconception_id' => $misconception->learning_misconception_id,
            'learning_concept_id' => $misconception->learning_concept_id,
            ...$state,
        ]);
    }

    /**
     * A published practice set of the world's curriculum targeting a
     * misconception, declaring its concept.
     *
     * @param  array<string, mixed>  $world
     */
    function p5PracticeVersionFor(array $world, CurriculumVersionMisconception $misconception): ContentVersion
    {
        $content = contentFor($world['curriculum'], $world['author'], ContentAnchor::Topic, ContentKind::Practice);
        $version = contentVersionFor($content, $world['curriculumVersion'], $world['author'], $world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $world['reviewer']);
        contentConceptFor($version, LearningConcept::query()->findOrFail($misconception->learning_concept_id));
        p5PracticeTargetFor($version, $misconception);

        return $version;
    }

    /**
     * An observation of an evidence answer (raw insert): `clean` for a
     * correct answer, `hit` otherwise, carrying the run's institute, class
     * subject and subject.
     *
     * @param  array<string, mixed>  $state
     */
    function p5ObservationFor(LearningResponse $response, ContentCheckMisconceptionLink $link, array $state = []): LearningMisconceptionObservation
    {
        $run = LearningRun::query()->findOrFail($response->learning_run_id);
        $id = newUlid();
        DB::table('learning_misconception_observations')->insert([
            'id' => $id,
            'student_user_id' => $response->student_user_id,
            'institute_id' => $run->institute_id,
            'class_subject_id' => $run->class_subject_id,
            'subject_id' => $run->subject_id,
            'learning_misconception_id' => $link->learning_misconception_id,
            'outcome' => $response->is_correct ? 'clean' : 'hit',
            'learning_run_id' => $run->id,
            'content_version_id' => $run->content_version_id,
            'learning_response_id' => $response->id,
            'response_correct' => $response->is_correct,
            'response_evidence' => $response->is_evidence,
            'content_check_question_id' => $response->content_check_question_id,
            'question_type' => $response->question_type->value,
            'question_lineage_id' => $response->question_lineage_id,
            'content_check_misconception_link_id' => $link->id,
            'local_date' => $response->answered_on,
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return LearningMisconceptionObservation::query()->findOrFail($id);
    }

    /**
     * A published question set of the world's curriculum on its first
     * topic, declaring a concept (the outline's first by default), with one
     * question per type: a choice question has a correct option at position
     * 1 and a wrong one at 2; a number question's answer is 12.
     *
     * @param  array<string, mixed>  $world
     * @param  list<string>  $types
     * @param  array<string, mixed>  $state
     * @return array{content: Content, version: ContentVersion, questions: list<ContentCheckQuestion>}
     */
    function p5QuestionSetFor(array $world, array $types = ['choice', 'choice', 'number'], ?LearningConcept $concept = null, array $state = []): array
    {
        $concept ??= $world['outline']['concepts']['first'];
        $content = contentFor($world['curriculum'], $world['author'], ContentAnchor::Topic, ContentKind::QuestionSet);
        $version = contentVersionFor($content, $world['curriculumVersion'], $world['author'], $world['outline']['topics'][0], ['status' => ContentVersionStatus::Published, ...$state], $world['reviewer']);
        contentConceptFor($version, $concept);
        $questions = [];

        foreach ($types as $index => $type) {
            $question = checkQuestionFor($version, $type, $index + 1, $concept);

            if (in_array($type, ['choice', 'blank'], true)) {
                checkOptionFor($question, 1, true);
                checkOptionFor($question, 2);
            } elseif (in_array($type, ['match', 'order'], true)) {
                foreach ([1, 2, 3] as $position) {
                    checkItemFor($question, $position);
                }
            }

            $questions[] = $question;
        }

        return ['content' => $content, 'version' => $version, 'questions' => $questions];
    }

    /**
     * The raw columns of a draft in-app assessment of the world's
     * assignment.
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    function p5AssessmentRow(array $world, array $state = []): array
    {
        $classSubject = $world['classSubject'];

        return [
            'id' => newUlid(),
            'institute_id' => $world['institute']->id,
            'academic_session_id' => $world['session']->id,
            'session_class_id' => $world['class']->id,
            'class_section_id' => $world['section']->id,
            'class_subject_id' => $classSubject->id,
            'academic_level_id' => $classSubject->academic_level_id,
            'subject_id' => $classSubject->subject_id,
            'instructor_assignment_id' => $world['assignment']->id,
            'created_by_membership_id' => $world['instructorMembership']->id,
            'created_by_user_id' => $world['instructor']->id,
            'curriculum_id' => $world['curriculum']->id,
            'curriculum_version_id' => $world['curriculumVersion']->id,
            'create_key' => learningKey(),
            'title' => 'পরীক্ষামূলক যাচাই',
            'delivery' => 'in_app',
            'status' => 'draft',
            'item_count' => 0,
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            ...$state,
        ];
    }

    /**
     * An assessment of the world's assignment (raw insert). A published or
     * closed state gets a window and a publisher unless the state gives them.
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     */
    function p5AssessmentFor(array $world, array $state = []): Assessment
    {
        $status = $state['status'] ?? 'draft';
        $published = in_array($status, ['published', 'closed'], true) ? [
            'opens_on' => now()->toDateString(), 'closes_on' => now()->addDays(3)->toDateString(),
            'published_at' => now(), 'published_by_user_id' => $world['instructor']->id, 'item_count' => 3,
        ] : [];
        $closed = $status === 'closed' ? ['closed_at' => now(), 'closed_by_user_id' => $world['instructor']->id] : [];
        $row = p5AssessmentRow($world, [...$published, ...$closed, ...$state]);
        DB::table('assessments')->insert($row);

        return Assessment::query()->findOrFail($row['id']);
    }

    /**
     * An item of an assessment pinning a question (raw insert).
     *
     * @param  array<string, mixed>  $state
     */
    function p5ItemFor(Assessment $assessment, ContentCheckQuestion $question, int $position = 1, array $state = []): AssessmentItem
    {
        $version = DB::table('content_versions')->where('id', $question->content_version_id)->first(['content_id']);
        $content = DB::table('contents')->where('id', $version->content_id)->first(['id', 'anchor', 'kind']);
        $id = newUlid();
        DB::table('assessment_items')->insert([
            'id' => $id,
            'assessment_id' => $assessment->id,
            'delivery' => $assessment->delivery->value,
            'curriculum_id' => $assessment->curriculum_id,
            'position' => $position,
            'content_id' => $content->id,
            'content_anchor' => $content->anchor,
            'content_kind' => $content->kind,
            'content_version_id' => $question->content_version_id,
            'content_check_question_id' => $question->id,
            'question_type' => $question->type->value,
            'question_lineage_id' => $question->lineage_id,
            'learning_concept_id' => (string) DB::table('content_check_question_concepts')->where('content_check_question_id', $question->id)->value('learning_concept_id'),
            'created_at' => now(),
            ...$state,
        ]);

        return AssessmentItem::query()->findOrFail($id);
    }

    /**
     * A child's open in-app attempt (raw insert).
     *
     * @param  array<string, mixed>  $state
     */
    function p5AttemptFor(Assessment $assessment, StudentEnrollment $enrollment, array $state = []): AssessmentAttempt
    {
        $now = now();
        $id = newUlid();
        DB::table('assessment_attempts')->insert([
            'id' => $id,
            'assessment_id' => $assessment->id,
            'delivery' => $assessment->delivery->value,
            'institute_id' => $assessment->institute_id,
            'class_section_id' => $assessment->class_section_id,
            'class_subject_id' => $assessment->class_subject_id,
            'subject_id' => $assessment->subject_id,
            'student_user_id' => $enrollment->student_user_id,
            'student_enrollment_id' => $enrollment->id,
            'status' => 'open',
            'start_key' => learningKey(),
            'started_on' => $now->toDateString(),
            'started_at' => learningStamp($now),
            'last_activity_at' => learningStamp($now),
            'created_at' => learningStamp($now),
            'updated_at' => learningStamp($now),
            ...$state,
        ]);

        return AssessmentAttempt::query()->findOrFail($id);
    }

    /**
     * A correct final answer to an item with the answer field its type
     * needs (raw insert), unless the state says otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    function p5AnswerFor(AssessmentAttempt $attempt, AssessmentItem $item, array $state = []): AssessmentAnswer
    {
        $type = $item->question_type->value;
        $id = newUlid();
        DB::table('assessment_answers')->insert([
            'id' => $id,
            'assessment_attempt_id' => $attempt->id,
            'assessment_id' => $attempt->assessment_id,
            'student_user_id' => $attempt->student_user_id,
            'assessment_item_id' => $item->id,
            'content_check_question_id' => $item->content_check_question_id,
            'question_type' => $type,
            'question_lineage_id' => $item->question_lineage_id,
            'option_id' => in_array($type, ['choice', 'blank'], true)
                ? DB::table('content_check_options')->where('content_check_question_id', $item->content_check_question_id)->where('is_correct', true)->value('id')
                : null,
            'number_value' => $type === 'number' ? 12 : null,
            'arrangement' => in_array($type, ['match', 'order'], true) ? '1,2,3' : null,
            'is_correct' => true,
            'request_key' => learningKey(),
            'answered_on' => now()->toDateString(),
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return AssessmentAnswer::query()->findOrFail($id);
    }

    /**
     * A child's entered paper sheet of a paper assessment, saved by the
     * world's instructor (raw insert).
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     */
    function p5SheetFor(array $world, Assessment $assessment, StudentEnrollment $enrollment, array $state = []): AssessmentPaperSheet
    {
        $id = newUlid();
        DB::table('assessment_paper_sheets')->insert([
            'id' => $id,
            'assessment_id' => $assessment->id,
            'delivery' => $assessment->delivery->value,
            'institute_id' => $assessment->institute_id,
            'class_section_id' => $assessment->class_section_id,
            'class_subject_id' => $assessment->class_subject_id,
            'subject_id' => $assessment->subject_id,
            'student_enrollment_id' => $enrollment->id,
            'student_user_id' => $enrollment->student_user_id,
            'status' => 'entered',
            'entered_by_membership_id' => $world['instructorMembership']->id,
            'entered_by_user_id' => $world['instructor']->id,
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            ...$state,
        ]);

        return AssessmentPaperSheet::query()->findOrFail($id);
    }

    /**
     * A correct mark of a paper item on a sheet (raw insert): the correct
     * letter of a choice or blank item, 12 for a number item, unless the
     * state says otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    function p5MarkFor(AssessmentPaperSheet $sheet, AssessmentItem $item, array $state = []): AssessmentPaperMark
    {
        $type = $item->question_type->value;
        $id = newUlid();
        DB::table('assessment_paper_marks')->insert([
            'id' => $id,
            'assessment_paper_sheet_id' => $sheet->id,
            'sheet_status' => 'entered',
            'assessment_id' => $sheet->assessment_id,
            'assessment_item_id' => $item->id,
            'content_check_question_id' => $item->content_check_question_id,
            'question_type' => $type,
            'question_lineage_id' => $item->question_lineage_id,
            'option_id' => in_array($type, ['choice', 'blank'], true)
                ? DB::table('content_check_options')->where('content_check_question_id', $item->content_check_question_id)->where('is_correct', true)->value('id')
                : null,
            'number_value' => $type === 'number' ? 12 : null,
            'no_answer' => false,
            'is_correct' => true,
            'created_at' => now(),
            ...$state,
        ]);

        return AssessmentPaperMark::query()->findOrFail($id);
    }
}
