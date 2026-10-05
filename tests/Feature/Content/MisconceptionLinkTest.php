<?php

/*
| Wrong-answer links (Phase 5, spec §5.2, D-202): a wrong option of a choice
| or blank question and up to three wrong numbers of a number question
| link to a misconception declared in the curriculum version the content
| pins. Validation codes, submit problems, the detach-first save order
| (an option flipping from linked-wrong to correct, C9), re-pins that drop
| a misconception, absent `check_questions`, the copy by lineage, the staff
| and preview shapes, `available_misconceptions`, and the learner delivery
| that never carries a link.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Phase5.php';

use App\Modules\Content\Http\Resources\DeliveryPresenter;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\ContentSnapshot;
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
    $version = $this->outline['version'];
    // m1 under the first concept, m2 under the second (whose direct prerequisite is the first), m3 under the foundation.
    $this->m1 = p5MisconceptionFor($version, $concepts['first'], 'test_times_as_plus', $this->author)->learning_misconception_id;
    $this->m2 = p5MisconceptionFor($version, $concepts['second'], 'test_second_mistake', $this->author)->learning_misconception_id;
    $this->m3 = p5MisconceptionFor($version, $concepts['foundation'], 'test_counting_mistake', $this->author)->learning_misconception_id;
    $this->first = $concepts['first']->id;
    $this->second = $concepts['second']->id;
});

/**
 * A draft lesson declaring the first and second concepts, saved with the
 * given questions.
 *
 * @param  list<array<string, mixed>>  $questions
 * @return array<string, mixed> the saved ContentVersionDetail
 */
function p5LinkedLesson(object $test, array $questions, ?array $draft = null): array
{
    $draft ??= lessonDraftVia($test, $test->author, $test->outline, ['learning_concept_ids' => [$test->first, $test->second]]);

    return saveLessonVia($test, $draft['id'], lessonDocument($draft, ['check_questions' => $questions]))->assertOk()->json('data');
}

it('saves links on wrong options and wrong numbers against the pin and answers them to staff', function () {
    $saved = p5LinkedLesson($this, [
        linkedChoiceInput($this->first, $this->m1),
        numberQuestionInput($this->first, [['৯', $this->m1], [7, $this->m1]]),
    ]);
    [$choice, $number] = $saved['check_questions'];

    expect($choice['options'][0]['learning_misconception_id'])->toBeNull()
        ->and($choice['options'][1]['learning_misconception_id'])->toBe($this->m1)
        ->and($choice['wrong_numbers'])->toBe([])
        ->and($number['wrong_numbers'])->toBe([['value' => 7, 'learning_misconception_id' => $this->m1], ['value' => 9, 'learning_misconception_id' => $this->m1]])
        ->and($saved['practice_target'])->toBeNull()
        ->and(array_column($saved['available_misconceptions'], 'key'))->toBe(['test_times_as_plus', 'test_second_mistake', 'test_counting_mistake'])
        ->and($saved['available_misconceptions'][0])->toBe([
            'learning_misconception_id' => $this->m1, 'key' => 'test_times_as_plus',
            'title' => ['bn' => 'পরীক্ষামূলক ভুল ক', 'en' => null], 'learner_title' => ['bn' => 'পরীক্ষামূলক অনুশীলন ক', 'en' => null],
            'learning_concept_id' => $this->first, 'concept_key' => 'test_mathematics_first_idea',
        ])
        ->and(lessonProblemCodes($saved))->not->toContain('check_trap_equals_answer')
        ->and(lessonProblemCodes($saved))->not->toContain('check_misconception_concept');

    $rows = DB::table('content_check_misconception_links')->where('content_version_id', $saved['id'])->orderBy('number_value')->get();

    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('curriculum_version_id')->unique()->all())->toBe([$this->outline['version']->id])
        ->and($rows->firstWhere('content_check_option_id', $choice['options'][1]['id'])->option_correct)->toBe(0)
        ->and($rows->whereNotNull('number_value')->pluck('question_type')->unique()->values()->all())->toBe(['number']);

    // Re-saving the detail unchanged keeps every link.
    $again = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'check_questions' => checkQuestionsFrom($saved)])->assertOk()->json('data');

    expect($again['check_questions'])->toBe($saved['check_questions']);
});

