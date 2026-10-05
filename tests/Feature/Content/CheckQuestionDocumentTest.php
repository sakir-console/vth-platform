<?php

/*
| Check questions and mini-games in the whole-document save (Phase 4, spec
| §5.1, §5.4, D-150–D-152, D-174, D-191): the diff by id for questions,
| options and items with server-issued lineages, a correctness swap
| without a unique clash, `check_questions` absent = unchanged and [] =
| none, every 422 path of the rules, the structural pre-check, concept
| links across a re-pin, the copy into a new version and the audit count.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Models\ContentVersion;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    $this->concept = $this->outline['concepts']['first']->id;
    actAs($this, $this->author);
    $this->draft = lessonDraftVia($this, $this->author, $this->outline);
});

/**
 * Saves the draft's document with the given questions and answers the response.
 *
 * @param  list<array<string, mixed>>|null  $questions  null leaves the key out
 * @param  array<string, mixed>  $overrides
 */
function p4SaveQuestions(mixed $test, array $detail, ?array $questions, array $overrides = []): TestResponse
{
    $document = lessonDocument($detail, $overrides);

    if ($questions !== null) {
        $document['check_questions'] = $questions;
    }

    return saveLessonVia($test, $detail['id'], $document);
}

it('saves the five question types with server-issued lineages and answers them in the detail', function () {
    $saved = p4SaveQuestions($this, $this->draft, fiveCheckQuestions($this->concept))->assertOk()->json('data');
    $questions = $saved['check_questions'];

    expect(array_column($questions, 'type'))->toBe(['choice', 'number', 'match', 'order', 'blank'])
        ->and(array_column($questions, 'position'))->toBe([1, 2, 3, 4, 5])
        ->and(array_unique(array_column($questions, 'learning_concept_id')))->toBe([$this->concept])
        ->and($questions[1]['number_answer'])->toBe(12)
        ->and($questions[0])->toHaveKeys(['id', 'lineage_id', 'position', 'type', 'learning_concept_id', 'number_answer', 'translations', 'options', 'items'])
        // Phase 5 (spec §8.4) adds `wrong_numbers` and the option's `learning_misconception_id`.
        ->and(array_keys($questions[0]))->toBe(['id', 'lineage_id', 'position', 'type', 'learning_concept_id', 'number_answer', 'translations', 'options', 'items', 'wrong_numbers'])
        ->and($questions[0]['translations'])->toBe(['bn' => ['prompt' => '৩ × ৪ কত?', 'explanation' => 'চারটি করে তিন সারি হলে বারো।', 'hint' => null], 'en' => null])
        ->and($questions[0]['options'][0])->toMatchArray(['position' => 1, 'is_correct' => true, 'translations' => ['bn' => ['text' => '১২', 'feedback' => null], 'en' => null]])
        ->and(array_keys($questions[0]['options'][0]))->toBe(['id', 'lineage_id', 'position', 'is_correct', 'translations', 'learning_misconception_id'])
        ->and($questions[2]['items'][1])->toMatchArray(['position' => 2, 'translations' => ['bn' => ['text' => '৩ × ৩', 'match_text' => '৯', 'feedback' => 'তিনটি করে তিনবার।'], 'en' => null]])
        ->and(array_keys($questions[2]['items'][0]))->toBe(['id', 'lineage_id', 'position', 'translations'])
        ->and(array_column(array_column(array_column($questions[3]['items'], 'translations'), 'bn'), 'text'))->toBe(['৩', '৬', '৯'])
        ->and($questions[4]['options'])->toHaveCount(2)
        ->and(DB::table('content_check_questions')->where('content_version_id', $this->draft['id'])->count())->toBe(5)
        ->and(DB::table('content_check_question_concepts')->where('content_version_id', $this->draft['id'])->count())->toBe(5)
        ->and(DB::table('content_check_options')->whereIn('content_check_question_id', [$questions[4]['id']])->pluck('question_type')->unique()->all())->toBe(['blank'])
        ->and(DB::table('content_check_items')->where('content_check_question_id', $questions[2]['id'])->pluck('question_type')->unique()->all())->toBe(['match'])
        ->and(lessonProblemCodes($saved))->not->toContain('check_answer_missing');

    foreach ($questions as $question) {
        expect($question['lineage_id'])->not->toBe($question['id'])->toMatch('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/');
    }

    // A GET answers the same questions.
    $this->getJson(lessonPath($this->draft['id']))->assertOk()->assertJsonPath('data.check_questions', $questions);
});

