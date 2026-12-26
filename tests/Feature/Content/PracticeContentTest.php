<?php

/*
| Practice sets (Phase 5, spec §5.2, D-203): the content kind `practice`
| with one target misconception fixed for the content's life, a primary
| explanation only (the refresher rules with practice codes) and 3–8
| questions of the target's concept, at least two linked to the target.
| Problems, the fixed target (422 practice_target_fixed), a target dropped
| by a re-pin that loses it, and the copy of the target into new versions.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Phase5.php';
require_once __DIR__.'/../../Helpers/Scene.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentDocumentHash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    $concepts = $this->outline['concepts'];
    $this->m1 = p5MisconceptionFor($this->outline['version'], $concepts['first'], 'test_times_as_plus', $this->author)->learning_misconception_id;
    $this->m2 = p5MisconceptionFor($this->outline['version'], $concepts['first'], 'test_times_order', $this->author)->learning_misconception_id;
    $this->m3 = p5MisconceptionFor($this->outline['version'], $concepts['foundation'], 'test_counting_mistake', $this->author)->learning_misconception_id;
    $this->first = $concepts['first']->id;
});

/**
 * Three questions of the first concept, the first two linked to $target.
 *
 * @return list<array<string, mixed>>
 */
function p5PracticeQuestions(object $test, string $target): array
{
    return [
        linkedChoiceInput($test->first, $target),
        numberQuestionInput($test->first, [[7, $target]]),
        checkQuestionInput($test->first),
    ];
}

/**
 * @return array<string, mixed> the ContentVersionDetail of a new practice draft of the first concept
 */
function p5PracticeDraft(object $test): array
{
    return kindDraftVia($test, $test->author, $test->outline, 'practice');
}

it('saves a practice set with its target and publishes it under four eyes', function () {
    $draft = p5PracticeDraft($this);

    expect($draft['kind'])->toBe('practice')
        ->and($draft['practice_target'])->toBeNull()
        ->and(lessonProblemCodes($draft))->toContain('practice_target_missing');

    $saved = saveLessonVia($this, $draft['id'], practiceDocument($draft, $this->m1, p5PracticeQuestions($this, $this->m1)))->assertOk()->json('data');

    expect($saved['practice_target'])->toBe(['learning_misconception_id' => $this->m1])
        ->and($saved['problems'])->toBe([])
        ->and(DB::table('content_practice_targets')->where('content_version_id', $draft['id'])->first())->toMatchObject([
            'content_id' => $draft['content_id'], 'content_kind' => 'practice', 'curriculum_version_id' => $this->outline['version']->id,
            'learning_misconception_id' => $this->m1, 'learning_concept_id' => $this->first,
        ]);

    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    $version = ContentVersion::query()->findOrFail($draft['id']);

    expect($submitted['document_sha256'])->toBe(ContentDocumentHash::forVersion($version));

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($draft['id'], 'publish'), ['version' => $submitted['version']])->assertOk()->json('data');
    $preview = $this->getJson(lessonPath($draft['id'], 'preview'))->assertOk()->json('data');

    expect($published['status'])->toBe('published')
        ->and($published['practice_target'])->toBe(['learning_misconception_id' => $this->m1])
        ->and($preview['practice_target'])->toBe([
            'learning_misconception_id' => $this->m1, 'key' => 'test_times_as_plus', 'title' => 'পরীক্ষামূলক ভুল ক', 'learner_title' => 'পরীক্ষামূলক অনুশীলন ক',
        ]);
});

it('reports every practice problem', function (callable $document, array $codes, array $absent) {
    $draft = p5PracticeDraft($this);
    $saved = saveLessonVia($this, $draft['id'], $document($this, $draft))->assertOk()->json('data');

    foreach ($codes as $code) {
        expect(lessonProblemCodes($saved))->toContain($code);
    }

    foreach ($absent as $code) {
        expect(lessonProblemCodes($saved))->not->toContain($code);
    }
})->with([
    'no target' => [fn ($t, $d) => practiceDocument($d, null, p5PracticeQuestions($t, $t->m1)), ['practice_target_missing'], ['practice_links_too_few', 'practice_concept_mismatch']],
    'two questions' => [fn ($t, $d) => practiceDocument($d, $t->m1, array_slice(p5PracticeQuestions($t, $t->m1), 0, 2)), ['practice_question_count'], ['practice_links_too_few']],
    'one linked question' => [fn ($t, $d) => practiceDocument($d, $t->m1, [linkedChoiceInput($t->first, $t->m1), numberQuestionInput($t->first, [[7, $t->m2]]), checkQuestionInput($t->first)]), ['practice_links_too_few'], ['practice_target_missing']],
    'a question of another concept' => [fn ($t, $d) => practiceDocument($d, $t->m1, [...p5PracticeQuestions($t, $t->m1), checkQuestionInput($t->outline['concepts']['second']->id)], ['learning_concept_ids' => [$t->first, $t->outline['concepts']['second']->id]]), ['practice_concept_mismatch'], []],
    'another variant' => [fn ($t, $d) => practiceDocument($d, $t->m1, p5PracticeQuestions($t, $t->m1), ['variants' => [
        'primary' => [blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]])],
        'simpler_words' => [blockInput('paragraph', ['spans' => [['text' => 'সহজ কথায়', 'strong' => false]]])],
        'drawing' => [], 'real_life' => [], 'small_steps' => [],
    ]]), ['practice_variants_not_allowed'], ['variant_requirement_unmet']],
    'thirteen blocks' => [fn ($t, $d) => practiceDocument($d, $t->m1, p5PracticeQuestions($t, $t->m1), ['variants' => [
        'primary' => array_fill(0, 13, blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]])),
        'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => [],
    ]]), ['practice_too_long'], []],
    'no minutes' => [fn ($t, $d) => practiceDocument($d, $t->m1, p5PracticeQuestions($t, $t->m1), ['estimated_minutes' => null]), ['practice_minutes_required'], []],
    'six minutes' => [fn ($t, $d) => practiceDocument($d, $t->m1, p5PracticeQuestions($t, $t->m1), ['estimated_minutes' => 6]), ['practice_minutes_required'], []],
    'an empty explanation' => [fn ($t, $d) => practiceDocument($d, $t->m1, p5PracticeQuestions($t, $t->m1), ['variants' => [
        'primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => [],
    ]]), ['primary_variant_empty'], ['question_set_empty']],
]);

