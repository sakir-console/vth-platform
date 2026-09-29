<?php

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Learning\Support\GameGrader;
use App\Modules\Learning\Support\Graded;
use App\Modules\Learning\Support\ItemOrder;
use App\Modules\Learning\Support\OptionOrder;

/*
| Mini-game grading (D-191, spec §6.5, §6.13), pure and all-or-nothing:
| every type, the wrong-answer feedback rules (the chosen option, or the
| question's hint; never a pair's feedback), Bengali digits and invalid
| answers.
*/

/**
 * @return array{options: list<array{id: string, position: int, is_correct: bool}>}
 */
function graderChoice(int $count = 3, int $correct = 2): array
{
    return ['options' => array_map(fn (int $i): array => ['id' => learningTestUlid("grader-option-{$i}"), 'position' => $i, 'is_correct' => $i === $correct], range(1, $count))];
}

/**
 * @return array{items: list<array{id: string, position: int}>}
 */
function graderItems(int $count): array
{
    return ['items' => array_map(fn (int $i): array => ['id' => learningTestUlid("grader-item-{$count}-{$i}"), 'position' => $i], range(1, $count))];
}

/**
 * The shown keys that put the items in the given positions.
 *
 * @param  list<int>  $positions
 * @return list<int>
 */
function graderKeys(string $runQuestionId, array $question, array $positions): array
{
    return ItemOrder::keysOf($runQuestionId, $question['items'], $positions);
}

it('grades choice and blank by the option at the shown key, with that option as feedback', function (string $type) {
    $runQuestionId = learningTestUlid("choice-{$type}");
    $question = graderChoice();
    $correctKey = OptionOrder::keyOf($runQuestionId, $question['options'], $question['options'][1]['id']);
    $wrongKey = $correctKey === 1 ? 2 : 1;
    $wrongOption = OptionOrder::at($runQuestionId, $question['options'], $wrongKey);

    $right = GameGrader::grade($type, $question, ['option_key' => $correctKey], $runQuestionId);
    $wrong = GameGrader::grade($type, $question, ['option_key' => $wrongKey], $runQuestionId);

    expect($right)->toEqual(new Graded(true, $question['options'][1]['id'], null, null, 'option:'.$question['options'][1]['id']))
        ->and($right->feedbackOptionId())->toBe($question['options'][1]['id'])
        ->and($wrong->correct)->toBeFalse()
        ->and($wrong->optionId)->toBe($wrongOption['id'])
        ->and($wrong->feedbackOptionId())->toBe($wrongOption['id'])
        ->and($wrong->showsHint())->toBeFalse()
        ->and(GameGrader::grade($type, $question, ['option_key' => (string) $correctKey], $runQuestionId)->correct)->toBeTrue();
})->with(['choice', 'blank']);

it('refuses an option key that names no option', function (mixed $key) {
    expect(fn () => GameGrader::grade('choice', graderChoice(3), ['option_key' => $key], learningTestUlid('keys')))
        ->toThrow(InvalidArgumentException::class, 'option_not_in_question');
})->with([0, 4, -1, null, 'x', 1.5, [[1]]]);

it('grades whole numbers with Bengali digits, negatives and spaces, and shows the hint when wrong', function (mixed $given, bool $correct, int $stored) {
    $graded = GameGrader::grade('number', ['number_answer' => 12], ['number' => $given], learningTestUlid('number'));

    expect($graded->correct)->toBe($correct)
        ->and($graded->numberValue)->toBe($stored)
        ->and($graded->optionId)->toBeNull()
        ->and($graded->arrangement)->toBeNull()
        ->and($graded->feedbackRef)->toBe($correct ? null : Graded::HINT);
})->with([
    'an integer' => [12, true, 12],
    'a string' => ['12', true, 12],
    'Bengali digits' => ['১২', true, 12],
    'surrounding spaces' => [' ১২ ', true, 12],
    'a leading zero' => ['012', true, 12],
    'a wrong number' => ['13', false, 13],
    'a negative number' => ['-12', false, -12],
    'the largest number' => ['99999', false, 99999],
]);

it('grades a negative answer', function () {
    expect(GameGrader::grade('number', ['number_answer' => -7], ['number' => '-৭'], 'q')->correct)->toBeTrue();
});

