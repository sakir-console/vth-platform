<?php

/*
| Check questions in review (Phase 4, spec §5.3, §5.5, §8.5, D-152, D-153,
| D-173, D-191): the question and mini-game problems of a draft, English
| all-or-nothing over questions, options and items, the lesson language,
| the frozen hash from submit to publish, the staff detail and preview
| shapes with answers, and withdrawing a superseded version.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\ContentVersionEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
    $this->concept = $this->outline['concepts']['first']->id;
    actAs($this, $this->author);
});

const P4_EDITOR_QUESTION = [
    'id', 'lineage_id', 'position', 'type', 'learning_concept_id', 'number_answer',
    'translations' => ['bn' => ['prompt', 'explanation', 'hint'], 'en'],
    'options' => ['*' => ['id', 'lineage_id', 'position', 'is_correct', 'translations' => ['bn' => ['text', 'feedback'], 'en']]],
    'items' => ['*' => ['id', 'lineage_id', 'position', 'translations' => ['bn' => ['text', 'match_text', 'feedback'], 'en']]],
];

/**
 * The problems of a draft saved with the given questions; expected entries
 * name questions, options and items by index and are resolved to ids.
 *
 * @param  list<array<string, mixed>>  $questions
 * @param  array<string, mixed>  $create
 * @param  array<string, mixed>  $overrides
 * @return array{saved: array<string, mixed>, problems: list<array<string, mixed>>}
 */
function p4QuestionProblems(mixed $test, array $questions, array $create = [], array $overrides = []): array
{
    $draft = lessonDraftVia($test, $test->author, $test->outline, $create);
    $saved = saveLessonVia($test, $draft['id'], [...lessonDocument($draft, $overrides), 'check_questions' => $questions])->assertOk()->json('data');

    return ['saved' => $saved, 'problems' => $saved['problems']];
}

/**
 * @param  array<string, mixed>  $saved
 * @param  list<array<string, mixed>>  $expected
 * @return list<array<string, mixed>>
 */
function p4ResolveProblems(array $saved, array $expected): array
{
    return array_map(function (array $problem) use ($saved): array {
        $question = $problem['question'] ?? null;

        if ($question !== null) {
            $problem['check_question_id'] = $saved['check_questions'][$question]['id'];
        }

        if (isset($problem['option'])) {
            $problem['check_option_id'] = $saved['check_questions'][$question]['options'][$problem['option']]['id'];
        }

        if (isset($problem['item'])) {
            $problem['check_item_id'] = $saved['check_questions'][$question]['items'][$problem['item']]['id'];
        }

        unset($problem['question'], $problem['option'], $problem['item']);
        ksort($problem);

        return $problem;
    }, $expected);
}

/**
 * @param  list<array<string, mixed>>  $problems
 * @return list<array<string, mixed>>
 */
function p4SortedProblems(array $problems): array
{
    return array_map(function (array $problem): array {
        ksort($problem);

        return $problem;
    }, $problems);
}