it('applies questions, options and items as a diff by id, keeping lineages', function () {
    $saved = p4SaveQuestions($this, $this->draft, fiveCheckQuestions($this->concept))->assertOk()->json('data');
    [$choice, $number, $match, $order] = $saved['check_questions'];
    $input = checkQuestionsFrom($saved);

    // Drop the number question and the blank question, reorder, edit texts.
    $choiceInput = $input[0];
    $choiceInput['options'][] = checkOptionInput(false, '১৫', 'গুনে দেখো।');
    $choiceInput['options'][0]['translations']['bn']['text'] = '১২টি';
    $matchInput = $input[2];
    array_pop($matchInput['items']);
    $matchInput['items'][] = checkItemInput('৩ × ৫', '১৫');
    $orderInput = $input[3];
    $orderInput['items'] = array_reverse($orderInput['items']);
    $removedOptions = DB::table('content_check_options')->where('content_check_question_id', $saved['check_questions'][4]['id'])->pluck('id')->all();

    $again = p4SaveQuestions($this, $saved, [$orderInput, $choiceInput, $matchInput])->assertOk()->json('data');
    $questions = $again['check_questions'];

    expect(array_column($questions, 'id'))->toBe([$order['id'], $choice['id'], $match['id']])
        ->and(array_column($questions, 'lineage_id'))->toBe([$order['lineage_id'], $choice['lineage_id'], $match['lineage_id']])
        ->and(array_column($questions, 'position'))->toBe([1, 2, 3])
        ->and(array_column($questions[0]['items'], 'id'))->toBe(array_reverse(array_column($order['items'], 'id')))
        ->and(array_column($questions[0]['items'], 'lineage_id'))->toBe(array_reverse(array_column($order['items'], 'lineage_id')))
        ->and(array_column($questions[0]['items'], 'position'))->toBe([1, 2, 3])
        ->and(array_column($questions[1]['options'], 'id'))->toHaveCount(3)
        ->and(array_slice(array_column($questions[1]['options'], 'lineage_id'), 0, 2))->toBe(array_column($choice['options'], 'lineage_id'))
        ->and($questions[1]['options'][2]['lineage_id'])->not->toBeIn(array_column($choice['options'], 'lineage_id'))
        ->and($questions[1]['options'][0]['translations']['bn']['text'])->toBe('১২টি')
        ->and(array_slice(array_column($questions[2]['items'], 'id'), 0, 2))->toBe(array_slice(array_column($match['items'], 'id'), 0, 2))
        ->and($questions[2]['items'][2]['translations']['bn'])->toBe(['text' => '৩ × ৫', 'match_text' => '১৫', 'feedback' => null])
        ->and(DB::table('content_check_questions')->whereIn('id', [$number['id'], $saved['check_questions'][4]['id']])->exists())->toBeFalse()
        ->and(DB::table('content_check_question_translations')->where('content_check_question_id', $number['id'])->exists())->toBeFalse()
        ->and(DB::table('content_check_options')->whereIn('id', $removedOptions)->exists())->toBeFalse()
        ->and(DB::table('content_check_option_translations')->whereIn('content_check_option_id', $removedOptions)->exists())->toBeFalse()
        ->and(DB::table('content_check_items')->where('id', $match['items'][2]['id'])->exists())->toBeFalse()
        ->and(DB::table('content_check_item_translations')->where('content_check_item_id', $match['items'][2]['id'])->exists())->toBeFalse();
});