it('refuses numbers that are not whole numbers of up to five digits', function (mixed $given) {
    expect(fn () => GameGrader::grade('number', ['number_answer' => 12], ['number' => $given], 'q'))
        ->toThrow(InvalidArgumentException::class, 'number_format');
})->with(['', '1.5', '100000', '12a', '+12', '- 12', 'বারো', null, 1.5, true]);

it('grades an order question all-or-nothing and stores positions whatever the shown keys', function (int $count) {
    $runQuestionId = learningTestUlid("order-{$count}");
    $question = graderItems($count);
    $correctKeys = graderKeys($runQuestionId, $question, range(1, $count));
    $swapped = range(1, $count);
    [$swapped[0], $swapped[1]] = [$swapped[1], $swapped[0]];

    $right = GameGrader::grade('order', $question, ['arrangement' => $correctKeys], $runQuestionId);
    $wrong = GameGrader::grade('order', $question, ['arrangement' => graderKeys($runQuestionId, $question, $swapped)], $runQuestionId);

    expect($right)->toEqual(new Graded(true, null, null, implode(',', range(1, $count)), null))
        ->and($wrong->correct)->toBeFalse()
        ->and($wrong->arrangement)->toBe(implode(',', $swapped))
        ->and($wrong->positions())->toBe($swapped)
        ->and($wrong->feedbackRef)->toBe(Graded::HINT);
})->with([3, 4, 5]);

it('grades a match question pair by pair, all-or-nothing, with the hint and never a pair\'s feedback', function () {
    $runQuestionId = learningTestUlid('match');
    $question = graderItems(3);
    $right = graderKeys($runQuestionId, $question, [1, 2, 3]);
    $twoOfThree = graderKeys($runQuestionId, $question, [1, 3, 2]);

    $graded = GameGrader::grade('match', $question, ['arrangement' => $right], $runQuestionId);
    $partly = GameGrader::grade('match', $question, ['arrangement' => $twoOfThree], $runQuestionId);

    expect($graded->correct)->toBeTrue()
        ->and($graded->arrangement)->toBe('1,2,3')
        ->and($graded->feedbackRef)->toBeNull()
        ->and($partly->correct)->toBeFalse()
        ->and($partly->arrangement)->toBe('1,3,2')
        ->and($partly->feedbackRef)->toBe(Graded::HINT)
        ->and($partly->feedbackOptionId())->toBeNull();
});

it('refuses invalid arrangements', function (string $type, mixed $arrangement) {
    expect(fn () => GameGrader::grade($type, graderItems(3), ['arrangement' => $arrangement], learningTestUlid('invalid')))
        ->toThrow(InvalidArgumentException::class, 'arrangement_invalid');
})->with(['order', 'match'])->with([
    'too short' => [[1, 2]],
    'too long' => [[1, 2, 3, 3]],
    'a duplicate' => [[2, 2, 1]],
    'a missing key' => [[1, 2, 4]],
    'a key 6' => [[6, 1, 2]],
    'not a list' => ['1,2,3'],
    'absent' => [null],
]);

it('refuses an answer field of another type and an unknown type', function () {
    expect(fn () => GameGrader::grade('choice', graderChoice(), ['arrangement' => [1, 2, 3]], 'q'))->toThrow(InvalidArgumentException::class, 'option_not_in_question')
        ->and(fn () => GameGrader::grade('match', graderItems(3), ['option_key' => 1], 'q'))->toThrow(InvalidArgumentException::class, 'arrangement_invalid')
        ->and(fn () => GameGrader::grade('number', ['number_answer' => 1], ['option_key' => 1], 'q'))->toThrow(InvalidArgumentException::class, 'number_format')
        ->and(fn () => GameGrader::grade('essay', [], [], 'q'))->toThrow(InvalidArgumentException::class);
});

it('parses numbers the way the answer comparison does', function () {
    expect(GameGrader::parseNumber('১২'))->toBe(12)
        ->and(GameGrader::parseNumber(12))->toBe(12)
        ->and(GameGrader::parseNumber(' -0 '))->toBe(0)
        ->and(GameGrader::parseNumber('1e3'))->toBeNull();
});