it('reports each question and mini-game problem', function (callable $questions, array $expected, array $create = []) {
    ['saved' => $saved, 'problems' => $problems] = p4QuestionProblems($this, $questions($this->concept), $create);

    expect(p4SortedProblems($problems))->toBe(p4ResolveProblems($saved, $expected));
})->with([
    'a single question on a lesson' => [fn (string $c) => [checkQuestionInput($c)], [['code' => 'checks_too_few']]],
    'a prompt missing' => [fn (string $c) => [checkQuestionInput($c, ['translations' => ['bn' => ['prompt' => null, 'explanation' => 'ব্যাখ্যা', 'hint' => null], 'en' => null]]), checkQuestionInput($c)],
        [['code' => 'check_prompt_missing', 'question' => 0, 'locale' => 'bn']]],
    'an explanation missing' => [fn (string $c) => [checkQuestionInput($c, ['translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => null, 'hint' => null], 'en' => null]]), checkQuestionInput($c)],
        [['code' => 'check_explanation_missing', 'question' => 0, 'locale' => 'bn']]],
    'a number hint missing' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'number', 'number_answer' => 12, 'options' => []]), checkQuestionInput($c)],
        [['code' => 'check_hint_missing', 'question' => 0, 'locale' => 'bn']]],
    'a match hint missing' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'match', 'options' => [], 'items' => [checkItemInput('এক', '১'), checkItemInput('দুই', '২'), checkItemInput('তিন', '৩')]]), checkQuestionInput($c)],
        [['code' => 'check_hint_missing', 'question' => 0, 'locale' => 'bn']]],
    'an order hint missing' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'order', 'options' => [], 'items' => [checkItemInput('এক'), checkItemInput('দুই'), checkItemInput('তিন')]]), checkQuestionInput($c)],
        [['code' => 'check_hint_missing', 'question' => 0, 'locale' => 'bn']]],
    'one option only' => [fn (string $c) => [checkQuestionInput($c, ['options' => [checkOptionInput(true, '১২')]]), checkQuestionInput($c)],
        [['code' => 'check_options_too_few', 'question' => 0]]],
    'no correct option' => [fn (string $c) => [checkQuestionInput($c, ['options' => [checkOptionInput(false, '১২', 'কারণ'), checkOptionInput(false, '৭', 'কারণ')]]), checkQuestionInput($c)],
        [['code' => 'check_answer_missing', 'question' => 0]]],
    'no correct tile' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'blank', 'translations' => ['bn' => ['prompt' => '৩ × ৪ = ___', 'explanation' => 'ব্যাখ্যা', 'hint' => null], 'en' => null], 'options' => [checkOptionInput(false, '১২', 'কারণ'), checkOptionInput(false, '৭', 'কারণ')]]), checkQuestionInput($c)],
        [['code' => 'check_answer_missing', 'question' => 0]]],
    'no number answer' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'number', 'options' => [], 'translations' => ['bn' => ['prompt' => 'প্রশ্ন', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null]]), checkQuestionInput($c)],
        [['code' => 'check_answer_missing', 'question' => 0]]],
    'an option text missing' => [fn (string $c) => [checkQuestionInput($c, ['options' => [checkOptionInput(true, '১২'), checkOptionInput(false, null, 'কারণ')]]), checkQuestionInput($c)],
        [['code' => 'check_option_text_missing', 'question' => 0, 'option' => 1, 'locale' => 'bn']]],
    'a wrong option without feedback' => [fn (string $c) => [checkQuestionInput($c, ['options' => [checkOptionInput(true, '১২'), checkOptionInput(false, '৭')]]), checkQuestionInput($c)],
        [['code' => 'check_feedback_missing', 'question' => 0, 'option' => 1, 'locale' => 'bn']]],
    'no concept' => [fn (string $c) => [checkQuestionInput(null), checkQuestionInput($c)],
        [['code' => 'check_concept_missing', 'question' => 0]]],
    'two pairs' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'match', 'options' => [], 'translations' => ['bn' => ['prompt' => 'মিল করো', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null], 'items' => [checkItemInput('এক', '১'), checkItemInput('দুই', '২')]]), checkQuestionInput($c)],
        [['code' => 'check_items_too_few', 'question' => 0]]],
    'two order items' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'order', 'options' => [], 'translations' => ['bn' => ['prompt' => 'সাজাও', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null], 'items' => [checkItemInput('এক'), checkItemInput('দুই')]]), checkQuestionInput($c)],
        [['code' => 'check_items_too_few', 'question' => 0]]],
    'a pair without its right text' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'match', 'options' => [], 'translations' => ['bn' => ['prompt' => 'মিল করো', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null], 'items' => [checkItemInput('এক', '১'), checkItemInput('দুই', null, 'কারণ'), checkItemInput('তিন', '৩')]]), checkQuestionInput($c)],
        [['code' => 'check_item_text_missing', 'question' => 0, 'item' => 1, 'locale' => 'bn']]],
    'an order item without text' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'order', 'options' => [], 'translations' => ['bn' => ['prompt' => 'সাজাও', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null], 'items' => [checkItemInput('এক'), ['id' => null, 'translations' => ['bn' => null, 'en' => null]], checkItemInput('তিন')]]), checkQuestionInput($c)],
        [['code' => 'check_item_text_missing', 'question' => 0, 'item' => 1, 'locale' => 'bn']]],
    'a blank with two underscores' => [fn (string $c) => [p4Blank($c, '৩ × ৪ = __'), checkQuestionInput($c)], [['code' => 'check_blank_marker', 'question' => 0, 'locale' => 'bn']]],
    'a blank with four underscores' => [fn (string $c) => [p4Blank($c, '৩ × ৪ = ____'), checkQuestionInput($c)], [['code' => 'check_blank_marker', 'question' => 0, 'locale' => 'bn']]],
    'a blank with two gaps' => [fn (string $c) => [p4Blank($c, '___ × ৪ = ___'), checkQuestionInput($c)], [['code' => 'check_blank_marker', 'question' => 0, 'locale' => 'bn']]],
    'a blank without a gap' => [fn (string $c) => [p4Blank($c, '৩ × ৪ = কত'), checkQuestionInput($c)], [['code' => 'check_blank_marker', 'question' => 0, 'locale' => 'bn']]],
    'two options with one text' => [fn (string $c) => [checkQuestionInput($c, ['options' => [checkOptionInput(true, '১২'), checkOptionInput(false, '১২', 'কারণ')]]), checkQuestionInput($c)],
        [['code' => 'check_texts_duplicate', 'question' => 0, 'locale' => 'bn']]],
    'two order items with one text' => [fn (string $c) => [checkQuestionInput($c, ['type' => 'order', 'options' => [], 'translations' => ['bn' => ['prompt' => 'সাজাও', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null], 'items' => [checkItemInput('এক'), checkItemInput('এক'), checkItemInput('তিন')]]), checkQuestionInput($c)],
        [['code' => 'check_texts_duplicate', 'question' => 0, 'locale' => 'bn']]],
    'two left texts of a match' => [fn (string $c) => [p4Match($c, [['এক', '১'], ['এক', '২'], ['তিন', '৩']]), checkQuestionInput($c)], [['code' => 'check_texts_duplicate', 'question' => 0, 'locale' => 'bn']]],
    'two right texts of a match' => [fn (string $c) => [p4Match($c, [['এক', '১'], ['দুই', '১'], ['তিন', '৩']]), checkQuestionInput($c)], [['code' => 'check_texts_duplicate', 'question' => 0, 'locale' => 'bn']]],
    'four questions on a refresher' => [fn (string $c) => array_fill(0, 4, checkQuestionInput($c)), [['code' => 'checks_too_many'], ['code' => 'refresher_minutes_required']], ['kind' => 'refresher']],
]);