it('swaps the correct option without a unique clash', function () {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept)])->assertOk()->json('data');
    $input = checkQuestionsFrom($saved);
    $input[0]['options'][0]['is_correct'] = false;
    $input[0]['options'][1]['is_correct'] = true;
    $input[0]['options'][0]['translations']['bn']['feedback'] = 'গুনে দেখো।';

    $again = p4SaveQuestions($this, $saved, $input)->assertOk()->json('data');

    expect(array_column($again['check_questions'][0]['options'], 'is_correct'))->toBe([false, true])
        ->and(DB::table('content_check_options')->where('content_check_question_id', $saved['check_questions'][0]['id'])->whereNotNull('correct_question_id')->pluck('id')->all())
        ->toBe([$saved['check_questions'][0]['options'][1]['id']]);
});

it('keeps the questions when the key is absent and removes them all with an empty list', function () {
    $saved = p4SaveQuestions($this, $this->draft, fiveCheckQuestions($this->concept))->assertOk()->json('data');

    // Phase 3 clients and helpers send no check_questions.
    $kept = saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect($kept['check_questions'])->toBe($saved['check_questions'])
        ->and(DB::table('content_check_question_concepts')->where('content_version_id', $saved['id'])->count())->toBe(5);

    $cleared = p4SaveQuestions($this, $kept, [])->assertOk()->json('data');

    expect($cleared['check_questions'])->toBe([])
        ->and(DB::table('content_check_questions')->where('content_version_id', $saved['id'])->count())->toBe(0)
        ->and(DB::table('content_check_options')->count())->toBe(0)
        ->and(DB::table('content_check_items')->count())->toBe(0)
        ->and(DB::table('content_check_question_concepts')->count())->toBe(0);
});

it('refuses to change the type of a kept question', function () {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept)])->assertOk()->json('data');
    $input = checkQuestionsFrom($saved);
    $input[0]['type'] = 'blank';
    $input[0]['translations']['bn']['prompt'] = '৩ × ৪ = ___';

    p4SaveQuestions($this, $saved, $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_questions.0.type' => __('content.validation.check_type_changed')]);
});

it('refuses ids that do not belong to the version or the question', function () {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept), checkQuestionInput($this->concept)])->assertOk()->json('data');
    $other = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $foreign = p4SaveQuestions($this, $other, [checkQuestionInput($this->concept)])->assertOk()->json('data')['check_questions'][0];
    $input = checkQuestionsFrom($saved);
    $input[1]['options'][0]['id'] = $saved['check_questions'][0]['options'][1]['id'];
    array_pop($input[0]['options']);
    $input[] = [...checkQuestionInput($this->concept), 'id' => $foreign['id']];
    $input[] = [...checkQuestionInput($this->concept), 'options' => [checkOptionInput(true, '১২', null, $foreign['options'][0]['id'])]];

    p4SaveQuestions($this, $saved, $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_questions.1.options.0.id', 'check_questions.2.id', 'check_questions.3.options.0.id']);

    expect(DB::table('content_check_questions')->where('content_version_id', $saved['id'])->count())->toBe(2);
});

