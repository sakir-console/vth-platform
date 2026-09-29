<?php

use App\Modules\Learning\Support\RoundScorer;

/*
| Round scoring (C4, D-161, spec §6.4): per concept 3 × correct ≥ 2 ×
| answered; the round passes when every concept passes; evidence answers
| are counted apart.
*/

/**
 * @return list<array{concept: string, correct: bool, evidence: bool}>
 */
function roundScorerAnswers(string $concept, int $answered, int $correct, bool $evidence = true): array
{
    return array_map(fn (int $i): array => ['concept' => $concept, 'correct' => $i < $correct, 'evidence' => $evidence], range(0, $answered - 1));
}

it('passes a concept iff three times its correct answers reach twice its answers', function (int $answered, int $correct) {
    $score = RoundScorer::score(roundScorerAnswers('c', $answered, $correct));
    $expected = 3 * $correct >= 2 * $answered;

    expect($score['concepts']['c']['passed'])->toBe($expected)
        ->and($score['passed'])->toBe($expected)
        ->and($score['concepts']['c']['answered'])->toBe($answered)
        ->and($score['concepts']['c']['correct'])->toBe($correct)
        ->and(RoundScorer::passes($correct, $answered))->toBe($expected);
})->with(function () {
    foreach (range(1, 6) as $answered) {
        foreach (range(0, $answered) as $correct) {
            yield "{$correct} of {$answered}" => [$answered, $correct];
        }
    }
});

it('pins the familiar cases of the 2/3 rule', function () {
    expect(RoundScorer::passes(2, 3))->toBeTrue()
        ->and(RoundScorer::passes(1, 3))->toBeFalse()
        ->and(RoundScorer::passes(1, 2))->toBeFalse()
        ->and(RoundScorer::passes(2, 2))->toBeTrue()
        ->and(RoundScorer::passes(1, 1))->toBeTrue()
        ->and(RoundScorer::passes(0, 1))->toBeFalse()
        ->and(RoundScorer::passes(0, 0))->toBeFalse()
        ->and(RoundScorer::passes(1, 2, 1, 2))->toBeTrue();
});

it('fails a round when any of its concepts fails', function () {
    $score = RoundScorer::score([...roundScorerAnswers('b', 2, 2), ...roundScorerAnswers('a', 1, 0)]);

    expect($score['passed'])->toBeFalse()
        ->and(array_keys($score['concepts']))->toBe(['a', 'b'])
        ->and($score['concepts']['a']['passed'])->toBeFalse()
        ->and($score['concepts']['b']['passed'])->toBeTrue();

    expect(RoundScorer::score([...roundScorerAnswers('a', 1, 1), ...roundScorerAnswers('b', 2, 2)])['passed'])->toBeTrue();
});

it('counts evidence answers apart and leaves evidence_passed null without them', function () {
    $answers = [
        ['concept' => 'a', 'correct' => true, 'evidence' => false],
        ['concept' => 'a', 'correct' => true, 'evidence' => false],
        ['concept' => 'a', 'correct' => false, 'evidence' => true],
        ['concept' => 'b', 'correct' => true, 'evidence' => false],
    ];

    $score = RoundScorer::score($answers);

    expect($score['passed'])->toBeTrue()
        ->and($score['concepts']['a'])->toBe(['answered' => 3, 'correct' => 2, 'passed' => true, 'evidence_answered' => 1, 'evidence_correct' => 0, 'evidence_passed' => false])
        ->and($score['concepts']['b'])->toBe(['answered' => 1, 'correct' => 1, 'passed' => true, 'evidence_answered' => 0, 'evidence_correct' => 0, 'evidence_passed' => null]);
});

it('never passes an empty round', function () {
    expect(RoundScorer::score([]))->toBe(['passed' => false, 'concepts' => []]);
});