/**
 * A complete blank question with the given prompt.
 *
 * @return array<string, mixed>
 */
function p4Blank(string $concept, string $prompt): array
{
    return checkQuestionInput($concept, ['type' => 'blank', 'translations' => ['bn' => ['prompt' => $prompt, 'explanation' => 'ব্যাখ্যা', 'hint' => null], 'en' => null]]);
}

/**
 * A complete match question with the given [left, right] pairs.
 *
 * @param  list<array{0: string, 1: string}>  $pairs
 * @return array<string, mixed>
 */
function p4Match(string $concept, array $pairs): array
{
    return checkQuestionInput($concept, [
        'type' => 'match', 'options' => [],
        'translations' => ['bn' => ['prompt' => 'মিল করো', 'explanation' => 'ব্যাখ্যা', 'hint' => 'ইঙ্গিত'], 'en' => null],
        'items' => array_map(fn (array $pair): array => checkItemInput($pair[0], $pair[1]), $pairs),
    ]);
}

it('reports no problem for complete questions, a pair without feedback or feedback on the correct option', function () {
    ['problems' => $problems] = p4QuestionProblems($this, fiveCheckQuestions($this->concept));

    expect($problems)->toBe([]);

    // Zero questions are fine while the switch is off.
    ['problems' => $none] = p4QuestionProblems($this, [], ['curriculum_topic_id' => $this->outline['topics'][1]->id]);

    expect($none)->toBe([]);
});

it('requires two questions on a lesson when the switch is on', function () {
    config(['vth.content.checks.required_for_lessons' => true]);

    ['problems' => $problems] = p4QuestionProblems($this, []);
    ['problems' => $refresher] = p4QuestionProblems($this, [], ['kind' => 'refresher', 'curriculum_topic_id' => $this->outline['topics'][1]->id], ['estimated_minutes' => 3]);

    expect($problems)->toBe([['code' => 'checks_required']])
        ->and(lessonProblemCodes(['problems' => $refresher]))->not->toContain('checks_required');
});