it('drops a target whose concept the version does not declare and refuses one outside the catalogue', function () {
    $draft = p5PracticeDraft($this);

    // m3 is catalogued under the foundation concept, which this practice set does not declare.
    $saved = saveLessonVia($this, $draft['id'], practiceDocument($draft, $this->m3, p5PracticeQuestions($this, $this->m1)))->assertOk()->json('data');

    expect($saved['practice_target'])->toBeNull()
        ->and(lessonProblemCodes($saved))->toContain('practice_target_missing');

    saveLessonVia($this, $draft['id'], practiceDocument($saved, newUlid(), p5PracticeQuestions($this, $this->m1)))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['practice_target.learning_misconception_id']);

    saveLessonVia($this, $draft['id'], practiceDocument($saved, $this->m1, p5PracticeQuestions($this, $this->m1), ['practice_target' => ['learning_misconception_id' => $this->m1, 'key' => 'x']]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['practice_target.key']);
});

it('keeps the target when the key is absent and fixes it across published versions', function () {
    $draft = p5PracticeDraft($this);
    $saved = saveLessonVia($this, $draft['id'], practiceDocument($draft, $this->m1, p5PracticeQuestions($this, $this->m1)))->assertOk()->json('data');
    $kept = saveLessonVia($this, $draft['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect($kept['practice_target'])->toBe(['learning_misconception_id' => $this->m1]);

    // The target may change freely while no version has been published.
    $changed = saveLessonVia($this, $draft['id'], [...lessonDocumentFrom($kept), 'practice_target' => ['learning_misconception_id' => $this->m2]])->assertOk()->json('data');
    $back = saveLessonVia($this, $draft['id'], [...lessonDocumentFrom($changed), 'practice_target' => ['learning_misconception_id' => $this->m1]])->assertOk()->json('data');
    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $back['version']])->assertOk()->json('data');
    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($draft['id'], 'publish'), ['version' => $submitted['version']])->assertOk();

    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$draft['content_id']}/versions", [])->assertCreated()->json('data');

    expect($next['practice_target'])->toBe(['learning_misconception_id' => $this->m1])
        ->and($next['check_questions'][0]['options'][1]['learning_misconception_id'])->toBe($this->m1)
        ->and(DB::table('content_practice_targets')->where('content_version_id', $next['id'])->value('curriculum_version_id'))->toBe($this->outline['version']->id);

    foreach ([['learning_misconception_id' => $this->m2], null] as $other) {
        saveLessonVia($this, $next['id'], [...lessonDocumentFrom($next), 'practice_target' => $other])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['practice_target'])
            ->assertJsonPath('errors.practice_target.0', __('content.validation.practice_target_fixed'));
    }

    saveLessonVia($this, $next['id'], [...lessonDocumentFrom($next), 'practice_target' => ['learning_misconception_id' => $this->m1]])->assertOk();
});

it('drops the target on a re-pin that loses the misconception', function () {
    $draft = p5PracticeDraft($this);
    $saved = saveLessonVia($this, $draft['id'], practiceDocument($draft, $this->m1, p5PracticeQuestions($this, $this->m1)))->assertOk()->json('data');

    // A new edition catalogues only m2.
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer)['version'];
    p5MisconceptionFor($next, $this->outline['concepts']['first'], 'test_times_order', $this->author);

    $repinned = saveLessonVia($this, $draft['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect($repinned['curriculum_version']['id'])->toBe($next->id)
        ->and($repinned['practice_target'])->toBeNull()
        ->and($repinned['available_misconceptions'])->toHaveCount(1)
        ->and(lessonProblemCodes($repinned))->toContain('practice_target_missing')
        ->and(DB::table('content_practice_targets')->count())->toBe(0);
});

it('counts the slides of a scene against the length of a practice set, as the same deck of pictures would', function () {
    $draft = p5PracticeDraft($this);
    $picture = mediaAssetFor($this->author, MediaKind::Image);
    $empty = ['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []];
    $document = fn (array $detail, int $slides): array => [
        ...practiceDocument($detail, $this->m1, p5PracticeQuestions($this, $this->m1), ['variants' => $empty]),
        'slides' => slidesInput(['primary' => [sceneSlideInput(sceneOfSlides($picture->id, $slides))]]),
    ];

    // A practice set has at most 12 slides: 12 as one scene is fine, 13 are too long although the scene is one row.
    $twelve = saveLessonVia($this, $draft['id'], $document($draft, 12))->assertOk()->json('data');

    expect(lessonProblemCodes($twelve))->not->toContain('practice_too_long');

    $thirteen = saveLessonVia($this, $draft['id'], $document($twelve, 13))->assertOk()->json('data');

    expect(lessonProblemCodes($thirteen))->toContain('practice_too_long');
});
