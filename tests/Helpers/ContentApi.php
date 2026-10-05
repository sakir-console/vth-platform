<?php

/*
| Helpers for the lesson authoring and review API tests (Phase 3, spec §5.2,
| §5.5, §6.2 routes 16–28): a published curriculum outline to pin to, a
| complete lesson document, and API flows that create, save, submit and
| publish lessons. All text is synthetic.
*/

require_once __DIR__.'/Content.php';

use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Testing\TestResponse;

if (! function_exists('lessonOutline')) {
    /**
     * The Class 3 Mathematics curriculum with a published outline
     * (publishedOutline(): two topics, an exercise on page 5 of the first
     * topic, two taught concepts and a foundation concept).
     *
     * @return array{curriculum: Curriculum, version: CurriculumVersion, chapter: mixed, topics: list<CurriculumTopic>, exercise: mixed, concepts: array<string, mixed>}
     */
    function lessonOutline(User $author, User $reviewer, string $subject = 'mathematics'): array
    {
        $curriculum = Curriculum::query()->where('academic_level_id', academicLevelId())->where('subject_id', subjectId($subject))->first()
            ?? curriculumFor($author, $subject);

        return ['curriculum' => $curriculum, ...publishedOutline($curriculum, $author, $reviewer, 'test_'.$subject)];
    }

    /**
     * Publishes a new curriculum version copied from the current one (new
     * ids, same lineage), leaving out the given topic lineages and concepts.
     *
     * @param  list<string>  $skipTopicLineages
     * @param  list<string>  $skipConceptIds
     * @return array{version: CurriculumVersion, topics: array<string, CurriculumTopic>}
     */
    function republishOutline(Curriculum $curriculum, User $author, User $reviewer, array $skipTopicLineages = [], array $skipConceptIds = []): array
    {
        $current = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)->where('status', CurriculumVersionStatus::Published)->firstOrFail();
        $next = curriculumVersionFor($curriculum, $author, ['page_count' => $current->page_count]);
        $topics = copyOutline($current, $next, $skipTopicLineages, $skipConceptIds);

        return ['version' => publishInPlaceOf($next, $current, $reviewer), 'topics' => $topics];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    function createLessonVia(TestCase $test, User $author, array $outline, array $overrides = []): TestResponse
    {
        actAs($test, $author);

        return $test->postJson('/api/v1/admin/contents', [
            'curriculum_id' => $outline['curriculum']->id,
            'kind' => 'lesson',
            'anchor' => 'topic',
            'curriculum_topic_id' => $outline['topics'][0]->id,
            'curriculum_exercise_id' => null,
            'learning_concept_ids' => [$outline['concepts']['first']->id],
            'title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null],
            ...$overrides,
        ]);
    }

    /**
     * A new topic lesson through the API.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed> the ContentVersionDetail of the draft
     */
    function lessonDraftVia(TestCase $test, User $author, array $outline, array $overrides = []): array
    {
        return createLessonVia($test, $author, $outline, $overrides)->assertCreated()->json('data');
    }

    /**
     * A block input in the API form.
     *
     * @param  array<string, mixed>|null  $bn
     * @param  array<string, mixed>|null  $en
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    function blockInput(string $type, ?array $bn, ?array $en = null, array $settings = [], ?string $image = null, ?string $id = null): array
    {
        return ['id' => $id, 'type' => $type, 'settings' => (object) $settings, 'image_media_id' => $image, 'translations' => ['bn' => $bn, 'en' => $en]];
    }

    /**
     * A complete lesson document for a draft: a heading and a paragraph in
     * the primary variant, the draft's topic and concepts.
     *
     * @param  array<string, mixed>  $detail  the ContentVersionDetail of the draft
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function lessonDocument(array $detail, array $overrides = []): array
    {
        return [
            'version' => $detail['version'],
            'title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null],
            'summary' => ['bn' => null, 'en' => null],
            'curriculum_topic_id' => $detail['topic']['id'] ?? null,
            'curriculum_exercise_id' => $detail['exercise']['id'] ?? null,
            'learning_concept_ids' => array_column($detail['concepts'], 'learning_concept_id'),
            'page_start' => null,
            'page_end' => null,
            'estimated_minutes' => null,
            'variants' => [
                'primary' => [
                    blockInput('heading', ['text' => 'গুণ কী']),
                    blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে ', 'strong' => false], ['text' => 'বারবার যোগ', 'strong' => true]]]),
                ],
                'simpler_words' => [],
                'drawing' => [],
                'real_life' => [],
                'small_steps' => [],
            ],
            ...$overrides,
        ];
    }

    /**
     * The ContentDocumentInput that re-saves a ContentVersionDetail
     * unchanged (every block keeps its id).
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    function lessonDocumentFrom(array $detail): array
    {
        $variants = [];

        foreach ($detail['variants'] as $variant => $blocks) {
            $variants[$variant] = array_map(fn (array $block): array => [
                'id' => $block['id'], 'type' => $block['type'], 'settings' => (object) $block['settings'],
                'image_media_id' => $block['image_media_id'], 'translations' => $block['translations'],
            ], $blocks);
        }

        return [
            'version' => $detail['version'],
            'title' => $detail['title'],
            'summary' => $detail['summary'],
            'curriculum_topic_id' => $detail['topic']['id'] ?? null,
            'curriculum_exercise_id' => $detail['exercise']['id'] ?? null,
            'learning_concept_ids' => array_column($detail['concepts'], 'learning_concept_id'),
            'page_start' => $detail['page_start'],
            'page_end' => $detail['page_end'],
            'estimated_minutes' => $detail['estimated_minutes'],
            'variants' => $variants,
        ];
    }

    function lessonPath(string $id, string $action = ''): string
    {
        return "/api/v1/admin/content-versions/{$id}".($action === '' ? '' : "/{$action}");
    }

    /**
     * @param  array<string, mixed>  $document
     */
    function saveLessonVia(TestCase $test, string $versionId, array $document): TestResponse
    {
        return $test->putJson(lessonPath($versionId, 'document'), $document);
    }

    /**
     * A lesson saved with a complete document and submitted by the author.
     *
     * @param  array<string, mixed>|null  $document
     * @return array<string, mixed> the ContentVersionDetail in review
     */
    function lessonInReviewVia(TestCase $test, User $author, array $outline, ?array $document = null, array $create = []): array
    {
        $draft = lessonDraftVia($test, $author, $outline, $create);
        $saved = saveLessonVia($test, $draft['id'], $document === null ? lessonDocument($draft) : [...$document, 'version' => $draft['version']])->assertOk()->json('data');

        return $test->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    }

    /**
     * A lesson published through the API: saved and submitted by the
     * author, published by the reviewer.
     *
     * @param  array<string, mixed>|null  $document
     * @return array<string, mixed> the published ContentVersionDetail
     */
    function publishedLessonVia(TestCase $test, User $author, User $reviewer, array $outline, ?array $document = null, array $create = []): array
    {
        $inReview = lessonInReviewVia($test, $author, $outline, $document, $create);
        actAs($test, $reviewer);

        return $test->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->json('data');
    }

    /**
     * @return list<string>
     */
    function lessonProblemCodes(array $body): array
    {
        return array_values(array_unique(array_column($body['problems'], 'code')));
    }
}