it('refuses links at their paths', function (callable $questions, string $path, ?string $message) {
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['learning_concept_ids' => [$this->first, $this->second]]);
    $document = lessonDocument($draft, ['check_questions' => $questions($this)]);

    $response = saveLessonVia($this, $draft['id'], $document)->assertStatus(422)->assertJsonValidationErrors([$path]);

    if ($message !== null) {
        expect($response->json('errors')[$path][0])->toBe(__($message));
    }

    expect(DB::table('content_check_misconception_links')->count())->toBe(0);
})->with([
    'a link on the correct option' => [fn ($t) => [checkQuestionInput($t->first, ['options' => [
        [...checkOptionInput(true, '১২'), 'learning_misconception_id' => $t->m1], checkOptionInput(false, '৭', 'এখানে যোগ নয়।'),
    ]])], 'check_questions.0.options.0.learning_misconception_id', 'content.validation.misconception_on_correct'],
    'a misconception outside the catalogue' => [fn ($t) => [linkedChoiceInput($t->first, newUlid())], 'check_questions.0.options.1.learning_misconception_id', 'content.validation.misconception_unknown'],
    'a malformed misconception id' => [fn ($t) => [linkedChoiceInput($t->first, 'not-a-ulid')], 'check_questions.0.options.1.learning_misconception_id', null],
    'wrong numbers on a choice question' => [fn ($t) => [linkedChoiceInput($t->first, $t->m1, ['wrong_numbers' => [['value' => 7, 'learning_misconception_id' => $t->m1]]])], 'check_questions.0.wrong_numbers', null],
    'four wrong numbers' => [fn ($t) => [numberQuestionInput($t->first, [[1, $t->m1], [2, $t->m1], [3, $t->m1], [4, $t->m1]])], 'check_questions.0.wrong_numbers', null],
    'a malformed wrong number' => [fn ($t) => [numberQuestionInput($t->first, [['৭.৫', $t->m1]])], 'check_questions.0.wrong_numbers.0.value', 'content.validation.wrong_number_format'],
    'a wrong number out of range' => [fn ($t) => [numberQuestionInput($t->first, [[100000, $t->m1]])], 'check_questions.0.wrong_numbers.0.value', 'content.validation.wrong_number_format'],
    'a wrong number twice' => [fn ($t) => [numberQuestionInput($t->first, [['৭', $t->m1], [7, $t->m2]])], 'check_questions.0.wrong_numbers.1.value', 'content.validation.wrong_number_duplicate'],
    'a wrong number without a misconception' => [fn ($t) => [numberQuestionInput($t->first, [], ['wrong_numbers' => [['value' => 7]]])], 'check_questions.0.wrong_numbers.0.learning_misconception_id', null],
    'a wrong number of an unknown misconception' => [fn ($t) => [numberQuestionInput($t->first, [[7, newUlid()]])], 'check_questions.0.wrong_numbers.0.learning_misconception_id', 'content.validation.misconception_unknown'],
    'an unknown key in a wrong number' => [fn ($t) => [numberQuestionInput($t->first, [], ['wrong_numbers' => [['value' => 7, 'learning_misconception_id' => $t->m1, 'note' => 'x']]])], 'check_questions.0.wrong_numbers.0.note', null],
]);

it('refuses a practice target on a lesson', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);

    saveLessonVia($this, $draft['id'], lessonDocument($draft, ['practice_target' => ['learning_misconception_id' => $this->m1]]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['practice_target']);
});

it('reports a trap equal to the answer and a misconception of an unrelated concept', function () {
    $saved = p5LinkedLesson($this, [
        numberQuestionInput($this->first, [[12, $this->m1], [7, $this->m1]]),
        linkedChoiceInput($this->first, $this->m3),
        linkedChoiceInput($this->second, $this->m1),
        linkedChoiceInput($this->first, $this->m2),
    ]);
    [$trap, $foundation, $prerequisite, $dependent] = $saved['check_questions'];
    $problems = array_values(array_filter($saved['problems'], fn (array $p): bool => in_array($p['code'], ['check_trap_equals_answer', 'check_misconception_concept'], true)));

    // m1 on a question of the second concept is fine (the first is its direct prerequisite);
    // m2 on a question of the first concept is not (the second depends on it, not the reverse).
    expect($problems)->toBe([
        ['code' => 'check_trap_equals_answer', 'check_question_id' => $trap['id']],
        ['code' => 'check_misconception_concept', 'check_question_id' => $foundation['id'], 'learning_misconception_id' => $this->m3],
        ['code' => 'check_misconception_concept', 'check_question_id' => $dependent['id'], 'learning_misconception_id' => $this->m2],
    ])->and($prerequisite['options'][1]['learning_misconception_id'])->toBe($this->m1);

    $this->postJson(lessonPath($saved['id'], 'submit'), ['version' => $saved['version']])
        ->assertStatus(422)
        ->assertJsonPath('code', 'content_version.incomplete');
});

