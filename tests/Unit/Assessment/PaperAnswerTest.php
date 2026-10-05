<?php

use App\Modules\Assessment\Support\PaperAnswer;

/*
| Paper mark grading (spec §5.6, D-209), pure: a letter is the option at
| authored position ord(letter) − 64, a letter beyond the item's options
| or on a number item is refused, numbers accept Bengali digits, and "no
| answer" is always wrong.
*/

/**
 * A choice item with three options in authored order; the second is right.
 *
 * @return array<string, mixed>
 */
function p5PaperChoice(string $type = 'choice'): array
{
    return ['type' => $type, 'options' => [
        ['id' => 'o3', 'position' => 3, 'is_correct' => false],
        ['id' => 'o1', 'position' => 1, 'is_correct' => false],
        ['id' => 'o2', 'position' => 2, 'is_correct' => true],
    ], 'number_answer' => null];
}

/**
 * @return array<string, mixed>
 */
function p5PaperNumber(int $answer = 12): array
{
    return ['type' => 'number', 'options' => [], 'number_answer' => $answer];
}

it('grades a letter by the authored position of its option', function (string $letter, string $optionId, bool $correct) {
    expect(PaperAnswer::grade(p5PaperChoice(), ['option_letter' => $letter]))
        ->toBe(['option_id' => $optionId, 'number_value' => null, 'no_answer' => false, 'is_correct' => $correct])
        ->and(PaperAnswer::grade(p5PaperChoice('blank'), ['option_letter' => $letter])['option_id'])->toBe($optionId);
})->with([
    'A' => ['A', 'o1', false],
    'B' => ['B', 'o2', true],
    'C' => ['C', 'o3', false],
]);

it('refuses a letter beyond the options, an unknown letter and a letter on a number item', function () {
    expect(PaperAnswer::grade(p5PaperChoice(), ['option_letter' => 'D']))->toBeNull()
        ->and(PaperAnswer::refusal(p5PaperChoice(), ['option_letter' => 'D']))->toBe('letter')
        ->and(PaperAnswer::refusal(p5PaperChoice(), ['option_letter' => 'E']))->toBe('letter')
        ->and(PaperAnswer::refusal(p5PaperChoice(), ['option_letter' => 'b']))->toBe('letter')
        ->and(PaperAnswer::refusal(p5PaperNumber(), ['option_letter' => 'A']))->toBe('type')
        ->and(PaperAnswer::refusal(p5PaperChoice(), ['number' => '12']))->toBe('type');
});

it('grades numbers in Latin or Bengali digits', function (int|string $number, ?int $value, bool $correct) {
    expect(PaperAnswer::grade(p5PaperNumber(), ['number' => $number]))
        ->toBe(['option_id' => null, 'number_value' => $value, 'no_answer' => false, 'is_correct' => $correct]);
})->with([
    'the answer' => [12, 12, true],
    'the answer as a string' => ['12', 12, true],
    'the answer in Bengali digits' => ['১২', 12, true],
    'with spaces' => [' ১২ ', 12, true],
    'a wrong number' => ['৭', 7, false],
    'a negative number' => ['-১২', -12, false],
    'zero' => [0, 0, false],
]);

it('refuses malformed and out-of-range numbers', function (mixed $number) {
    expect(PaperAnswer::grade(p5PaperNumber(), ['number' => $number]))->toBeNull()
        ->and(PaperAnswer::refusal(p5PaperNumber(), ['number' => $number]))->toBe('number_format');
})->with([
    'a fraction' => ['1.5'],
    'letters' => ['বারো'],
    'too large' => ['100000'],
    'too small' => [-100000],
    'empty' => [''],
]);

it('grades no answer as wrong on every type', function () {
    $none = ['option_id' => null, 'number_value' => null, 'no_answer' => true, 'is_correct' => false];

    expect(PaperAnswer::grade(p5PaperChoice(), ['no_answer' => true]))->toBe($none)
        ->and(PaperAnswer::grade(p5PaperNumber(), ['no_answer' => true]))->toBe($none);
});

it('requires exactly one answer per mark', function (array $mark) {
    expect(PaperAnswer::grade(p5PaperChoice(), $mark))->toBeNull()
        ->and(PaperAnswer::refusal(p5PaperChoice(), $mark))->toBe('one_answer');
})->with([
    'nothing' => [[]],
    'no_answer false' => [['no_answer' => false]],
    'a letter and no answer' => [['option_letter' => 'A', 'no_answer' => true]],
    'a letter and a number' => [['option_letter' => 'A', 'number' => 1]],
]);

it('maps letters and positions both ways', function () {
    expect(PaperAnswer::positionOf('A'))->toBe(1)
        ->and(PaperAnswer::positionOf('D'))->toBe(4)
        ->and(PaperAnswer::positionOf('E'))->toBeNull()
        ->and(PaperAnswer::letterOf(3))->toBe('C')
        ->and(PaperAnswer::letterOf(5))->toBeNull();
});