it('refuses invalid questions at their paths', function (callable $question, string $path, ?string $message = null) {
    $response = p4SaveQuestions($this, $this->draft, [$question($this->concept)])->assertUnprocessable();

    $message === null
        ? $response->assertJsonValidationErrors([$path])
        : $response->assertJsonValidationErrors([$path => __($message)]);

    expect(DB::table('content_check_questions')->count())->toBe(0);
})->with([
    'two correct options' => [fn (string $c) => checkQuestionInput($c, ['options' => [checkOptionInput(true, '১২'), checkOptionInput(true, '১৩')]]), 'check_questions.0.options', 'content.validation.check_one_correct'],
    'options on a number question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'number', 'number_answer' => 12]), 'check_questions.0.options', 'content.validation.check_options_number'],
    'options on a match question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'match']), 'check_questions.0.options', 'content.validation.check_options_not_allowed'],
    'options on an order question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'order']), 'check_questions.0.options', 'content.validation.check_options_not_allowed'],
    'items on a choice question' => [fn (string $c) => checkQuestionInput($c, ['items' => [checkItemInput('এক')]]), 'check_questions.0.items', 'content.validation.check_items_not_allowed'],
    'items on a number question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'number', 'options' => [], 'items' => [checkItemInput('এক')]]), 'check_questions.0.items', 'content.validation.check_items_not_allowed'],
    'items on a blank question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'blank', 'items' => [checkItemInput('এক')]]), 'check_questions.0.items', 'content.validation.check_items_not_allowed'],
    'a fifth pair' => [fn (string $c) => checkQuestionInput($c, ['type' => 'match', 'options' => [], 'items' => array_map(fn (int $n) => checkItemInput("বাম {$n}", "ডান {$n}"), range(1, 5))]), 'check_questions.0.items', 'content.validation.check_items_too_many'],
    'a match text on an order item' => [fn (string $c) => checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => [checkItemInput('এক', 'দুই')]]), 'check_questions.0.items.0.translations.bn.match_text'],
    'a feedback on an order item' => [fn (string $c) => checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => [checkItemInput('এক', null, 'কারণ')]]), 'check_questions.0.items.0.translations.bn.feedback'],
    'a hint on a choice question' => [fn (string $c) => checkQuestionInput($c, ['translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => null, 'hint' => 'ইঙ্গিত'], 'en' => null]]), 'check_questions.0.translations.bn.hint'],
    'a hint on a blank question' => [fn (string $c) => checkQuestionInput($c, ['type' => 'blank', 'translations' => ['bn' => ['prompt' => '___', 'explanation' => null, 'hint' => 'ইঙ্গিত'], 'en' => null]]), 'check_questions.0.translations.bn.hint'],
    'a concept outside the lesson' => [fn (string $c) => checkQuestionInput(newUlid()), 'check_questions.0.learning_concept_id', 'content.validation.check_concept_not_in_lesson'],
    'a concept that is not an id' => [fn (string $c) => checkQuestionInput('concept'), 'check_questions.0.learning_concept_id'],
    'an unknown type' => [fn (string $c) => checkQuestionInput($c, ['type' => 'essay']), 'check_questions.0.type'],
    'a missing type' => [fn (string $c) => array_diff_key(checkQuestionInput($c), ['type' => true]), 'check_questions.0.type'],
    'a prompt of 301 characters after cleaning' => [fn (string $c) => checkQuestionInput($c, ['translations' => ['bn' => ['prompt' => '  '.str_repeat('ক', 301).'  ', 'explanation' => null, 'hint' => null], 'en' => null]]), 'check_questions.0.translations.bn.prompt'],
    'an explanation of 501 characters' => [fn (string $c) => checkQuestionInput($c, ['translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => str_repeat('ক', 501), 'hint' => null], 'en' => null]]), 'check_questions.0.translations.bn.explanation'],
    'a hint of 201 characters' => [fn (string $c) => checkQuestionInput($c, ['type' => 'number', 'number_answer' => 1, 'options' => [], 'translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => null, 'hint' => str_repeat('ক', 201)], 'en' => null]]), 'check_questions.0.translations.bn.hint'],
    'an option text of 151 characters' => [fn (string $c) => checkQuestionInput($c, ['options' => [checkOptionInput(true, str_repeat('ক', 151))]]), 'check_questions.0.options.0.translations.bn.text'],
    'an option feedback of 201 characters' => [fn (string $c) => checkQuestionInput($c, ['options' => [checkOptionInput(false, 'ক', str_repeat('ক', 201))]]), 'check_questions.0.options.0.translations.bn.feedback'],
    'an item text of 81 characters' => [fn (string $c) => checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => [checkItemInput(str_repeat('ক', 81))]]), 'check_questions.0.items.0.translations.bn.text'],
    'a match text of 81 characters' => [fn (string $c) => checkQuestionInput($c, ['type' => 'match', 'options' => [], 'items' => [checkItemInput('ক', str_repeat('ক', 81))]]), 'check_questions.0.items.0.translations.bn.match_text'],
    'a pair feedback of 201 characters' => [fn (string $c) => checkQuestionInput($c, ['type' => 'match', 'options' => [], 'items' => [checkItemInput('ক', 'খ', str_repeat('ক', 201))]]), 'check_questions.0.items.0.translations.bn.feedback'],
    'a number answer on a choice question' => [fn (string $c) => checkQuestionInput($c, ['number_answer' => 3]), 'check_questions.0.number_answer'],
    'a number answer out of range' => [fn (string $c) => checkQuestionInput($c, ['type' => 'number', 'options' => [], 'number_answer' => 100000]), 'check_questions.0.number_answer', 'content.validation.check_number_answer'],
    'a number answer that is not whole' => [fn (string $c) => checkQuestionInput($c, ['type' => 'number', 'options' => [], 'number_answer' => '১২.৫']), 'check_questions.0.number_answer'],
    'an unknown key' => [fn (string $c) => checkQuestionInput($c, ['colour' => 'red']), 'check_questions.0.colour', 'content.validation.unknown_key'],
    'a lineage' => [fn (string $c) => checkQuestionInput($c, ['lineage_id' => newUlid()]), 'check_questions.0.lineage_id'],
    'a position' => [fn (string $c) => checkQuestionInput($c, ['position' => 1]), 'check_questions.0.position'],
    'a correct_question_id on an option' => [fn (string $c) => checkQuestionInput($c, ['options' => [[...checkOptionInput(true, '১২'), 'correct_question_id' => newUlid()]]]), 'check_questions.0.options.0.correct_question_id'],
    'a question_type on an item' => [fn (string $c) => checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => [[...checkItemInput('এক'), 'question_type' => 'order']]]), 'check_questions.0.items.0.question_type'],
    'an unknown language' => [fn (string $c) => checkQuestionInput($c, ['translations' => ['bn' => null, 'fr' => ['prompt' => 'x']]]), 'check_questions.0.translations.fr'],
    'a missing correctness' => [fn (string $c) => checkQuestionInput($c, ['options' => [['id' => null, 'translations' => ['bn' => ['text' => '১২', 'feedback' => null], 'en' => null]]]]), 'check_questions.0.options.0.is_correct'],
    'a question id that is not a ULID' => [fn (string $c) => checkQuestionInput($c, ['id' => 'question-1']), 'check_questions.0.id'],
]);

it('refuses a repeated id in the document', function () {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept)])->assertOk()->json('data');
    $input = checkQuestionsFrom($saved);

    p4SaveQuestions($this, $saved, [$input[0], $input[0]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_questions.1.id', 'check_questions.1.options.0.id', 'check_questions.1.options.1.id']);
});

it('accepts a number answer in Bengali digits, negative too', function (mixed $answer, int $stored) {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept, ['type' => 'number', 'options' => [], 'number_answer' => $answer])])->assertOk()->json('data');

    expect($saved['check_questions'][0]['number_answer'])->toBe($stored)
        ->and(DB::table('content_check_questions')->value('number_answer'))->toBe($stored);
})->with([
    'Bengali digits' => ['১২', 12],
    'Bengali digits with spaces' => [' ৯৯৯৯৯ ', 99999],
    'a negative number' => ['-৯৯৯৯৯', -99999],
    'an integer' => [0, 0],
    'ASCII digits in a string' => ['42', 42],
]);

