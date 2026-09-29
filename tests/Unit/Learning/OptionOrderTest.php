<?php

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Learning\Support\OptionOrder;

/*
| The shown order of options (D-154, spec §6.5), pure: sha256(run question
| id | option id), ties by position; deterministic per drawn question,
| different across drawn questions, and the correct option's key is not
| constant.
*/

/**
 * @return list<array{id: string, position: int, is_correct: bool}>
 */
function optionOrderOptions(int $count = 4, int $correct = 1): array
{
    return array_map(fn (int $i): array => ['id' => learningTestUlid("option-{$i}"), 'position' => $i, 'is_correct' => $i === $correct], range(1, $count));
}

it('orders options by the hash of the run question and option ids', function () {
    $runQuestionId = learningTestUlid('run-question-1');
    $options = optionOrderOptions();
    $expected = $options;
    usort($expected, fn (array $a, array $b): int => strcmp(hash('sha256', $runQuestionId.'|'.$a['id']), hash('sha256', $runQuestionId.'|'.$b['id'])));

    expect(OptionOrder::order($runQuestionId, $options))->toBe($expected)
        ->and(OptionOrder::order($runQuestionId, array_reverse($options)))->toBe($expected);
});

it('is deterministic per drawn question and differs between drawn questions', function () {
    $options = optionOrderOptions();
    $orders = [];

    foreach (range(1, 20) as $i) {
        $runQuestionId = learningTestUlid("run-question-{$i}");
        $order = array_column(OptionOrder::order($runQuestionId, $options), 'id');

        expect(array_column(OptionOrder::order($runQuestionId, $options), 'id'))->toBe($order);
        $orders[implode(',', $order)] = true;
    }

    expect(count($orders))->toBeGreaterThan(1);
});

it('shows the correct option at every key over 200 drawn questions', function (int $count) {
    $options = optionOrderOptions($count, 2);
    $keys = [];

    foreach (range(1, 200) as $i) {
        $runQuestionId = learningTestUlid("draw-{$count}-{$i}");
        $key = OptionOrder::keyOf($runQuestionId, $options, $options[1]['id']);
        $keys[$key] = true;

        expect(OptionOrder::at($runQuestionId, $options, $key))->toBe($options[1]);
    }

    ksort($keys);

    expect(array_keys($keys))->toBe(range(1, $count));
})->with([2, 3, 4]);

it('maps keys outside the options to nothing', function () {
    $runQuestionId = learningTestUlid('run-question-x');
    $options = optionOrderOptions(3);

    expect(OptionOrder::at($runQuestionId, $options, 0))->toBeNull()
        ->and(OptionOrder::at($runQuestionId, $options, 4))->toBeNull()
        ->and(OptionOrder::keyOf($runQuestionId, $options, learningTestUlid('another-option')))->toBeNull()
        ->and(OptionOrder::order($runQuestionId, []))->toBe([]);
});

it('breaks a hash tie by position', function () {
    $options = [['id' => 'same', 'position' => 2], ['id' => 'same', 'position' => 1]];

    expect(array_column(OptionOrder::order('q', $options), 'position'))->toBe([1, 2]);
});