it('requires English on every question, option and item once the version has any English', function () {
    $questions = fiveCheckQuestions($this->concept);
    $questions[0]['translations']['en'] = ['prompt' => 'What is 3 × 4?', 'explanation' => 'Three rows of four.', 'hint' => null];
    ['saved' => $saved, 'problems' => $problems] = p4QuestionProblems($this, $questions);
    $codes = array_map(fn (array $problem): string => $problem['code'].':'.($problem['check_question_id'] ?? '').':'.($problem['check_option_id'] ?? '').':'.($problem['locale'] ?? ''), $problems);
    $ids = array_column($saved['check_questions'], 'id');

    expect($codes)->toContain('english_incomplete:::')
        ->toContain('check_option_text_missing:'.$ids[0].':'.$saved['check_questions'][0]['options'][0]['id'].':en')
        ->toContain('check_feedback_missing:'.$ids[0].':'.$saved['check_questions'][0]['options'][1]['id'].':en')
        ->toContain('english_incomplete:'.$ids[1].'::')
        ->toContain('english_incomplete:'.$ids[4].'::');

    // English everywhere: complete.
    $english = fn (array $texts): array => array_map(fn (?string $text): ?string => $text === null ? null : 'EN '.$text, $texts);
    $complete = array_map(function (array $question) use ($english): array {
        $question['translations']['en'] = $english($question['translations']['bn']);
        $question['options'] = array_map(fn (array $option): array => [...$option, 'translations' => ['bn' => $option['translations']['bn'], 'en' => $english($option['translations']['bn'])]], $question['options']);
        $question['items'] = array_map(fn (array $item): array => [...$item, 'translations' => ['bn' => $item['translations']['bn'], 'en' => $english($item['translations']['bn'])]], $question['items']);

        return $question;
    }, fiveCheckQuestions($this->concept));
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $document = lessonDocument($draft, ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $document['variants']['primary'][0]['translations']['en'] = ['text' => 'What is multiplication'];
    $document['variants']['primary'][1]['translations']['en'] = ['spans' => [['text' => 'Repeated addition', 'strong' => false]]];

    $saved = saveLessonVia($this, $draft['id'], [...$document, 'check_questions' => $complete])->assertOk()->json('data');

    expect($saved['problems'])->toBe([]);

    // An English item text missing is reported for that item.
    $missing = checkQuestionsFrom($saved);
    $missing[2]['items'][1]['translations']['en']['match_text'] = null;
    $again = saveLessonVia($this, $draft['id'], [...lessonDocumentFrom($saved), 'check_questions' => $missing])->assertOk()->json('data');

    expect(p4SortedProblems($again['problems']))->toBe(p4ResolveProblems($saved, [['code' => 'check_item_text_missing', 'question' => 2, 'item' => 1, 'locale' => 'en']]));
});

it('delivers English only when the questions are complete in English too', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft, ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson']]);
    $document['variants']['primary'][0]['translations']['en'] = ['text' => 'What is multiplication'];
    $document['variants']['primary'][1]['translations']['en'] = ['spans' => [['text' => 'Repeated addition', 'strong' => false]]];
    $questions = [checkQuestionInput($this->concept), checkQuestionInput($this->concept)];

    $saved = saveLessonVia($this, $draft['id'], [...$document, 'check_questions' => $questions])->assertOk()->json('data');

    $this->getJson(lessonPath($draft['id'], 'preview').'?locale=en')->assertOk()
        ->assertJsonPath('data.locale', 'bn')
        ->assertJsonPath('data.available_locales', ['bn']);

    $english = checkQuestionsFrom($saved);

    foreach ($english as $index => $question) {
        $english[$index]['translations']['en'] = ['prompt' => 'What is 3 × 4?', 'explanation' => 'Three rows of four.', 'hint' => null];
        $english[$index]['options'][0]['translations']['en'] = ['text' => '12', 'feedback' => null];
        $english[$index]['options'][1]['translations']['en'] = ['text' => '7', 'feedback' => 'Multiply, do not add.'];
    }

    saveLessonVia($this, $draft['id'], [...lessonDocumentFrom($saved), 'check_questions' => $english])->assertOk();

    $preview = $this->getJson(lessonPath($draft['id'], 'preview').'?locale=en')->assertOk()->json('data');

    expect($preview['locale'])->toBe('en')
        ->and($preview['available_locales'])->toBe(['bn', 'en'])
        ->and($preview['check_questions'][0]['prompt'])->toBe('What is 3 × 4?')
        ->and($preview['check_questions'][0]['options'][1]['feedback'])->toBe('Multiply, do not add.');
});

