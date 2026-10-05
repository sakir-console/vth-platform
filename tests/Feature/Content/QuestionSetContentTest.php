<?php

/*
| Question sets (Phase 5, spec §5.2, D-203): the content kind
| `question_set` holds 1–20 check questions with their links and no
| explanation, slides or minutes (422 codes); `question_set_empty` replaces
| the explanation problems; it is placed only under BANK_KINDS (never in
| the learner tree or the library), reviewed, hashed and published like a
| lesson.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentDocumentHash;
use App\Modules\Content\Support\LessonPlacement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    $this->m1 = p5MisconceptionFor($this->outline['version'], $this->outline['concepts']['first'], 'test_times_as_plus', $this->author)->learning_misconception_id;
    $this->first = $this->outline['concepts']['first']->id;
});

it('creates, saves, reviews and publishes a question set without an explanation', function () {
    $draft = kindDraftVia($this, $this->author, $this->outline, 'question_set');

    expect($draft['kind'])->toBe('question_set')
        ->and(lessonProblemCodes($draft))->toContain('question_set_empty')
        ->and(lessonProblemCodes($draft))->not->toContain('primary_variant_empty');

    $questions = [linkedChoiceInput($this->first, $this->m1), numberQuestionInput($this->first, [[7, $this->m1]])];
    $saved = saveLessonVia($this, $draft['id'], questionSetDocument($draft, $questions))->assertOk()->json('data');

    expect($saved['problems'])->toBe([])
        ->and($saved['estimated_minutes'])->toBeNull()
        ->and($saved['check_questions'])->toHaveCount(2)
        ->and($saved['check_questions'][0]['options'][1]['learning_misconception_id'])->toBe($this->m1);

    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');

    expect($submitted['document_sha256'])->toBe(ContentDocumentHash::forVersion(ContentVersion::query()->findOrFail($draft['id'])));

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($draft['id'], 'publish'), ['version' => $submitted['version']])->assertOk()->json('data');

    expect($published['status'])->toBe('published');

    // Placed for the bank only: never with the default (learner and library) kinds.
    $placement = app(LessonPlacement::class);
    $curriculumId = $this->outline['curriculum']->id;
    $versionId = $this->outline['version']->id;

    expect($placement->placedContentIds($curriculumId, $versionId))->not->toContain($draft['content_id'])
        ->and($placement->placedContentIds($curriculumId, $versionId, LessonPlacement::RUN_KINDS))->not->toContain($draft['content_id'])
        ->and($placement->placedContentIds($curriculumId, $versionId, LessonPlacement::BANK_KINDS))->toBe([$draft['content_id']]);

    actAs($this, $this->author);
    $this->getJson("/api/v1/admin/curricula/{$curriculumId}/coverage")->assertOk()->assertJsonMissing(['id' => $draft['content_id']]);
    $this->getJson('/api/v1/admin/contents?kind=question_set')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'question_set');
    $this->getJson('/api/v1/admin/contents?kind=lesson')->assertOk()->assertJsonCount(0, 'data');
});

it('refuses an explanation, slides and minutes on a question set', function (callable $change, string $path) {
    $draft = kindDraftVia($this, $this->author, $this->outline, 'question_set');
    $document = questionSetDocument($draft, [checkQuestionInput($this->first)]);
    $change($document);

    saveLessonVia($this, $draft['id'], $document)->assertStatus(422)->assertJsonValidationErrors([$path]);
})->with([
    'a primary block' => [fn (array &$d) => $d['variants']['primary'] = [blockInput('paragraph', ['spans' => [['text' => 'ব্যাখ্যা', 'strong' => false]]])], 'variants.primary'],
    'another variant' => [fn (array &$d) => $d['variants']['small_steps'] = [blockInput('heading', ['text' => 'ধাপ'])], 'variants.small_steps'],
    'a slide' => [fn (array &$d) => $d['slides'] = slidesInput(['primary' => [slideInput(newUlid())]]), 'slides.primary'],
    'minutes' => [fn (array &$d) => $d['estimated_minutes'] = 5, 'estimated_minutes'],
    'twenty-one questions' => [fn (array &$d) => $d['check_questions'] = array_fill(0, 21, checkQuestionInput(null)), 'check_questions'],
    'a practice target' => [fn (array &$d) => $d['practice_target'] = null, 'practice_target'],
]);

it('holds up to twenty questions, where a lesson holds eight', function () {
    $draft = kindDraftVia($this, $this->author, $this->outline, 'question_set');
    $saved = saveLessonVia($this, $draft['id'], questionSetDocument($draft, array_fill(0, 20, checkQuestionInput($this->first))))->assertOk()->json('data');

    expect($saved['check_questions'])->toHaveCount(20)
        ->and(array_column($saved['check_questions'], 'position'))->toBe(range(1, 20))
        ->and(lessonProblemCodes($saved))->not->toContain('checks_too_many')
        ->and(DB::table('content_check_questions')->where('content_version_id', $draft['id'])->count())->toBe(20);

    $lesson = lessonDraftVia($this, $this->author, $this->outline);
    saveLessonVia($this, $lesson['id'], lessonDocument($lesson, ['check_questions' => array_fill(0, 9, checkQuestionInput($this->first))]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['check_questions']);
});