it('detaches links before option writes, so a linked wrong option can become the correct one in one save', function () {
    $saved = p5LinkedLesson($this, [linkedChoiceInput($this->first, $this->m1)]);
    $questions = checkQuestionsFrom($saved);
    [$first, $second] = $questions[0]['options'];
    // The linked wrong option becomes correct; the formerly correct one becomes the linked wrong one.
    $questions[0]['options'] = [
        [...$first, 'is_correct' => false, 'learning_misconception_id' => $this->m1, 'translations' => ['bn' => ['text' => '১২', 'feedback' => 'আবার গুনে দেখো।'], 'en' => null]],
        [...$second, 'is_correct' => true, 'learning_misconception_id' => null],
    ];

    $flipped = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($saved), 'check_questions' => $questions])->assertOk()->json('data');

    expect($flipped['check_questions'][0]['options'][0])->toMatchArray(['id' => $first['id'], 'is_correct' => false, 'learning_misconception_id' => $this->m1])
        ->and($flipped['check_questions'][0]['options'][1])->toMatchArray(['id' => $second['id'], 'is_correct' => true, 'learning_misconception_id' => null])
        ->and(DB::table('content_check_misconception_links')->pluck('content_check_option_id')->all())->toBe([$first['id']]);
});

it('keeps links when check_questions is absent and drops them with their question or option', function () {
    $saved = p5LinkedLesson($this, [linkedChoiceInput($this->first, $this->m1), numberQuestionInput($this->first, [[7, $this->m1]])]);

    $kept = saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect($kept['check_questions'])->toBe($saved['check_questions'])
        ->and(DB::table('content_check_misconception_links')->count())->toBe(2);

    $questions = checkQuestionsFrom($kept);
    $questions[0]['options'][1] = checkOptionInput(false, '৮', 'আবার গুনে দেখো।');
    $trimmed = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($kept), 'check_questions' => [$questions[0]]])->assertOk()->json('data');

    expect($trimmed['check_questions'])->toHaveCount(1)
        ->and($trimmed['check_questions'][0]['options'][1]['learning_misconception_id'])->toBeNull()
        ->and(DB::table('content_check_misconception_links')->count())->toBe(0);
});

it('offers the current catalogue to a draft pinned to an older edition and drops links the new pin lacks', function () {
    $saved = p5LinkedLesson($this, [linkedChoiceInput($this->first, $this->m1), linkedChoiceInput($this->second, $this->m2)]);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer)['version'];
    // The new edition keeps m1, drops m2 and declares m4.
    p5MisconceptionFor($next, $this->outline['concepts']['first'], 'test_times_as_plus', $this->author);
    $m4 = p5MisconceptionFor($next, $this->outline['concepts']['second'], 'test_new_mistake', $this->author)->learning_misconception_id;

    $draft = $this->getJson(lessonPath($saved['id']))->assertOk()->json('data');

    expect(array_column($draft['available_misconceptions'], 'learning_misconception_id'))->toBe([$this->m1, $m4])
        ->and($draft['curriculum_version']['is_current'])->toBeFalse()
        ->and($draft['check_questions'][1]['options'][1]['learning_misconception_id'])->toBe($this->m2);

    // Saving a link to the dropped misconception is refused against the new edition.
    saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($draft), 'check_questions' => checkQuestionsFrom($draft)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['check_questions.1.options.1.learning_misconception_id'])
        ->assertJsonPath('errors', fn (array $errors): bool => $errors['check_questions.1.options.1.learning_misconception_id'][0] === __('content.validation.misconception_unknown'));

    // A save without check_questions re-pins and drops the m2 link, keeping m1's.
    $repinned = saveLessonVia($this, $saved['id'], lessonDocumentFrom($draft))->assertOk()->json('data');

    expect($repinned['curriculum_version']['id'])->toBe($next->id)
        ->and($repinned['check_questions'][0]['options'][1]['learning_misconception_id'])->toBe($this->m1)
        ->and($repinned['check_questions'][1]['options'][1]['learning_misconception_id'])->toBeNull()
        ->and(DB::table('content_check_misconception_links')->pluck('curriculum_version_id')->all())->toBe([$next->id]);

    // A link to the new misconception is accepted.
    $questions = checkQuestionsFrom($repinned);
    $questions[1]['options'][1]['learning_misconception_id'] = $m4;
    $linked = saveLessonVia($this, $saved['id'], [...lessonDocumentFrom($repinned), 'check_questions' => $questions])->assertOk()->json('data');

    expect($linked['check_questions'][1]['options'][1]['learning_misconception_id'])->toBe($m4);
});