it('applies the structural pre-check limits 8, 4 and 5', function (callable $questions, string $path) {
    p4SaveQuestions($this, $this->draft, $questions($this->concept))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$path]);
})->with([
    'nine questions' => [fn (string $c) => array_fill(0, 9, checkQuestionInput($c)), 'check_questions'],
    'five options' => [fn (string $c) => [checkQuestionInput($c, ['options' => array_map(fn (int $n) => checkOptionInput($n === 1, "উত্তর {$n}", $n === 1 ? null : 'কারণ'), range(1, 5))])], 'check_questions.0.options'],
    'six items' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => array_map(fn (int $n) => checkItemInput("কার্ড {$n}"), range(1, 6))])], 'check_questions.0.items'],
]);

it('accepts eight questions, four options and five order items', function () {
    $questions = [
        ...array_fill(0, 6, checkQuestionInput($this->concept)),
        checkQuestionInput($this->concept, ['options' => array_map(fn (int $n) => checkOptionInput($n === 1, "উত্তর {$n}", $n === 1 ? null : 'কারণ'), range(1, 4))]),
        checkQuestionInput($this->concept, ['type' => 'order', 'options' => [], 'items' => array_map(fn (int $n) => checkItemInput("কার্ড {$n}"), range(1, 5))]),
    ];

    $saved = p4SaveQuestions($this, $this->draft, $questions)->assertOk()->json('data');

    expect($saved['check_questions'])->toHaveCount(8)
        ->and($saved['check_questions'][6]['options'])->toHaveCount(4)
        ->and($saved['check_questions'][7]['items'])->toHaveCount(5);
});