it('freezes questions and items at submit: publish refuses a later change', function (callable $change) {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline, [...lessonDocument(['version' => 1, 'topic' => ['id' => $this->outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $this->concept]]]), 'check_questions' => fiveCheckQuestions($this->concept)]);

    $change($inReview);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.document_changed');

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review');
})->with([
    'an option text' => [fn (array $v) => DB::table('content_check_option_translations')->where('content_check_option_id', $v['check_questions'][0]['options'][1]['id'])->update(['text' => '৮'])],
    'the correct option' => [function (array $v) {
        DB::table('content_check_options')->where('content_check_question_id', $v['check_questions'][0]['id'])->update(['is_correct' => false]);
        DB::table('content_check_options')->where('id', $v['check_questions'][0]['options'][1]['id'])->update(['is_correct' => true]);
    }],
    'a number answer' => [fn (array $v) => DB::table('content_check_questions')->where('id', $v['check_questions'][1]['id'])->update(['number_answer' => 13])],
    'the item order' => [function (array $v) {
        DB::table('content_check_items')->where('id', $v['check_questions'][3]['items'][0]['id'])->update(['position' => 3]);
        DB::table('content_check_items')->where('id', $v['check_questions'][3]['items'][2]['id'])->update(['position' => 1]);
    }],
    'a match text' => [fn (array $v) => DB::table('content_check_item_translations')->where('content_check_item_id', $v['check_questions'][2]['items'][0]['id'])->update(['match_text' => '৭'])],
    'a concept link' => [fn (array $v) => DB::table('content_check_question_concepts')->where('content_check_question_id', $v['check_questions'][0]['id'])->delete()],
]);

it('answers the editor questions on a GET, a PUT response and a publish response', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], [...lessonDocument($draft), 'check_questions' => fiveCheckQuestions($this->concept)])
        ->assertOk()
        ->assertJsonStructure(['data' => ['check_questions' => ['*' => P4_EDITOR_QUESTION], 'slides' => ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps']]])
        ->json('data');

    $this->getJson(lessonPath($draft['id']))->assertOk()->assertJsonPath('data.check_questions', $saved['check_questions']);

    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($draft['id'], 'publish'), ['version' => $submitted['version']])
        ->assertOk()
        ->assertJsonStructure(['data' => ['check_questions' => ['*' => P4_EDITOR_QUESTION]]])
        ->json('data');

    expect($published['check_questions'])->toBe($saved['check_questions'])
        ->and($published['slides'])->toBe(['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []])
        ->and($published['check_questions'][0]['options'][0]['is_correct'])->toBeTrue()
        ->and($published['check_questions'][1]['number_answer'])->toBe(12);
});

it('previews the questions with their answers, the pairs and the correct order', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], [...lessonDocument($draft), 'check_questions' => fiveCheckQuestions($this->concept)])->assertOk()->json('data');
    [$choice, $number, $match, $order, $blank] = $saved['check_questions'];

    actAs($this, $this->reviewer);
    $preview = $this->getJson(lessonPath($draft['id'], 'preview'))->assertOk()->json('data');
    $concept = ['learning_concept_id' => $this->concept, 'key' => 'test_mathematics_first_idea', 'name' => 'পরীক্ষামূলক ধারণা'];

    expect(array_keys($preview))->toContain('check_questions')
        ->and($preview['check_questions'][0])->toBe([
            'id' => $choice['id'], 'position' => 1, 'type' => 'choice', 'concept' => $concept,
            'prompt' => '৩ × ৪ কত?', 'explanation' => 'চারটি করে তিন সারি হলে বারো।', 'hint' => null, 'number_answer' => null,
            // Phase 5 (spec §8.4): `misconception` per option and `wrong_numbers`.
            'options' => [
                ['id' => $choice['options'][0]['id'], 'text' => '১২', 'feedback' => null, 'is_correct' => true, 'misconception' => null],
                ['id' => $choice['options'][1]['id'], 'text' => '৭', 'feedback' => 'এখানে যোগ নয়, গুণ করতে হবে।', 'is_correct' => false, 'misconception' => null],
            ],
            'items' => [],
            'sentence' => null,
            'wrong_numbers' => [],
        ])
        ->and($preview['check_questions'][1])->toMatchArray(['type' => 'number', 'number_answer' => 12, 'hint' => 'চারটি করে তিনবার গুনে দেখো।', 'options' => [], 'items' => []])
        ->and($preview['check_questions'][2]['items'])->toBe([
            ['id' => $match['items'][0]['id'], 'text' => '৩ × ২', 'match_text' => '৬', 'feedback' => null],
            ['id' => $match['items'][1]['id'], 'text' => '৩ × ৩', 'match_text' => '৯', 'feedback' => 'তিনটি করে তিনবার।'],
            ['id' => $match['items'][2]['id'], 'text' => '৩ × ৪', 'match_text' => '১২', 'feedback' => null],
        ])
        ->and(array_column($preview['check_questions'][3]['items'], 'text'))->toBe(['৩', '৬', '৯'])
        ->and(array_column($preview['check_questions'][3]['items'], 'match_text'))->toBe([null, null, null])
        ->and($preview['check_questions'][3]['items'][0]['id'])->toBe($order['items'][0]['id'])
        ->and($preview['check_questions'][4]['sentence'])->toBe(['before' => '৩ × ৪ = ', 'after' => ''])
        ->and($preview['check_questions'][4]['options'][0])->toBe(['id' => $blank['options'][0]['id'], 'text' => '১২', 'feedback' => null, 'is_correct' => true, 'misconception' => null])
        // The delivery part carries no question.
        ->and(json_encode($preview['variants'], JSON_UNESCAPED_UNICODE))->not->toContain('৩ × ৪ কত?');
});

