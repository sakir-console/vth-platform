<?php

/*
| Shared helpers for the Phase 5 class-check tests (spec §10.1, B6):
| p5aWorld(), the Phase 5 class (p5World) with a published question set of
| the class subject's curriculum placed on its first topic (a linked choice
| question, a choice question, a number question with a linked wrong number
| and a blank question), requests as the instructor and as a child, and
| builders of published checks with their items. All text is synthetic.
| Each test file opts in to a database trait itself.
*/

require_once __DIR__.'/Phase5.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Content\Models\ContentCheckMisconceptionLink;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\Curriculum\Models\CurriculumVersionMisconception;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Learning\Models\LearningConceptEvidence;
use App\Modules\Learning\Models\LearningMisconceptionObservation;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\OptionOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

if (! function_exists('p5aWorld')) {
    /**
     * The Phase 5 class with a published question set: questions q[0]
     * (choice; its wrong option 2 linked to m1), q[1] (choice), q[2]
     * (number, answer 12; the wrong number 7 linked to m2) and q[3] (blank;
     * its wrong tile 2 linked to m1).
     *
     * @return array<string, mixed>
     */
    function p5aWorld(int $rosterSize = 3, string $adminPhone = '01811111155', string $eiin = '055555', string $instructorPhone = '01977777755', string $usernamePrefix = 'sp5kid', ?array $curriculum = null, ?User $author = null, ?User $reviewer = null): array
    {
        $w = p5World($adminPhone, $eiin, $instructorPhone, $usernamePrefix, $rosterSize, null, $author, $reviewer, $curriculum);
        $set = p5QuestionSetFor($w, ['choice', 'choice', 'number', 'blank']);
        $q = $set['questions'];
        p5LinkFor($q[0], $w['catalogue']['m1'], p5aOption($q[0], 2));
        p5LinkFor($q[2], $w['catalogue']['m2'], null, 7);
        p5LinkFor($q[3], $w['catalogue']['m1'], p5aOption($q[3], 2));

        return [...$w, 'set' => $set, 'q' => $q];
    }

    function p5aOption(ContentCheckQuestion $question, int $position): ContentCheckOption
    {
        return ContentCheckOption::query()->where('content_check_question_id', $question->id)->where('position', $position)->firstOrFail();
    }

    /**
     * A path under the world's assignment.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aPath(array $w, string $suffix = ''): string
    {
        return institutePath($w['institute'], '/my-classes/'.$w['assignment']->id.$suffix);
    }

    /**
     * A path under the child's own class checks.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aStudentPath(array $w, string $suffix = ''): string
    {
        return institutePath($w['institute'], '/my-assessments'.$suffix);
    }

    /**
     * @param  array<string, mixed>  $w
     */
    function p5aAsInstructor(TestCase $test, array $w): TestCase
    {
        return actAs($test, $w['instructor']->refresh());
    }

    /**
     * @param  array<string, mixed>  $w
     */
    function p5aAsStudent(TestCase $test, array $w, int $index = 0): TestCase
    {
        return actAs($test, $w['students'][$index]->refresh());
    }

    /**
     * T6 as the world's instructor.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $body
     */
    function p5aCreate(TestCase $test, array $w, array $body = []): TestResponse
    {
        return p5aAsInstructor($test, $w)->postJson(p5aPath($w, '/assessments'), [
            'create_key' => learningKey(), 'title' => 'যুক্তবর্ণের ছোট যাচাই', 'delivery' => 'in_app', ...$body,
        ]);
    }

    /**
     * T8 as the world's instructor: the given draft fields over a complete
     * draft with the first three questions and a window from today.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $body
     */
    function p5aSave(TestCase $test, array $w, string $assessmentId, int $version, array $body = []): TestResponse
    {
        return p5aAsInstructor($test, $w)->putJson(p5aPath($w, '/assessments/'.$assessmentId), [
            'version' => $version,
            'title' => 'যুক্তবর্ণের ছোট যাচাই',
            'delivery' => 'in_app',
            'opens_on' => now('Asia/Dhaka')->toDateString(),
            'closes_on' => now('Asia/Dhaka')->addDays(3)->toDateString(),
            'question_ids' => [$w['q'][0]->id, $w['q'][1]->id, $w['q'][2]->id],
            ...$body,
        ]);
    }

    /**
     * A transition (T9–T11) as the world's instructor.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aTransition(TestCase $test, array $w, string $assessmentId, string $action, int $version): TestResponse
    {
        return p5aAsInstructor($test, $w)->postJson(p5aPath($w, '/assessments/'.$assessmentId.'/'.$action), ['version' => $version]);
    }

    /**
     * A draft built and published through the API; returns the published
     * TeacherAssessment.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $save
     * @return array<string, mixed>
     */
    function p5aPublishedVia(TestCase $test, array $w, string $delivery = 'in_app', array $save = []): array
    {
        $created = p5aCreate($test, $w, ['delivery' => $delivery])->assertCreated()->json('data');
        $saved = p5aSave($test, $w, $created['id'], $created['version'], ['delivery' => $delivery, ...$save])->assertOk()->json('data');

        return p5aTransition($test, $w, $created['id'], 'publish', $saved['version'])->assertOk()->json('data');
    }

    /**
     * A published check (raw rows) with items pinning the given questions
     * (the world's first three by default), open from today for three days.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $state
     * @param  list<ContentCheckQuestion>|null  $questions
     */
    function p5aPublished(array $w, array $state = [], ?array $questions = null): Assessment
    {
        $questions ??= [$w['q'][0], $w['q'][1], $w['q'][2]];
        $today = now('Asia/Dhaka')->toDateString();
        $assessment = p5AssessmentFor($w, [
            'status' => 'published',
            'opens_on' => $today,
            'closes_on' => now('Asia/Dhaka')->addDays(3)->toDateString(),
            'item_count' => count($questions),
            ...$state,
        ]);

        foreach ($questions as $index => $question) {
            p5ItemFor($assessment, $question, $index + 1);
        }

        return $assessment->refresh();
    }

    /**
     * The items of a check, in position order.
     *
     * @return list<AssessmentItem>
     */
    function p5aItems(Assessment $assessment): array
    {
        return $assessment->items()->get()->all();
    }

    /**
     * The shown key of an option of an item in a child's attempt.
     */
    function p5aKeyOf(string $attemptId, AssessmentItem $item, int $position): int
    {
        $options = DB::table('content_check_options')->where('content_check_question_id', $item->content_check_question_id)->orderBy('position')
            ->get(['id', 'position'])->map(fn (object $row): array => ['id' => (string) $row->id, 'position' => (int) $row->position])->all();
        $optionId = collect($options)->firstWhere('position', $position)['id'];

        return (int) OptionOrder::keyOf($attemptId.'|'.$item->id, $options, $optionId);
    }

    /**
     * S3 as a child.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aStart(TestCase $test, array $w, string $assessmentId, int $index = 0, ?string $key = null): TestResponse
    {
        return p5aAsStudent($test, $w, $index)->postJson(p5aStudentPath($w, '/'.$assessmentId.'/attempt'), ['request_key' => $key ?? learningKey()]);
    }

    /**
     * S4 as a child.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $answer
     */
    function p5aAnswer(TestCase $test, array $w, string $assessmentId, string $itemId, array $answer, int $index = 0, ?string $key = null): TestResponse
    {
        return p5aAsStudent($test, $w, $index)->postJson(p5aStudentPath($w, '/'.$assessmentId.'/attempt/answers'), [
            'request_key' => $key ?? learningKey(), 'item_id' => $itemId, ...$answer,
        ]);
    }

    /**
     * S5 as a child.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aSubmit(TestCase $test, array $w, string $assessmentId, int $index = 0): TestResponse
    {
        return p5aAsStudent($test, $w, $index)->postJson(p5aStudentPath($w, '/'.$assessmentId.'/attempt/submit'), ['request_key' => learningKey()]);
    }

    /**
     * T15 as the world's instructor.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $body
     */
    function p5aSaveSheet(TestCase $test, array $w, string $assessmentId, string $enrollmentId, array $body): TestResponse
    {
        return p5aAsInstructor($test, $w)->putJson(p5aPath($w, '/assessments/'.$assessmentId.'/paper-sheets/'.$enrollmentId), $body);
    }

    /**
     * A move of a child to another section of the session (as
     * ManageEnrollments::move leaves it): the current enrolment ends as
     * `moved`, a new active enrolment (a new id) starts in the section.
     */
    function p5aMove(StudentEnrollment $from, ClassSection $to, User $by, ?string $roll = null): StudentEnrollment
    {
        $from->forceFill(['status' => EnrollmentStatus::Moved, 'ended_at' => now()])->save();

        return enrollmentFor($to, InstituteMembership::query()->findOrFail($from->membership_id), $by, [
            'status' => EnrollmentStatus::Active, 'roll_number' => $roll, 'previous_enrollment_id' => $from->id,
        ]);
    }

    /**
     * Noon of an Asia/Dhaka date, as a learner instant (UTC, microseconds).
     */
    function p5aNoon(string $date, string $time = '12:00:00'): string
    {
        return learningStamp(CarbonImmutable::parse($date.' '.$time, 'Asia/Dhaka')->utc());
    }

    /**
     * A completed lesson run of a roster child on the world's lesson, at
     * noon of an Asia/Dhaka date (raw insert; passed unless the state says
     * otherwise).
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $state
     */
    function p5aRun(array $w, int $index, string $date, array $state = []): LearningRun
    {
        $at = p5aNoon($date);

        return learningRunFor(p5Child($w, $index), [
            'status' => 'completed', 'outcome' => 'passed', 'round_number' => 1,
            'started_on' => $date, 'started_at' => $at, 'last_activity_at' => $at, 'ended_at' => $at, 'ended_on' => $date,
            'created_at' => $at, 'updated_at' => $at,
            ...$state,
        ]);
    }

    /**
     * A choice question of the world's lesson for a misconception's concept,
     * with a correct option 1 and a wrong option 2 linked to it (the lesson
     * version declares the concept first when it does not yet).
     *
     * @param  array<string, mixed>  $w
     */
    function p5aLessonQuestion(array $w, CurriculumVersionMisconception $misconception): ContentCheckQuestion
    {
        $concept = LearningConcept::query()->findOrFail($misconception->learning_concept_id);

        if (! DB::table('content_version_concepts')->where('content_version_id', $w['version']->id)->where('learning_concept_id', $concept->id)->exists()) {
            contentConceptFor($w['version'], $concept);
        }

        $position = ((int) DB::table('content_check_questions')->where('content_version_id', $w['version']->id)->max('position')) + 1;
        $question = checkQuestionFor($w['version'], 'choice', $position, $concept);
        checkOptionFor($question, 1, true);
        checkOptionFor($question, 2);
        p5LinkFor($question, $misconception, p5aOption($question, 2));

        return $question;
    }

    /**
     * An observation of a roster child at noon of an Asia/Dhaka date,
     * through a raw completed run, its drawn question and an evidence
     * response: a `hit` answers the linked wrong option, a `clean` the
     * correct one. A new linked question (a new lineage) unless one is given.
     *
     * @param  array<string, mixed>  $w
     */
    function p5aObserve(array $w, int $index, CurriculumVersionMisconception $misconception, string $date, bool $hit = true, ?ContentCheckQuestion $question = null): LearningMisconceptionObservation
    {
        $question ??= p5aLessonQuestion($w, $misconception);
        $link = ContentCheckMisconceptionLink::query()
            ->where('content_check_question_id', $question->id)
            ->where('learning_misconception_id', $misconception->learning_misconception_id)
            ->orderBy('id')
            ->firstOrFail();
        $correct = (string) DB::table('content_check_options')->where('content_check_question_id', $question->id)->where('is_correct', true)->value('id');
        $run = p5aRun($w, $index, $date);
        $at = p5aNoon($date);
        $response = responseFor(runQuestionFor($run, $question), [
            'option_id' => $hit ? $link->content_check_option_id : $correct,
            'is_correct' => ! $hit,
            'answered_on' => $date,
            'occurred_at' => $at,
        ]);

        return p5ObservationFor($response, $link, ['local_date' => $date, 'occurred_at' => $at]);
    }

    /**
     * Two hits of a misconception for a roster child on two dates and two
     * lineages: `recurring` for the tracker (D-205).
     *
     * @param  array<string, mixed>  $w
     */
    function p5aRecurring(array $w, int $index, CurriculumVersionMisconception $misconception, string $first, string $second): void
    {
        p5aObserve($w, $index, $misconception, $first);
        p5aObserve($w, $index, $misconception, $second);
    }

    /**
     * Check-round evidence of a roster child for a concept at noon of an
     * Asia/Dhaka date (raw run and evidence rows).
     *
     * @param  array<string, mixed>  $w
     */
    function p5aEvidence(array $w, int $index, string $conceptId, string $date, bool $passed): LearningConceptEvidence
    {
        $run = p5aRun($w, $index, $date, $passed ? [] : ['outcome' => 'not_yet']);

        return evidenceFor($run, $conceptId, [
            'passed' => $passed, 'correct_count' => $passed ? 1 : 0, 'to_state' => $passed ? 'provisional' : 'learning',
            'local_date' => $date, 'occurred_at' => p5aNoon($date),
        ]);
    }

    /**
     * Two failed rounds of a concept on a date: `struggling` (D-162).
     *
     * @param  array<string, mixed>  $w
     */
    function p5aStruggling(array $w, int $index, string $conceptId, string $date): void
    {
        p5aEvidence($w, $index, $conceptId, $date, false);
        p5aEvidence($w, $index, $conceptId, $date, false);
    }

    /**
     * "I didn't understand" taps of a roster child in a raw completed run
     * on a content at noon of an Asia/Dhaka date (the world's lesson unless
     * the run state names another content and version).
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $runState
     */
    function p5aConfusion(array $w, int $index, string $date, int $taps = 1, array $runState = []): void
    {
        $run = p5aRun($w, $index, $date, $runState);

        for ($tap = 0; $tap < $taps; $tap++) {
            DB::table('learning_confusions')->insert([
                'id' => newUlid(),
                'learning_run_id' => $run->id,
                'student_user_id' => $run->student_user_id,
                'content_version_id' => $run->content_version_id,
                'trigger_kind' => 'learner',
                'from_variant' => 'primary',
                'to_variant' => 'simpler_words',
                'block_lineage_id' => null,
                'request_key' => learningKey(),
                'occurred_at' => p5aNoon($date),
            ]);
        }
    }

    /**
     * Every key of a JSON document, at any depth.
     *
     * @param  array<mixed>  $data
     * @return list<string>
     */
    function p5aKeys(array $data): array
    {
        $keys = [];

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $keys[] = $key;
            }

            if (is_array($value)) {
                array_push($keys, ...p5aKeys($value));
            }
        }

        return $keys;
    }
}