it('saves an all-empty language of a question, an option and an item as no row', function () {
    $blank = ['prompt' => '   ', 'explanation' => "\u{202B}", 'hint' => null];
    $questions = [
        checkQuestionInput($this->concept, [
            'translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => 'ব্যাখ্যা', 'hint' => null], 'en' => $blank],
            'options' => [checkOptionInput(true, '১২', null, null, ['text' => ' ', 'feedback' => null]), checkOptionInput(false, '৭', 'কারণ')],
        ]),
        checkQuestionInput($this->concept, ['type' => 'order', 'options' => [], 'translations' => ['bn' => ['prompt' => 'সাজাও', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null],
            'items' => [checkItemInput('এক', null, null, null, ['text' => "\n", 'match_text' => null, 'feedback' => null]), checkItemInput('দুই'), checkItemInput('তিন')]]),
    ];

    $saved = p4SaveQuestions($this, $this->draft, $questions)->assertOk()->json('data');

    expect($saved['check_questions'][0]['translations']['en'])->toBeNull()
        ->and($saved['check_questions'][0]['options'][0]['translations']['en'])->toBeNull()
        ->and($saved['check_questions'][1]['items'][0]['translations']['en'])->toBeNull()
        ->and(DB::table('content_check_question_translations')->where('locale', 'en')->count())->toBe(0)
        ->and(DB::table('content_check_option_translations')->where('locale', 'en')->count())->toBe(0)
        ->and(DB::table('content_check_item_translations')->where('locale', 'en')->count())->toBe(0);
});

it('deletes a language row when its object becomes null', function () {
    $saved = p4SaveQuestions($this, $this->draft, [checkQuestionInput($this->concept, [
        'translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => 'ব্যাখ্যা', 'hint' => null], 'en' => ['prompt' => 'Question', 'explanation' => 'Why', 'hint' => null]],
    ])])->assertOk()->json('data');
    $input = checkQuestionsFrom($saved);
    $input[0]['translations']['en'] = null;

    $again = p4SaveQuestions($this, $saved, $input)->assertOk()->json('data');

    expect($again['check_questions'][0]['translations']['en'])->toBeNull()
        ->and(DB::table('content_check_question_translations')->where('locale', 'en')->exists())->toBeFalse();
});

it('keeps a question without its concept link after a re-pin drops the concept', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline, [
        'curriculum_topic_id' => $this->outline['topics'][1]->id,
        'learning_concept_ids' => [$this->concept, $this->outline['concepts']['foundation']->id],
    ]);
    $foundation = $this->outline['concepts']['foundation']->id;
    $saved = p4SaveQuestions($this, $draft, [checkQuestionInput($this->concept), checkQuestionInput($foundation)])->assertOk()->json('data');

    republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [], [$foundation]);

    // Absent key: each kept question keeps its concept only if the new pin keeps it.
    $repinned = saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk()->json('data');

    expect(array_column($repinned['concepts'], 'learning_concept_id'))->toBe([$this->concept])
        ->and(array_column($repinned['check_questions'], 'learning_concept_id'))->toBe([$this->concept, null])
        ->and(DB::table('content_check_question_concepts')->where('content_version_id', $saved['id'])->pluck('learning_concept_id')->all())->toBe([$this->concept])
        ->and(collect($repinned['problems'])->where('code', 'check_concept_missing')->values()->all())->toBe([
            ['code' => 'check_concept_missing', 'check_question_id' => $saved['check_questions'][1]['id']],
        ]);

    // A question naming a concept the lesson dropped from its own list is refused.
    p4SaveQuestions($this, $repinned, [[...checkQuestionsFrom($repinned)[0], 'learning_concept_id' => $foundation]], ['learning_concept_ids' => [$this->concept]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['check_questions.0.learning_concept_id']);
});

