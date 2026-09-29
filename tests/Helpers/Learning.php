<?php

/*
| Shared helpers for Phase 4 learning tests: raw builders of check
| questions, options, items, slides and learner rows, written directly (not
| through the Actions), so schema and rule tests do not depend on the API;
| and learningWorld(), a student with a current enrolment in Class 3
| Mathematics whose curriculum has a published outline and a published
| topic lesson. All text is synthetic. Learner rows use explicit instants
| with microseconds, as the Actions do (spec §3.0). Each test file opts in
| to a database trait itself.
*/

require_once __DIR__.'/Content.php';
require_once __DIR__.'/Lottie.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentCheckItem;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\Content\Models\ContentSlide;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\Institute;
use App\Modules\Learning\Models\LearningBadgeAward;
use App\Modules\Learning\Models\LearningConceptEvidence;
use App\Modules\Learning\Models\LearningProfile;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningResponse;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Models\LearningRunQuestion;
use App\Modules\Learning\Models\LearningStarEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (! function_exists('learningTestUlid')) {
    /**
     * A deterministic, valid lower-case Crockford ULID (no i, l, o or u)
     * for a seed, for framework-free tests.
     */
    function learningTestUlid(string|int $seed): string
    {
        $alphabet = '0123456789abcdefghjkmnpqrstvwxyz';
        $bytes = hash('sha256', 'vth-p4|'.$seed, true);
        $id = '01j';

        for ($i = 0; strlen($id) < 26; $i++) {
            $id .= $alphabet[ord($bytes[$i]) % 32];
        }

        return $id;
    }

    /**
     * The database refuses the write (FK, unique or CHECK).
     */
    function learningRefused(callable $write): void
    {
        expect($write)->toThrow(QueryException::class);
    }

    /**
     * The names of a table's constraints of one type (CHECK, FOREIGN KEY,
     * UNIQUE, PRIMARY KEY), sorted.
     *
     * @return list<string>
     */
    function p4ConstraintNames(string $table, string $type): array
    {
        return collect(DB::select(
            'select constraint_name as name from information_schema.table_constraints where table_schema = database() and table_name = ? and constraint_type = ?',
            [$table, $type],
        ))->pluck('name')->sort()->values()->all();
    }

    /**
     * A table's foreign keys: name => [referenced table, [columns], [referenced columns]].
     *
     * @return array<string, array{0: string, 1: list<string>, 2: list<string>}>
     */
    function p4ForeignKeys(string $table): array
    {
        $rows = DB::select(
            'select constraint_name as name, column_name as col, referenced_table_name as parent, referenced_column_name as parent_col
             from information_schema.key_column_usage
             where table_schema = database() and table_name = ? and referenced_table_name is not null
             order by constraint_name, ordinal_position',
            [$table],
        );
        $keys = [];

        foreach ($rows as $row) {
            $keys[$row->name] ??= [$row->parent, [], []];
            $keys[$row->name][1][] = $row->col;
            $keys[$row->name][2][] = $row->parent_col;
        }

        ksort($keys);

        return $keys;
    }

    /**
     * A table's indexes: name => [columns], unique or not, sorted by name.
     *
     * @return array<string, list<string>>
     */
    function p4Indexes(string $table, bool $unique): array
    {
        $rows = DB::select(
            'select index_name as name, column_name as col from information_schema.statistics
             where table_schema = database() and table_name = ? and non_unique = ? and index_name <> ?
             order by index_name, seq_in_index',
            [$table, $unique ? 0 : 1, 'PRIMARY'],
        );
        $indexes = [];

        foreach ($rows as $row) {
            $indexes[$row->name][] = $row->col;
        }

        ksort($indexes);

        return $indexes;
    }

    /**
     * A table's columns: name => column type, with " null" when nullable
     * and " stored" when generated.
     *
     * @return array<string, string>
     */
    function p4Columns(string $table): array
    {
        $rows = DB::select(
            'select column_name as name, column_type as type, is_nullable as nullable, extra as extra from information_schema.columns
             where table_schema = database() and table_name = ? order by ordinal_position',
            [$table],
        );
        $columns = [];

        foreach ($rows as $row) {
            $columns[$row->name] = $row->type.($row->nullable === 'YES' ? ' null' : '').(str_contains(strtolower((string) $row->extra), 'stored generated') ? ' stored' : '');
        }

        return $columns;
    }

    /**
     * A lower-cased v4 UUID, the shape of request_key and start_key.
     */
    function learningKey(): string
    {
        return strtolower((string) Str::uuid());
    }

    /**
     * The instant of a learner row, with microseconds.
     */
    function learningStamp(?DateTimeInterface $at = null): string
    {
        return ($at ?? now())->format('Y-m-d H:i:s.u');
    }

    /**
     * A check question of a version, with a Bangla prompt and, when given,
     * its concept link (which must be one of the version's concepts). A
     * number question gets the answer 12 unless the state says otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    function checkQuestionFor(ContentVersion $version, string $type = 'choice', int $position = 1, ?LearningConcept $concept = null, array $state = []): ContentCheckQuestion
    {
        $question = new ContentCheckQuestion;
        $question->forceFill([
            'content_version_id' => $version->id,
            'lineage_id' => newUlid(),
            'position' => $position,
            'type' => $type,
            'number_answer' => $type === 'number' ? 12 : null,
            ...$state,
        ])->save();

        DB::table('content_check_question_translations')->insert([
            'content_check_question_id' => $question->id, 'locale' => 'bn', 'prompt' => 'পরীক্ষামূলক প্রশ্ন', 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($concept !== null) {
            DB::table('content_check_question_concepts')->insert([
                'content_check_question_id' => $question->id, 'content_version_id' => $version->id, 'learning_concept_id' => $concept->id,
            ]);
        }

        return $question->refresh();
    }

    /**
     * An option (or word tile) of a choice or blank question, with a Bangla text.
     *
     * @param  array<string, mixed>  $state
     */
    function checkOptionFor(ContentCheckQuestion $question, int $position = 1, bool $correct = false, array $state = []): ContentCheckOption
    {
        $option = new ContentCheckOption;
        $option->forceFill([
            'content_check_question_id' => $question->id,
            'question_type' => $question->type->value,
            'lineage_id' => newUlid(),
            'position' => $position,
            'is_correct' => $correct,
            ...$state,
        ])->save();

        DB::table('content_check_option_translations')->insert([
            'content_check_option_id' => $option->id, 'locale' => 'bn', 'text' => 'উত্তর '.$position, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $option->refresh();
    }

    /**
     * An item of an order question or a pair of a match question, with Bangla texts.
     *
     * @param  array<string, mixed>  $state
     */
    function checkItemFor(ContentCheckQuestion $question, int $position = 1, array $state = []): ContentCheckItem
    {
        $item = new ContentCheckItem;
        $item->forceFill([
            'content_check_question_id' => $question->id,
            'question_type' => $question->type->value,
            'lineage_id' => newUlid(),
            'position' => $position,
            ...$state,
        ])->save();

        DB::table('content_check_item_translations')->insert([
            'content_check_item_id' => $item->id, 'locale' => 'bn', 'text' => 'কার্ড '.$position,
            'match_text' => $question->type->value === 'match' ? 'জোড়া '.$position : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $item->refresh();
    }

    /**
     * A pre-made slide of a variant whose type follows its visual, with a
     * Bangla row (alt text; overrides in $translation). A Lottie slide gets
     * the still frame `last`.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $translation
     */
    function slideFor(ContentVersion $version, MediaAsset $visual, string $variant = 'primary', int $position = 1, array $state = [], array $translation = []): ContentSlide
    {
        $type = $visual->kind === MediaKind::Lottie ? 'lottie' : 'image';
        $slide = new ContentSlide;
        $slide->forceFill([
            'content_version_id' => $version->id,
            'lineage_id' => newUlid(),
            'variant' => $variant,
            'position' => $position,
            'type' => $type,
            'hold_seconds' => 6,
            'loop_animation' => false,
            'still_frame' => $type === 'lottie' ? 'last' : null,
            ...$state,
        ])->save();

        DB::table('content_slide_translations')->insert([
            'content_slide_id' => $slide->id, 'slide_type' => $slide->type->value, 'locale' => 'bn',
            'visual_media_id' => $visual->id, 'visual_media_kind' => $visual->kind->value, 'alt' => 'পরীক্ষামূলক ছবির বর্ণনা',
            'created_at' => now(), 'updated_at' => now(), ...$translation,
        ]);

        return $slide->refresh();
    }

    /**
     * The student's learning profile, created when missing.
     */
    function learnerFor(User $student): LearningProfile
    {
        if (! DB::table('learning_profiles')->where('student_user_id', $student->id)->exists()) {
            DB::table('learning_profiles')->insert(['student_user_id' => $student->id, 'created_at' => learningStamp(), 'updated_at' => learningStamp()]);
        }

        return LearningProfile::query()->findOrFail($student->id);
    }

    /**
     * A student with a current (active) enrolment in Class 3 Mathematics at
     * a new institute, a published Mathematics outline, and a published
     * topic lesson on its first topic that declares the first concept. The
     * student has a learning profile. Distinct phones and EIINs allow
     * several worlds in one test; one pair of content staff serves them all.
     *
     * @return array{institute: Institute, admin: User, student: User, session: AcademicSession, class: SessionClass, section: ClassSection, classSubject: ClassSubject, enrollment: StudentEnrollment, author: User, reviewer: User, outline: array<string, mixed>, curriculum: Curriculum, curriculumVersion: CurriculumVersion, content: Content, version: ContentVersion}
     */
    function learningWorld(string $adminPhone = '01811111111', string $eiin = '012345', string $username = 'sp4learner', ?User $author = null, ?User $reviewer = null, ?array $outline = null): array
    {
        [$institute, $admin] = readyInstitute($adminPhone, $eiin);
        $student = studentMemberOf($institute, $username);
        $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
        $class = sessionClassFor($session, $admin);
        $section = sectionFor($class, $admin);
        $classSubject = classSubjectFor($class, $admin, 'mathematics');
        $enrollment = enrollmentFor($section, membershipOf($student, $institute), $admin, ['status' => EnrollmentStatus::Active]);

        $author ??= curriculumAuthor();
        $reviewer ??= curriculumReviewer();
        $outline ??= publishedOutline(curriculumFor($author), $author, $reviewer);
        $curriculumVersion = $outline['version'];
        $content = contentFor($curriculumVersion->curriculum, $author);
        $version = contentVersionFor($content, $curriculumVersion, $author, $outline['topics'][0], ['status' => ContentVersionStatus::Published], $reviewer);
        contentConceptFor($version, $outline['concepts']['first']);
        learnerFor($student);

        return [
            'institute' => $institute, 'admin' => $admin, 'student' => $student, 'session' => $session, 'class' => $class, 'section' => $section,
            'classSubject' => $classSubject, 'enrollment' => $enrollment, 'author' => $author, 'reviewer' => $reviewer, 'outline' => $outline,
            'curriculum' => $curriculumVersion->curriculum, 'curriculumVersion' => $curriculumVersion, 'content' => $content, 'version' => $version,
        ];
    }

    /**
     * The raw columns of a lesson run of the world's student on its lesson:
     * full, explaining the primary variant, two rounds allowed.
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    function learningRunRow(array $world, array $state = []): array
    {
        $now = now();

        return [
            'id' => newUlid(),
            'student_user_id' => $world['student']->id,
            'institute_id' => $world['institute']->id,
            'academic_session_id' => $world['session']->id,
            'session_class_id' => $world['class']->id,
            'student_enrollment_id' => $world['enrollment']->id,
            'class_subject_id' => $world['classSubject']->id,
            'academic_level_id' => $world['classSubject']->academic_level_id,
            'subject_id' => $world['classSubject']->subject_id,
            'curriculum_id' => $world['curriculum']->id,
            'curriculum_version_id' => $world['curriculumVersion']->id,
            'content_id' => $world['content']->id,
            'content_anchor' => $world['content']->anchor->value,
            'content_version_id' => $world['version']->id,
            'kind' => 'lesson',
            'mode' => 'full',
            'focus_learning_concept_id' => null,
            'learning_remediation_id' => null,
            'status' => 'explaining',
            'current_variant' => 'primary',
            'variants_seen_mask' => 1,
            'explain_again_count' => 0,
            'round_number' => 0,
            'max_rounds' => 2,
            'start_key' => learningKey(),
            'started_on' => $now->toDateString(),
            'started_at' => learningStamp($now),
            'last_activity_at' => learningStamp($now),
            'created_at' => learningStamp($now),
            'updated_at' => learningStamp($now),
            ...$state,
        ];
    }

    /**
     * A learning run of the world's student (raw insert).
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     */
    function learningRunFor(array $world, array $state = []): LearningRun
    {
        $row = learningRunRow($world, $state);
        DB::table('learning_runs')->insert($row);

        return LearningRun::query()->findOrFail($row['id']);
    }

    /**
     * An active foundation walk of the world's student (raw insert), pinned
     * to the world's curriculum version, for the root concept given (the
     * outline's second concept by default), pointing at a probe of the
     * first concept.
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     */
    function remediationFor(array $world, array $state = []): LearningRemediation
    {
        $id = newUlid();
        $now = learningStamp();
        DB::table('learning_remediations')->insert([
            'id' => $id,
            'student_user_id' => $world['student']->id,
            'institute_id' => $world['institute']->id,
            'academic_session_id' => $world['session']->id,
            'session_class_id' => $world['class']->id,
            'student_enrollment_id' => $world['enrollment']->id,
            'class_subject_id' => $world['classSubject']->id,
            'academic_level_id' => $world['classSubject']->academic_level_id,
            'subject_id' => $world['classSubject']->subject_id,
            'curriculum_id' => $world['curriculum']->id,
            'curriculum_version_id' => $world['curriculumVersion']->id,
            'root_learning_concept_id' => $world['outline']['concepts']['second']->id,
            'status' => 'active',
            'current_learning_concept_id' => $world['outline']['concepts']['first']->id,
            'current_action' => 'probe',
            'current_depth' => 1,
            'current_attempt' => 1,
            'probes_used' => 0,
            'start_key' => learningKey(),
            'started_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            ...$state,
        ]);

        return LearningRemediation::query()->findOrFail($id);
    }

    /**
     * A question drawn into a round of a run (raw insert). The question must
     * belong to the run's pinned version and have its concept link.
     *
     * @param  array<string, mixed>  $state
     */
    function runQuestionFor(LearningRun $run, ContentCheckQuestion $question, int $round = 1, int $position = 1, array $state = []): LearningRunQuestion
    {
        $id = newUlid();
        DB::table('learning_run_questions')->insert([
            'id' => $id,
            'learning_run_id' => $run->id,
            'student_user_id' => $run->student_user_id,
            'content_version_id' => $run->content_version_id,
            'round_number' => $round,
            'position' => $position,
            'content_check_question_id' => $question->id,
            'question_type' => $question->type->value,
            'question_lineage_id' => $question->lineage_id,
            'learning_concept_id' => (string) DB::table('content_check_question_concepts')->where('content_check_question_id', $question->id)->value('learning_concept_id'),
            'created_at' => learningStamp(),
            ...$state,
        ]);

        return LearningRunQuestion::query()->findOrFail($id);
    }

    /**
     * An answer to a drawn question (raw insert): a correct evidence answer
     * with the right answer field for the type unless the state says
     * otherwise.
     *
     * @param  array<string, mixed>  $state
     */
    function responseFor(LearningRunQuestion $drawn, array $state = []): LearningResponse
    {
        $type = $drawn->question_type->value;
        $id = newUlid();
        DB::table('learning_responses')->insert([
            'id' => $id,
            'learning_run_question_id' => $drawn->id,
            'learning_run_id' => $drawn->learning_run_id,
            'student_user_id' => $drawn->student_user_id,
            'round_number' => $drawn->round_number,
            'content_check_question_id' => $drawn->content_check_question_id,
            'question_type' => $type,
            'question_lineage_id' => $drawn->question_lineage_id,
            'learning_concept_id' => $drawn->learning_concept_id,
            'option_id' => in_array($type, ['choice', 'blank'], true)
                ? DB::table('content_check_options')->where('content_check_question_id', $drawn->content_check_question_id)->where('is_correct', true)->value('id')
                : null,
            'number_value' => $type === 'number' ? 12 : null,
            'arrangement' => in_array($type, ['match', 'order'], true) ? '1,2,3' : null,
            'is_correct' => true,
            'is_evidence' => true,
            'request_key' => learningKey(),
            'answered_on' => now()->toDateString(),
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return LearningResponse::query()->findOrFail($id);
    }

    /**
     * A check-round evidence row of a run for a concept of its subject (raw
     * insert): one correct answer, passed, now provisional.
     *
     * @param  array<string, mixed>  $state
     */
    function evidenceFor(LearningRun $run, string $conceptId, array $state = []): LearningConceptEvidence
    {
        $id = newUlid();
        DB::table('learning_concept_evidence')->insert([
            'id' => $id,
            'student_user_id' => $run->student_user_id,
            'learning_concept_id' => $conceptId,
            'subject_id' => $run->subject_id,
            'source' => 'check_round',
            'learning_run_id' => $run->id,
            'round_number' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'passed' => true,
            'local_date' => now()->toDateString(),
            'from_state' => null,
            'to_state' => 'provisional',
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return LearningConceptEvidence::query()->findOrFail($id);
    }

    /**
     * A star of a run (raw insert), amount 1; the reason's reference columns
     * come from the state.
     *
     * @param  array<string, mixed>  $state
     */
    function starFor(LearningRun $run, string $reason, string $awardRef, array $state = []): LearningStarEvent
    {
        $id = newUlid();
        DB::table('learning_star_events')->insert([
            'id' => $id,
            'student_user_id' => $run->student_user_id,
            'learning_run_id' => $run->id,
            'subject_id' => $run->subject_id,
            'reason' => $reason,
            'award_ref' => $awardRef,
            'amount' => 1,
            'local_date' => now()->toDateString(),
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return LearningStarEvent::query()->findOrFail($id);
    }

    /**
     * A badge of a run (raw insert); a topic badge needs instance_key and
     * curriculum_version_id in the state.
     *
     * @param  array<string, mixed>  $state
     */
    function badgeFor(LearningRun $run, string $badgeKey, array $state = []): LearningBadgeAward
    {
        $id = newUlid();
        DB::table('learning_badge_awards')->insert([
            'id' => $id,
            'student_user_id' => $run->student_user_id,
            'learning_run_id' => $run->id,
            'subject_id' => $run->subject_id,
            'badge_key' => $badgeKey,
            'local_date' => now()->toDateString(),
            'occurred_at' => learningStamp(),
            ...$state,
        ]);

        return LearningBadgeAward::query()->findOrFail($id);
    }
}
