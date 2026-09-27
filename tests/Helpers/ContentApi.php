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
