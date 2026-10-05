<?php

/*
| Helpers of the Phase 5 learner tests (slice B5): a learner world (the
| Phase 4 p4World) whose curriculum version declares a misconception
| catalogue (M1, M2 under the first concept, M3 under the second), a lesson
| with three linked questions (Q1 choice: its first wrong option → M1; Q2
| number, answer 12: the wrong number 13 → M1; Q3 choice: its first wrong
| option → M2), practice sets, the practice API call and answer helpers by
| prompt. All text is synthetic. Each test file opts in to a database trait
| itself.
*/

require_once __DIR__.'/LearnerHelpers.php';
require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumVersionMisconception;
use App\Modules\Curriculum\Models\LearningConcept;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

if (! function_exists('p5LearnerWorld')) {
    define('P5_LEARNER_MISCONCEPTION', ['learning_misconception_id', 'learner_title', 'lang']);
    define('P5_PRACTICE_OFFER', ['class_subject_id', 'subject' => P4_SUBJECT, 'misconception' => P5_LEARNER_MISCONCEPTION, 'concept' => P4_CONCEPT_REF, 'estimated_minutes', 'open_run_id', 'available', 'reason']);

    /**
     * The world of the file header. Another world passed as $share lends its
     * content staff, curriculum and catalogue (phones, EIINs and usernames
     * must differ).
     *
     * @return array<string, mixed>
     */
    function p5LearnerWorld(string $adminPhone = '01811111171', string $eiin = '071717', string $username = 'sp5learner', ?array $share = null): array
    {
        $world = p4World($adminPhone, $eiin, $username, $share['author'] ?? null, $share['reviewer'] ?? null, $share['outline'] ?? null);
        $world['catalogue'] = $share['catalogue'] ?? p5CatalogueFor($world['outline'], $world['author']);
        $first = $world['outline']['concepts']['first']->id;
        $q1 = p4Question($world['version'], 'choice', 1, $first, ['prompt' => 'পাঠ প্রশ্ন ১']);
        $q2 = p4Question($world['version'], 'number', 2, $first, ['prompt' => 'পাঠ প্রশ্ন ২']);
        $q3 = p4Question($world['version'], 'choice', 3, $first, ['prompt' => 'পাঠ প্রশ্ন ৩']);

        $world['questions'] = [$q1, $q2, $q3];
        $world['links'] = [
            'q1' => p5LinkFor($q1, $world['catalogue']['m1'], p5Option($q1, 2)),
            'q2' => p5LinkFor($q2, $world['catalogue']['m1'], null, 13),
            'q3' => p5LinkFor($q3, $world['catalogue']['m2'], p5Option($q3, 2)),
        ];

        return $world;
    }

    function p5Option(ContentCheckQuestion $question, int $position): ContentCheckOption
    {
        return ContentCheckOption::query()->where('content_check_question_id', $question->id)->where('position', $position)->firstOrFail();
    }

    /**
     * A published practice set targeting a misconception: topic-anchored on
     * the world's first topic, a primary paragraph, $minutes minutes, and
     * $count choice questions of the target's concept whose first $linked
     * have their first wrong option linked to the target.
     *
     * @param  array<string, mixed>  $world
     * @return array{content_id: string, version: ContentVersion, questions: list<ContentCheckQuestion>}
     */
    function p5PracticeSet(array $world, CurriculumVersionMisconception $target, int $count = 4, int $linked = 3, int $minutes = 5, string $prefix = 'অনুশীলন'): array
    {
        $version = p5PracticeVersionFor($world, $target);
        DB::table('content_versions')->where('id', $version->id)->update(['estimated_minutes' => $minutes]);
        DB::table('content_version_translations')->where('content_version_id', $version->id)->update(['title' => 'পরীক্ষামূলক অনুশীলন-সেট']);
        p4Paragraph($version, 'primary', 1, 'অনুশীলনের ব্যাখ্যা');
        $concept = LearningConcept::query()->findOrFail($target->learning_concept_id);
        $questions = [];

        for ($position = 1; $position <= $count; $position++) {
            $question = p4Question($version, 'choice', $position, $concept->id, ['prompt' => "{$prefix} প্রশ্ন {$position}"]);

            if ($position <= $linked) {
                p5LinkFor($question, $target, p5Option($question, 2));
            }

            $questions[] = $question;
        }

        return ['content_id' => $version->content_id, 'version' => $version->refresh(), 'questions' => $questions];
    }

    /**
     * A published question set of the world's curriculum on its first topic
     * with one choice question of the first concept (a bank content that no
     * learner flow may reach).
     *
     * @param  array<string, mixed>  $world
     */
    function p5BankSet(array $world): ContentVersion
    {
        $content = contentFor($world['curriculum'], $world['author'], ContentAnchor::Topic, ContentKind::QuestionSet);
        $version = contentVersionFor($content, $world['curriculumVersion'], $world['author'], $world['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $world['reviewer']);
        contentConceptFor($version, $world['outline']['concepts']['first']);
        p4Question($version, 'choice', 1, $world['outline']['concepts']['first']->id, ['prompt' => 'প্রশ্নভান্ডারের প্রশ্ন ১']);

        return $version->refresh();
    }

    function p5StartPractice(TestCase $test, array $world, string $misconceptionId, ?string $key = null, array $extra = []): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/class-subjects/{$world['classSubject']->id}/practice-runs"), [
            'request_key' => $key ?? learningKey(),
            'learning_misconception_id' => $misconceptionId,
            ...$extra,
        ]);
    }

    /**
     * Answers every open question of the run's current round: the questions
     * whose prompt is listed are answered with their first wrong answer, the
     * others right. Returns the last response.
     *
     * @param  list<string>  $wrongPrompts
     */
    function p5AnswerRound(TestCase $test, array $world, string $runId, array $wrongPrompts = []): TestResponse
    {
        $round = p4ShowRun($test, $world, $runId)->assertOk()->json('data.round');
        $response = null;

        foreach ($round['questions'] as $question) {
            if ($question['answer'] !== null) {
                continue;
            }

            $response = p4Answer($test, $world, $runId, $question['id'], p4AnswerFor($question, ! in_array($question['prompt'], $wrongPrompts, true)))->assertOk();
        }

        return $response ?? throw new RuntimeException('No open question.');
    }

    /**
     * One lesson run of the world's lesson at the current test instant,
     * round 1 answered (the listed prompts wrong), completed when it passes.
     *
     * @param  list<string>  $wrongPrompts
     */
    function p5LessonDay(TestCase $test, array $world, array $wrongPrompts = []): string
    {
        $runId = p4OpenRound($test, $world);
        p5AnswerRound($test, $world, $runId, $wrongPrompts);

        return $runId;
    }

    /**
     * M1 recurring for the world's student: a lesson day two days ago with
     * Q1 wrong (a hit of M1 on one lineage), and one yesterday with Q2 wrong
     * (a hit on another lineage), both at noon Asia/Dhaka; the clock is back
     * at the instant the test had. For a student without learner rows yet.
     *
     * @param  array<string, mixed>  $world
     */
    function p5MakeRecurring(TestCase $test, array $world, int $firstDaysAgo = 2, int $secondDaysAgo = 1): void
    {
        $now = now()->toImmutable();
        $noon = fn (int $days) => $now->setTimezone('Asia/Dhaka')->startOfDay()->subDays($days)->setTime(12, 0)->utc();

        // The world's fresh profile was stamped at creation; learner instants only move forward (D-170).
        DB::table('learning_profiles')->where('student_user_id', $world['student']->id)->update(['updated_at' => learningStamp($noon($firstDaysAgo)->subHour())]);
        $test->travelTo($noon($firstDaysAgo));
        p5LessonDay($test, $world, ['পাঠ প্রশ্ন ১']);
        $test->travelTo($noon($secondDaysAgo));
        p5LessonDay($test, $world, ['পাঠ প্রশ্ন ২']);
        $test->travelTo($now);
    }
}
