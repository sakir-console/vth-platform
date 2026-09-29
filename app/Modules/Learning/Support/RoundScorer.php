<?php

namespace App\Modules\Learning\Support;

/**
 * Scores a completed check round (C4, D-161, spec §6.4), pure. Per
 * concept, all answers decide the flow (`passed`) and only evidence
 * answers decide mastery (`evidence_passed`, null without evidence). A
 * concept passes iff correct × denominator ≥ answered × numerator (2/3 by
 * default, vth.learning.pass_numerator / pass_denominator); the round
 * passes iff every concept passes.
 */
final class RoundScorer
{
    /**
     * @param  list<array{concept: string, correct: bool, evidence: bool}>  $answers
     * @return array{passed: bool, concepts: array<string, array{answered: int, correct: int, passed: bool, evidence_answered: int, evidence_correct: int, evidence_passed: bool|null}>}
     */
    public static function score(array $answers, int $numerator = 2, int $denominator = 3): array
    {
        $concepts = [];

        foreach ($answers as $answer) {
            $concept = (string) $answer['concept'];
            $concepts[$concept] ??= ['answered' => 0, 'correct' => 0, 'evidence_answered' => 0, 'evidence_correct' => 0];
            $concepts[$concept]['answered']++;
            $concepts[$concept]['correct'] += $answer['correct'] ? 1 : 0;

            if ($answer['evidence']) {
                $concepts[$concept]['evidence_answered']++;
                $concepts[$concept]['evidence_correct'] += $answer['correct'] ? 1 : 0;
            }
        }

        ksort($concepts, SORT_STRING);

        $scored = [];

        foreach ($concepts as $concept => $counts) {
            $scored[$concept] = [
                'answered' => $counts['answered'],
                'correct' => $counts['correct'],
                'passed' => self::passes($counts['correct'], $counts['answered'], $numerator, $denominator),
                'evidence_answered' => $counts['evidence_answered'],
                'evidence_correct' => $counts['evidence_correct'],
                'evidence_passed' => $counts['evidence_answered'] === 0
                    ? null
                    : self::passes($counts['evidence_correct'], $counts['evidence_answered'], $numerator, $denominator),
            ];
        }

        $passed = $scored !== [] && array_reduce($scored, fn (bool $all, array $concept): bool => $all && $concept['passed'], true);

        return ['passed' => $passed, 'concepts' => $scored];
    }

    public static function passes(int $correct, int $answered, int $numerator = 2, int $denominator = 3): bool
    {
        return $answered > 0 && $correct * $denominator >= $answered * $numerator;
    }
}