it('shows the pinned catalogue once submitted, reviews and copies links by lineage into a new version', function () {
    $detail = ['version' => 1, 'topic' => ['id' => $this->outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $this->first], ['learning_concept_id' => $this->second]]];
    $document = lessonDocument($detail, [
        'check_questions' => [linkedChoiceInput($this->first, $this->m1), numberQuestionInput($this->first, [[7, $this->m1]])],
    ]);
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, $document, ['learning_concept_ids' => [$this->first, $this->second]]);

    // A new edition exists now: a published version still lists its pinned catalogue.
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer)['version'];
    p5MisconceptionFor($next, $this->outline['concepts']['first'], 'test_times_as_plus', $this->author);

    expect($this->getJson(lessonPath($published['id']))->assertOk()->json('data.available_misconceptions.*.key'))
        ->toBe(['test_times_as_plus', 'test_second_mistake', 'test_counting_mistake']);

    actAs($this, $this->author);
    $copy = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertCreated()->json('data');
    $old = DB::table('content_check_questions')->where('content_version_id', $published['id'])->orderBy('position')->get();
    $new = DB::table('content_check_questions')->where('content_version_id', $copy['id'])->orderBy('position')->get();

    expect($copy['curriculum_version']['id'])->toBe($next->id)
        ->and($new->pluck('lineage_id')->all())->toBe($old->pluck('lineage_id')->all())
        ->and($copy['check_questions'][0]['options'][1]['learning_misconception_id'])->toBe($this->m1)
        ->and($copy['check_questions'][1]['wrong_numbers'])->toBe([['value' => 7, 'learning_misconception_id' => $this->m1]])
        ->and(DB::table('content_check_misconception_links')->where('content_version_id', $copy['id'])->pluck('content_check_question_id')->all())
        ->toEqualCanonicalizing($new->pluck('id')->all())
        ->and(DB::table('content_check_misconception_links')->where('content_version_id', $published['id'])->count())->toBe(2);
});

it('names the links in the preview and never in the learner delivery', function () {
    $saved = p5LinkedLesson($this, [linkedChoiceInput($this->first, $this->m1), numberQuestionInput($this->first, [[9, $this->m1], [7, $this->m1]])]);

    actAs($this, $this->reviewer);
    $preview = $this->getJson(lessonPath($saved['id'], 'preview'))->assertOk()->json('data');
    $ref = ['learning_misconception_id' => $this->m1, 'key' => 'test_times_as_plus', 'title' => 'পরীক্ষামূলক ভুল ক'];

    expect($preview['practice_target'])->toBeNull()
        ->and($preview['check_questions'][0]['options'][0]['misconception'])->toBeNull()
        ->and($preview['check_questions'][0]['options'][1]['misconception'])->toBe($ref)
        ->and($preview['check_questions'][0]['wrong_numbers'])->toBe([])
        ->and($preview['check_questions'][1]['wrong_numbers'])->toBe([['value' => 7, 'misconception' => $ref], ['value' => 9, 'misconception' => $ref]]);

    $version = ContentVersion::query()->findOrFail($saved['id']);
    $delivery = json_encode(DeliveryPresenter::lesson($version, 'bn', null, fn (): string => '', ContentSnapshot::load($version)), JSON_UNESCAPED_UNICODE);

    expect($delivery)->not->toContain('learning_misconception_id')
        ->and($delivery)->not->toContain('wrong_numbers')
        ->and($delivery)->not->toContain('practice_target')
        ->and($delivery)->not->toContain('পরীক্ষামূলক ভুল ক');
});
