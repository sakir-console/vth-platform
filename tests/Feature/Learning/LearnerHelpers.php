<?php

/*
| Helpers of the learner API tests (Phase 4, slices B4–B6): a learning
| world with the `learning` feature enabled and a readable primary
| explanation, check questions of every type with their texts (and the
| answers kept in a registry keyed by the Bangla prompt, so tests answer by
| label as the browser flow does), and the learner API calls. All text is
| synthetic. Each test file opts in to a database trait itself.
*/

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

if (! function_exists('p4World')) {
    define('P4_SUBJECT', ['id', 'key', 'name', 'name_en']);
    define('P4_CONCEPT_REF', ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number']);
    define('P4_BADGE', ['key', 'topic', 'earned_on']);

    /**
     * learningWorld() with `learning` enabled at the institute and a
     * paragraph in the lesson's primary variant.
     *
     * @return array<string, mixed>
     */
    function p4World(string $adminPhone = '01811111111', string $eiin = '012345', string $username = 'sp4learner', ?User $author = null, ?User $reviewer = null, ?array $outline = null): array
    {
        $world = learningWorld($adminPhone, $eiin, $username, $author, $reviewer, $outline);
        p4EnableLearning($world['institute'], $world['admin']);
        p4Paragraph($world['version'], 'primary', 1, 'মূল ব্যাখ্যার অনুচ্ছেদ');

        return $world;
    }

    function p4EnableLearning(Institute $institute, User $by, bool $enabled = true): void
    {
        setFeature($institute, FeatureKey::Learning, $enabled, $by);
    }

    /**
     * A paragraph block of a variant with one Bangla span.
     */
    function p4Paragraph(ContentVersion $version, string $variant, int $position, string $text): string
    {
        $block = blockFor($version, BlockType::Paragraph, Variant::from($variant), $position);
        blockTranslationFor($block, 'bn', ['spans' => [['text' => $text, 'strong' => false]]]);

        return $block->lineage_id;
    }

    /**
     * A check question with complete Bangla texts: prompt, explanation, a
     * hint for number, match and order questions, texts and wrong-answer
     * feedback for options, items and pairs. Its answer is registered under
     * the prompt (p4RightAnswer, p4WrongAnswer).
     *
     * @param  array<string, mixed>  $spec  prompt, options ([text, correct, feedback]), items ([text, match_text, feedback]), number
     */
    function p4Question(ContentVersion $version, string $type, int $position, string $conceptId, array $spec = []): ContentCheckQuestion
    {
        $prompt = $spec['prompt'] ?? match ($type) {
            'blank' => "প্রশ্ন {$position}: ৩ × ৪ = ___ হয়",
            default => "প্রশ্ন {$position}: {$type} খেলা",
        };
        $question = new ContentCheckQuestion;
        $question->forceFill([
            'content_version_id' => $version->id,
            'lineage_id' => $spec['lineage_id'] ?? newUlid(),
            'position' => $position,
            'type' => $type,
            'number_answer' => $type === 'number' ? ($spec['number'] ?? 12) : null,
        ])->save();

        DB::table('content_check_question_translations')->insert([
            'content_check_question_id' => $question->id, 'locale' => 'bn', 'prompt' => $prompt,
            'explanation' => "ব্যাখ্যা {$position}: চারটি করে তিন সারি",
            'hint' => in_array($type, ['number', 'match', 'order'], true) ? "ইঙ্গিত {$position}: আবার গুনে দেখো" : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('content_check_question_concepts')->insert([
            'content_check_question_id' => $question->id, 'content_version_id' => $version->id, 'learning_concept_id' => $conceptId,
        ]);

        $answer = null;

        if (in_array($type, ['choice', 'blank'], true)) {
            $options = $spec['options'] ?? [["ঠিক {$position}", true, null], ["ভুল {$position}ক", false, "ভুলের কারণ {$position}ক"], ["ভুল {$position}খ", false, "ভুলের কারণ {$position}খ"]];

            foreach ($options as $index => [$text, $correct, $feedback]) {
                $option = checkOptionFor($question->refresh(), $index + 1, $correct);
                DB::table('content_check_option_translations')->where('content_check_option_id', $option->id)->update(['text' => $text, 'feedback' => $feedback]);

                if ($correct) {
                    $answer = $text;
                }
            }

            $wrong = collect($options)->first(fn (array $option): bool => ! $option[1])[0];
            $answer = ['right' => $answer, 'wrong' => $wrong];
        }

        if (in_array($type, ['match', 'order'], true)) {
            $items = $spec['items'] ?? ($type === 'match'
                ? [["বাম {$position}ক", "ডান {$position}ক", null], ["বাম {$position}খ", "ডান {$position}খ", "জোড়ার কারণ {$position}খ"], ["বাম {$position}গ", "ডান {$position}গ", null]]
                : [["ধাপ {$position}ক", null, null], ["ধাপ {$position}খ", null, null], ["ধাপ {$position}গ", null, null]]);

            foreach ($items as $index => [$text, $match, $feedback]) {
                $item = checkItemFor($question->refresh(), $index + 1);
                DB::table('content_check_item_translations')->where('content_check_item_id', $item->id)->update(['text' => $text, 'match_text' => $match, 'feedback' => $feedback]);
            }

            $answer = $items;
        }

        if ($type === 'number') {
            $answer = (int) ($spec['number'] ?? 12);
        }

        $GLOBALS['p4_answers'][$prompt] = ['type' => $type, 'answer' => $answer];

        return $question->refresh();
    }

    /**
     * The answer fields of a right (or wrong) answer to a shown question
     * (CheckQuestionView), chosen by label.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    function p4AnswerFor(array $view, bool $right = true): array
    {
        $known = $GLOBALS['p4_answers'][$view['prompt']] ?? throw new RuntimeException('Unknown question: '.$view['prompt']);
        $answer = $known['answer'];

        return match ($known['type']) {
            'choice', 'blank' => ['option_key' => collect($view['options'])->firstWhere('text', $right ? $answer['right'] : $answer['wrong'])['key']],
            'number' => ['number' => (string) ($right ? $answer : $answer + 1)],
            'order' => ['arrangement' => (function () use ($view, $answer, $right): array {
                $keys = array_map(fn (array $item): int => collect($view['items'])->firstWhere('text', $item[0])['key'], $answer);

                return $right ? $keys : array_reverse($keys);
            })()],
            'match' => ['arrangement' => (function () use ($view, $answer, $right): array {
                $matches = [];

                foreach ($view['pairs']['left'] as $left) {
                    $pair = collect($answer)->first(fn (array $item): bool => $item[0] === $left['text']);
                    $matches[] = collect($view['pairs']['right'])->firstWhere('text', $pair[1])['key'];
                }

                if (! $right) {
                    [$matches[0], $matches[1]] = [$matches[1], $matches[0]];
                }

                return $matches;
            })()],
        };
    }

    /**
     * Promotes the world's student into a new session (the old enrolment
     * completed, the old session closed) with a Mathematics class subject
     * of the same level; returns the world of the new class.
     *
     * @param  array<string, mixed>  $world
     * @return array<string, mixed>
     */
    function p4NewClass(array $world): array
    {
        $admin = $world['admin'];
        $world['enrollment']->forceFill(['status' => EnrollmentStatus::Completed, 'ended_at' => now()])->save();
        $world['session']->forceFill(['status' => AcademicSessionStatus::Closed, 'closed_at' => now()])->save();
        $session = academicSessionFor($world['institute'], $admin, ['status' => AcademicSessionStatus::Active, 'name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $class = sessionClassFor($session, $admin);
        $section = sectionFor($class, $admin);
        $classSubject = classSubjectFor($class, $admin, 'mathematics');
        $enrollment = enrollmentFor($section, membershipOf($world['student'], $world['institute']), $admin, ['status' => EnrollmentStatus::Active]);

        return [...$world, 'session' => $session, 'class' => $class, 'section' => $section, 'classSubject' => $classSubject, 'enrollment' => $enrollment];
    }

    /**
     * A projection row due for a refresher (due yesterday) in the given
     * state, with the evidence row it points at, on a raw completed run of
     * the world.
     *
     * @param  array<string, mixed>  $world
     */
    function p4DueConcept(array $world, string $conceptId, string $state = 'learning'): void
    {
        $yesterday = now()->subDay();
        $run = learningRunFor($world, ['status' => 'completed', 'outcome' => 'not_yet', 'ended_at' => learningStamp($yesterday), 'ended_on' => $yesterday->toDateString(),
            'started_at' => learningStamp($yesterday), 'last_activity_at' => learningStamp($yesterday), 'started_on' => $yesterday->toDateString(), 'round_number' => 1]);
        $passed = in_array($state, ['provisional', 'mastered'], true);
        $evidence = evidenceFor($run, $conceptId, ['passed' => $passed, 'correct_count' => $passed ? 1 : 0, 'to_state' => $state,
            'local_date' => $yesterday->toDateString(), 'occurred_at' => learningStamp($yesterday)]);
        DB::table('learning_concept_mastery')->insert([
            'student_user_id' => $world['student']->id, 'learning_concept_id' => $conceptId, 'subject_id' => $run->subject_id, 'state' => $state,
            'consecutive_failed' => $state === 'struggling' ? 2 : ($state === 'learning' ? 1 : 0), 'rounds_passed' => $passed ? 1 : 0, 'rounds_failed' => $passed ? 0 : 1,
            'provisional_on' => $state === 'provisional' ? $yesterday->toDateString() : null,
            'review_due_on' => $yesterday->toDateString(),
            'last_evidence_id' => $evidence->id, 'last_evidence_at' => learningStamp($yesterday),
            'created_at' => learningStamp($yesterday), 'updated_at' => learningStamp($yesterday),
        ]);
    }

    function p4Path(array $world, string $suffix = ''): string
    {
        return '/api/v1/institutes/'.$world['institute']->id.'/learning'.$suffix;
    }

    function p4AsStudent(TestCase $test, array $world): TestCase
    {
        return actAs($test, $world['student']);
    }

    function p4StartLesson(TestCase $test, array $world, ?string $contentId = null, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/class-subjects/{$world['classSubject']->id}/lessons/".($contentId ?? $world['content']->id).'/runs'), [
            'request_key' => $key ?? learningKey(),
        ]);
    }

    function p4StartReview(TestCase $test, array $world, string $conceptId, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/class-subjects/{$world['classSubject']->id}/reviews"), [
            'request_key' => $key ?? learningKey(),
            'learning_concept_id' => $conceptId,
        ]);
    }

    function p4ShowRun(TestCase $test, array $world, string $runId): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->getJson(p4Path($world, "/runs/{$runId}"));
    }

    function p4Check(TestCase $test, array $world, string $runId, int $round = 1, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/runs/{$runId}/checks"), ['request_key' => $key ?? learningKey(), 'round_number' => $round]);
    }

    function p4Confuse(TestCase $test, array $world, string $runId, string $from, ?string $key = null, ?string $block = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/runs/{$runId}/confusions"), ['request_key' => $key ?? learningKey(), 'from_variant' => $from, 'block_lineage_id' => $block]);
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    function p4Answer(TestCase $test, array $world, string $runId, string $runQuestionId, array $answer, ?string $key = null): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->postJson(p4Path($world, "/runs/{$runId}/answers"), ['request_key' => $key ?? learningKey(), 'run_question_id' => $runQuestionId, ...$answer]);
    }

    /**
     * Answers every open question of the run's current round, right or
     * wrong by position (`$rights[i]` for question i, true when missing),
     * and returns the last response.
     *
     * @param  list<bool>  $rights
     */
    function p4AnswerRound(TestCase $test, array $world, string $runId, array $rights = []): TestResponse
    {
        $round = p4ShowRun($test, $world, $runId)->assertOk()->json('data.round');
        $response = null;

        foreach ($round['questions'] as $index => $question) {
            if ($question['answer'] !== null) {
                continue;
            }

            $response = p4Answer($test, $world, $runId, $question['id'], p4AnswerFor($question, $rights[$index] ?? true))->assertOk();
        }

        return $response ?? throw new RuntimeException('No open question.');
    }

    /**
     * Starts the world's lesson and opens round 1 (the run id).
     */
    function p4OpenRound(TestCase $test, array $world, ?string $contentId = null): string
    {
        $runId = p4StartLesson($test, $world, $contentId)->assertCreated()->json('data.id');
        p4Check($test, $world, $runId, 1)->assertOk();

        return $runId;
    }

    /**
     * Another published content of the world's curriculum placed under its
     * current version: topic-anchored on the given topic, or
     * concept-anchored on the given concepts; with a Bangla title, a
     * primary paragraph and the concepts declared.
     *
     * @param  array<string, mixed>  $world
     * @param  list<LearningConcept>  $concepts
     * @param  array<string, mixed>  $state
     * @return array{content: Content, version: ContentVersion}
     */
    function p4Content(array $world, ContentKind $kind = ContentKind::Lesson, ?CurriculumTopic $topic = null, array $concepts = [], array $state = [], string $title = 'পরীক্ষামূলক পাঠ'): array
    {
        $anchor = $topic === null ? ContentAnchor::Concept : ContentAnchor::Topic;
        $content = contentFor($world['curriculum'], $world['author'], $anchor, $kind);
        $version = contentVersionFor($content, $world['curriculumVersion'], $world['author'], $topic, ['status' => ContentVersionStatus::Published, ...$state], $world['reviewer']);
        DB::table('content_version_translations')->where('content_version_id', $version->id)->update(['title' => $title]);

        foreach ($concepts as $concept) {
            contentConceptFor($version, $concept);
        }

        p4Paragraph($version, 'primary', 1, 'অন্য পাঠের ব্যাখ্যা');

        return ['content' => $content, 'version' => $version];
    }

    /**
     * A completed run of the world's student (raw insert) that ended at the
     * given instant (now by default), for status and reward reads.
     *
     * @param  array<string, mixed>  $world
     * @param  array<string, mixed>  $state
     */
    function p4CompletedRun(array $world, array $state = [], ?DateTimeInterface $at = null): LearningRun
    {
        $at = CarbonImmutable::instance($at ?? now());
        $local = $at->setTimezone('Asia/Dhaka')->toDateString();

        return learningRunFor($world, [
            'status' => 'completed', 'outcome' => 'passed', 'round_number' => 1, 'start_key' => learningKey(),
            'started_at' => learningStamp($at), 'last_activity_at' => learningStamp($at), 'ended_at' => learningStamp($at),
            'started_on' => $local, 'ended_on' => $local, 'created_at' => learningStamp($at), 'updated_at' => learningStamp($at),
            ...$state,
        ]);
    }

    /**
     * The same student transferred to a new institute B: the enrolment at
     * the world's institute is completed, and the student is an active
     * student member of B with an active enrolment in Class 3 Mathematics
     * there; `learning` is enabled at B. The curriculum and its lesson stay.
     *
     * @param  array<string, mixed>  $world
     * @return array<string, mixed> the world at B
     */
    function p4Transfer(array $world, string $adminPhone = '01833333333', string $eiin = '012347'): array
    {
        $world['enrollment']->forceFill(['status' => EnrollmentStatus::Completed, 'ended_at' => now()])->save();
        [$institute, $admin] = readyInstitute($adminPhone, $eiin);
        $membership = memberOf($world['student'], $institute, RoleKey::Student);
        $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
        $class = sessionClassFor($session, $admin);
        $section = sectionFor($class, $admin);
        $classSubject = classSubjectFor($class, $admin, 'mathematics');
        $enrollment = enrollmentFor($section, $membership, $admin, ['status' => EnrollmentStatus::Active]);
        p4EnableLearning($institute, $admin);

        return [...$world, 'institute' => $institute, 'admin' => $admin, 'session' => $session, 'class' => $class, 'section' => $section,
            'classSubject' => $classSubject, 'enrollment' => $enrollment];
    }

    function p4Home(TestCase $test, array $world): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->getJson(p4Path($world));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    function p4Subject(TestCase $test, array $world, ?string $classSubjectId = null, array $query = []): TestResponse
    {
        p4AsStudent($test, $world);
        $suffix = $query === [] ? '' : '?'.http_build_query($query);

        return $test->getJson(p4Path($world, '/class-subjects/'.($classSubjectId ?? $world['classSubject']->id).$suffix));
    }

    function p4Progress(TestCase $test, array $world): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->getJson(p4Path($world, '/progress'));
    }

    function p4Rewards(TestCase $test, array $world): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->getJson(p4Path($world, '/rewards'));
    }

    function p4Media(TestCase $test, array $world, string $runId, string $mediaId): TestResponse
    {
        p4AsStudent($test, $world);

        return $test->get(p4Path($world, "/runs/{$runId}/media/{$mediaId}"));
    }

    function p4GuardianCard(TestCase $test, User $guardian, User $student): TestResponse
    {
        actAs($test, $guardian);

        return $test->getJson('/api/v1/guardian/children/'.$student->id.'/learning');
    }
}