if (! function_exists('checkQuestionInput')) {
    /**
     * A CheckQuestionInput (Phase 4, spec §5.1). Without overrides: a
     * complete Bangla `choice` question of the given concept with two
     * options, the first one correct.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function checkQuestionInput(?string $conceptId, array $overrides = []): array
    {
        return [
            'id' => null,
            'type' => 'choice',
            'learning_concept_id' => $conceptId,
            'number_answer' => null,
            'translations' => ['bn' => ['prompt' => '৩ × ৪ কত?', 'explanation' => 'চারটি করে তিন সারি হলে বারো।', 'hint' => null], 'en' => null],
            'options' => [
                checkOptionInput(true, '১২'),
                checkOptionInput(false, '৭', 'এখানে যোগ নয়, গুণ করতে হবে।'),
            ],
            'items' => [],
            ...$overrides,
        ];
    }

    /**
     * One complete Bangla question of each of the five types, in the order
     * choice, number (answer in Bengali digits), match, order, blank.
     *
     * @return list<array<string, mixed>>
     */
    function fiveCheckQuestions(?string $conceptId): array
    {
        $texts = fn (string $prompt, ?string $hint): array => ['bn' => ['prompt' => $prompt, 'explanation' => 'চারটি করে তিন সারি হলে বারো।', 'hint' => $hint], 'en' => null];

        return [
            checkQuestionInput($conceptId),
            checkQuestionInput($conceptId, ['type' => 'number', 'number_answer' => '১২', 'translations' => $texts('৩ × ৪ = ?', 'চারটি করে তিনবার গুনে দেখো।'), 'options' => []]),
            checkQuestionInput($conceptId, ['type' => 'match', 'translations' => $texts('মিল করো', 'প্রতিটি গুণ আলাদা করে করো।'), 'options' => [], 'items' => [
                checkItemInput('৩ × ২', '৬'), checkItemInput('৩ × ৩', '৯', 'তিনটি করে তিনবার।'), checkItemInput('৩ × ৪', '১২'),
            ]]),
            checkQuestionInput($conceptId, ['type' => 'order', 'translations' => $texts('ছোট থেকে বড় সাজাও', 'সবচেয়ে ছোট সংখ্যা আগে।'), 'options' => [], 'items' => [
                checkItemInput('৩'), checkItemInput('৬'), checkItemInput('৯'),
            ]]),
            checkQuestionInput($conceptId, ['type' => 'blank', 'translations' => $texts('৩ × ৪ = ___', null), 'options' => [
                checkOptionInput(true, '১২'), checkOptionInput(false, '৭', 'এখানে যোগ নয়, গুণ করতে হবে।'),
            ]]),
        ];
    }

    /**
     * A CheckOptionInput with Bangla text (and English when given).
     *
     * @return array<string, mixed>
     */
    function checkOptionInput(bool $correct, ?string $text, ?string $feedback = null, ?string $id = null, ?array $en = null): array
    {
        return [
            'id' => $id,
            'is_correct' => $correct,
            'translations' => ['bn' => $text === null && $feedback === null ? null : ['text' => $text, 'feedback' => $feedback], 'en' => $en],
        ];
    }

    /**
     * A CheckItemInput: an order item, or a match pair when `$match` is given.
     *
     * @return array<string, mixed>
     */
    function checkItemInput(?string $text, ?string $match = null, ?string $feedback = null, ?string $id = null, ?array $en = null): array
    {
        return [
            'id' => $id,
            'translations' => ['bn' => ['text' => $text, 'match_text' => $match, 'feedback' => $feedback], 'en' => $en],
        ];
    }

    /**
     * A SlideInput (Phase 4, spec §5.1): a Bangla picture slide by default,
     * a Lottie slide (still frame `last`) when `$type` is `lottie`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function slideInput(string $visualId, string $type = 'image', array $overrides = []): array
    {
        return [
            'id' => null,
            'type' => $type,
            'hold_seconds' => 8,
            'loop' => false,
            'still_frame' => $type === 'lottie' ? 'last' : null,
            'translations' => [
                'bn' => ['visual_media_id' => $visualId, 'alt' => 'তিনটি সারিতে চারটি করে আম', 'caption' => null, 'transcript' => null, 'audio_media_id' => null],
                'en' => null,
            ],
            ...$overrides,
        ];
    }

    /**
     * All five variant keys of a `slides` input.
     *
     * @param  array<string, list<array<string, mixed>>>  $variants
     * @return array<string, list<array<string, mixed>>>
     */
    function slidesInput(array $variants = []): array
    {
        return [...['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []], ...$variants];
    }

    /**
     * The CheckQuestionInput list that re-saves a detail's questions
     * unchanged (every question, option and item keeps its id).
     *
     * @param  array<string, mixed>  $detail  a ContentVersionDetail
     * @return list<array<string, mixed>>
     */
    function checkQuestionsFrom(array $detail): array
    {
        return array_map(fn (array $question): array => [
            'id' => $question['id'],
            'type' => $question['type'],
            'learning_concept_id' => $question['learning_concept_id'],
            'number_answer' => $question['number_answer'],
            'translations' => $question['translations'],
            'options' => array_map(fn (array $option): array => [
                'id' => $option['id'], 'is_correct' => $option['is_correct'], 'translations' => $option['translations'],
                'learning_misconception_id' => $option['learning_misconception_id'] ?? null,
            ], $question['options']),
            'items' => array_map(fn (array $item): array => ['id' => $item['id'], 'translations' => $item['translations']], $question['items']),
            'wrong_numbers' => $question['wrong_numbers'] ?? [],
        ], $detail['check_questions']);
    }

    /**
     * Phase 5 (spec §5.2): a new content of the given kind (`practice` or
     * `question_set`) through the API, anchored to the first topic.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed> the ContentVersionDetail of the draft
     */
    function kindDraftVia(TestCase $test, User $author, array $outline, string $kind, array $overrides = []): array
    {
        return lessonDraftVia($test, $author, $outline, ['kind' => $kind, 'title' => ['bn' => 'পরীক্ষামূলক '.$kind, 'en' => null], ...$overrides]);
    }

    /**
     * A choice CheckQuestionInput whose wrong option is linked to a
     * misconception (Phase 5).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function linkedChoiceInput(?string $conceptId, ?string $misconceptionId, array $overrides = []): array
    {
        return checkQuestionInput($conceptId, [
            'options' => [
                checkOptionInput(true, '১২'),
                [...checkOptionInput(false, '৭', 'এখানে যোগ নয়, গুণ করতে হবে।'), 'learning_misconception_id' => $misconceptionId],
            ],
            ...$overrides,
        ]);
    }

    /**
     * A number CheckQuestionInput (answer 12) with wrong numbers, each
     * `[value, misconception id]` (Phase 5).
     *
     * @param  list<array{0: int|string, 1: string}>  $wrongNumbers
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function numberQuestionInput(?string $conceptId, array $wrongNumbers = [], array $overrides = []): array
    {
        return checkQuestionInput($conceptId, [
            'type' => 'number',
            'number_answer' => '১২',
            'translations' => ['bn' => ['prompt' => '৩ × ৪ = ?', 'explanation' => 'চারটি করে তিন সারি হলে বারো।', 'hint' => 'চারটি করে তিনবার গুনে দেখো।'], 'en' => null],
            'options' => [],
            'wrong_numbers' => array_map(fn (array $wrong): array => ['value' => $wrong[0], 'learning_misconception_id' => $wrong[1]], $wrongNumbers),
            ...$overrides,
        ]);
    }

    /**
     * A complete practice-set document (Phase 5): a primary explanation,
     * three minutes, the questions and the target.
     *
     * @param  array<string, mixed>  $detail  the ContentVersionDetail of the draft
     * @param  list<array<string, mixed>>  $questions
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function practiceDocument(array $detail, ?string $targetId, array $questions, array $overrides = []): array
    {
        return lessonDocument($detail, [
            'title' => ['bn' => 'পরীক্ষামূলক অনুশীলন', 'en' => null],
            'estimated_minutes' => 3,
            'check_questions' => $questions,
            'practice_target' => $targetId === null ? null : ['learning_misconception_id' => $targetId],
            ...$overrides,
        ]);
    }

    /**
     * A question-set document (Phase 5): no explanation, no minutes, the
     * questions.
     *
     * @param  array<string, mixed>  $detail
     * @param  list<array<string, mixed>>  $questions
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function questionSetDocument(array $detail, array $questions, array $overrides = []): array
    {
        return lessonDocument($detail, [
            'title' => ['bn' => 'পরীক্ষামূলক প্রশ্ন-সংকলন', 'en' => null],
            'variants' => ['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []],
            'check_questions' => $questions,
            ...$overrides,
        ]);
    }

    /**
     * The `slides` input that re-saves a detail's slides unchanged.
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, list<array<string, mixed>>>
     */
    function slidesFrom(array $detail): array
    {
        return array_map(fn (array $slides): array => array_map(fn (array $slide): array => [
            'id' => $slide['id'], 'type' => $slide['type'], 'hold_seconds' => $slide['hold_seconds'], 'loop' => $slide['loop'],
            'still_frame' => $slide['still_frame'], 'translations' => $slide['translations'],
        ], $slides), $detail['slides']);
    }
}