it('previews an incomplete draft question with empty required text', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    saveLessonVia($this, $draft['id'], [...lessonDocument($draft), 'check_questions' => [
        checkQuestionInput(null, ['type' => 'match', 'options' => [], 'translations' => ['bn' => null, 'en' => null], 'items' => [['id' => null, 'translations' => ['bn' => null, 'en' => null]]]]),
    ]])->assertOk();

    $question = $this->getJson(lessonPath($draft['id'], 'preview'))->assertOk()->json('data.check_questions.0');

    expect($question)->toMatchArray(['concept' => null, 'prompt' => '', 'explanation' => '', 'hint' => '', 'sentence' => null])
        ->and($question['items'][0])->toMatchArray(['text' => '', 'match_text' => '', 'feedback' => null]);
});

// ---------------------------------------------------------------------------
// Withdrawing a superseded version (D-159, D-173)
// ---------------------------------------------------------------------------

it('withdraws a superseded version and keeps the content placed through its current version', function () {
    $first = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    actAs($this, $this->author);
    $second = $this->postJson("/api/v1/admin/contents/{$first['content_id']}/versions")->assertCreated()->json('data');
    $saved = saveLessonVia($this, $second['id'], lessonDocumentFrom($second))->assertOk()->json('data');
    $submitted = $this->postJson(lessonPath($second['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($second['id'], 'publish'), ['version' => $submitted['version']])->assertOk();

    $superseded = $this->getJson(lessonPath($first['id']))->assertOk()->json('data');

    expect($superseded['status'])->toBe('superseded')
        ->and($superseded['allowed_actions']['withdraw'])->toBeTrue()
        ->and($this->getJson(lessonPath($second['id']))->json('data.allowed_actions.withdraw'))->toBeTrue();

    // Authors cannot withdraw.
    actAs($this, $this->author);

    expect($this->getJson(lessonPath($first['id']))->json('data.allowed_actions.withdraw'))->toBeFalse();

    actAs($this, $this->reviewer);
    $withdrawn = $this->postJson(lessonPath($first['id'], 'withdraw'), ['version' => $superseded['version'], 'reason' => 'পুরোনো সংস্করণে ভুল পাওয়া গেছে।'])
        ->assertOk()
        ->json('data');
    $row = ContentVersion::query()->findOrFail($first['id']);
    $event = ContentVersionEvent::query()->where('content_version_id', $first['id'])->where('event', 'withdrawn')->sole();

    expect($withdrawn['status'])->toBe('withdrawn')
        ->and($withdrawn['allowed_actions']['withdraw'])->toBeFalse()
        ->and($row->superseded_at)->toBeNull()
        ->and($row->withdrawn_at)->not->toBeNull()
        ->and([$event->from_status, $event->to_status, $event->message])->toBe(['superseded', 'withdrawn', 'পুরোনো সংস্করণে ভুল পাওয়া গেছে।'])
        ->and(ContentVersionEvent::query()->where('content_version_id', $first['id'])->where('event', 'superseded')->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->where('event', 'content_version.withdrawn')->where('subject_id', $first['id'])->exists())->toBeTrue()
        ->and(ContentVersion::query()->findOrFail($second['id'])->status->value)->toBe('published')
        ->and(ContentVersion::query()->where('content_id', $first['content_id'])->where('status', 'published')->pluck('id')->all())->toBe([$second['id']]);

    // Withdrawn twice: 409.
    $this->postJson(lessonPath($first['id'], 'withdraw'), ['version' => $withdrawn['version'], 'reason' => 'আবার চেষ্টা করা হলো।'])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.invalid_transition');
});