it('copies questions, options, items and their lineages into a new version', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, [
        ...lessonDocument($this->draft), 'check_questions' => fiveCheckQuestions($this->concept),
    ]);

    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions")->assertCreated()->json('data');
    $lineages = fn (array $questions): array => array_map(fn (array $question): array => [
        $question['lineage_id'], $question['type'], $question['learning_concept_id'], $question['number_answer'], $question['translations'],
        array_map(fn (array $option): array => [$option['lineage_id'], $option['is_correct'], $option['translations']], $question['options']),
        array_map(fn (array $item): array => [$item['lineage_id'], $item['translations']], $question['items']),
    ], $questions);

    expect($lineages($next['check_questions']))->toBe($lineages($published['check_questions']))
        ->and(array_intersect(array_column($next['check_questions'], 'id'), array_column($published['check_questions'], 'id')))->toBe([])
        ->and(DB::table('content_check_question_concepts')->where('content_version_id', $next['id'])->count())->toBe(5)
        ->and(DB::table('content_check_questions')->where('content_version_id', $published['id'])->count())->toBe(5);
});

it('audits the number of questions after the save, also when the key is absent', function () {
    $saved = p4SaveQuestions($this, $this->draft, fiveCheckQuestions($this->concept))->assertOk()->json('data');
    saveLessonVia($this, $saved['id'], lessonDocumentFrom($saved))->assertOk();

    $events = AuditLog::query()->where('event', 'content_version.saved')->where('subject_id', $saved['id'])->orderBy('id')->get();

    expect($events->pluck('properties.question_count')->all())->toBe([5, 5])
        ->and($events->pluck('properties.slide_count')->all())->toBe([0, 0])
        ->and(json_encode($events->pluck('properties')->all(), JSON_UNESCAPED_UNICODE))->not->toContain('৩ × ৪');
});

it('never writes questions of a version that is not a draft', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, [
        ...lessonDocument($this->draft), 'check_questions' => [checkQuestionInput($this->concept), checkQuestionInput($this->concept)],
    ]);
    actAs($this, $this->author);

    p4SaveQuestions($this, $published, [])->assertConflict();

    expect(DB::table('content_check_questions')->where('content_version_id', $published['id'])->count())->toBe(2)
        ->and(ContentVersion::query()->findOrFail($published['id'])->status->value)->toBe('published');
});
