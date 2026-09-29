<?php

namespace App\Modules\Learning\Support;

/**
 * Stars and badges (D-193, D-194, spec §6.14), pure. RewardLedger reads
 * the facts under the profile lock and writes what these rules return, in
 * the same transaction as the event that earns them; the uniques of
 * learning_star_events and learning_badge_awards are backstops.
 *
 * Star rows carry the reward columns of learning_star_events (the ledger
 * adds the ids, the run, the subject, the date and the instant); badge
 * rows carry badge_key, instance_key and curriculum_version_id.
 */
final class RewardRules
{
    /** Stars in the order they are written. */
    public const STAR_ORDER = ['correct_answer', 'lesson_finished', 'review_passed', 'concept_mastered', 'foundation_fixed'];

    /** Count badges: key => [star reason counted, threshold], in catalogue order. */
    public const COUNT_BADGES = [
        'first_lesson' => ['lesson_finished', 1],
        'lessons_5' => ['lesson_finished', 5],
        'lessons_20' => ['lesson_finished', 20],
        'first_mastered' => ['concept_mastered', 1],
        'mastered_10' => ['concept_mastered', 10],
        'foundation_fixed' => ['foundation_fixed', 1],
        'refreshers_5' => ['review_passed', 5],
    ];

    /** Streak badges: key => the current streak it needs. */
    public const STREAK_BADGES = ['streak_3' => 3, 'streak_7' => 7, 'streak_30' => 30];

    /** The catalogue order of D-194. */
    public const BADGE_ORDER = ['first_lesson', 'lessons_5', 'lessons_20', 'first_mastered', 'mastered_10', 'topic_mastered',
        'foundation_fixed', 'refreshers_5', 'streak_3', 'streak_7', 'streak_30'];

    /**
     * The stars one learner transaction earns, in STAR_ORDER.
     *
     * @param  array<string, int>  $amounts  vth.learning.rewards
     * @param  array{id: string, correct: bool, evidence: bool, lineage_id: string}|null  $response  the answer written by this transaction (L9), if any
     * @param  array{id: string, kind: string, content_id: string, content_kind: string, completed: bool, outcome: string|null, focus_concept_id: string|null}  $run  `completed` = the run completed in this transaction
     * @param  list<array{id: string, concept_id: string, passed: bool, from_state: string|null, to_state: string}>  $newEvidence  the evidence rows this transaction wrote
     * @param  array{id: string, root_concept_id: string, resolution: string|null}|null  $walk  the run's walk, with its resolution when this transaction ended it
     * @param  array{answer_lineages?: list<string>, lesson_contents?: list<string>, review_concepts_today?: list<string>, mastered_concepts?: list<string>, walk_roots?: list<string>}  $earned  the student's existing stars
     * @return list<array{reason: string, award_ref: string, amount: int, learning_response_id: string|null, response_correct: bool|null, response_evidence: bool|null, response_lineage_id: string|null, learning_concept_evidence_id: string|null, learning_concept_id: string|null, evidence_passed: bool|null, learning_remediation_id: string|null}>
     */
    public static function stars(array $amounts, ?array $response, array $run, array $newEvidence, ?array $walk, array $earned): array
    {
        $stars = [];

        if ($response !== null && $response['correct'] && $response['evidence']
            && ! in_array($response['lineage_id'], $earned['answer_lineages'] ?? [], true)) {
            $stars[] = self::star('correct_answer', $response['lineage_id'], $amounts, [
                'learning_response_id' => $response['id'],
                'response_correct' => true,
                'response_evidence' => true,
                'response_lineage_id' => $response['lineage_id'],
            ]);
        }

        if ($run['completed'] && $run['kind'] === 'lesson' && $run['content_kind'] === 'lesson'
            && in_array($run['outcome'], ['passed', 'read'], true)
            && ! in_array($run['content_id'], $earned['lesson_contents'] ?? [], true)) {
            $stars[] = self::star('lesson_finished', $run['content_id'], $amounts);
        }

        if ($run['completed'] && $run['kind'] === 'review' && $run['outcome'] === 'passed' && $run['focus_concept_id'] !== null
            && ! in_array($run['focus_concept_id'], $earned['review_concepts_today'] ?? [], true)) {
            foreach ($newEvidence as $evidence) {
                if ($evidence['concept_id'] === $run['focus_concept_id'] && $evidence['passed']) {
                    $stars[] = self::star('review_passed', $run['id'], $amounts, [
                        'learning_concept_evidence_id' => $evidence['id'],
                        'learning_concept_id' => $evidence['concept_id'],
                        'evidence_passed' => true,
                    ]);

                    break;
                }
            }
        }

        $mastered = $earned['mastered_concepts'] ?? [];

        foreach ($newEvidence as $evidence) {
            if ($evidence['to_state'] === 'mastered' && $evidence['from_state'] !== 'mastered' && $evidence['passed']
                && ! in_array($evidence['concept_id'], $mastered, true)) {
                $mastered[] = $evidence['concept_id'];
                $stars[] = self::star('concept_mastered', $evidence['concept_id'], $amounts, [
                    'learning_concept_evidence_id' => $evidence['id'],
                    'learning_concept_id' => $evidence['concept_id'],
                    'evidence_passed' => true,
                ]);
            }
        }

        if ($walk !== null && $walk['resolution'] === 'foundation_fixed'
            && ! in_array($walk['root_concept_id'], $earned['walk_roots'] ?? [], true)) {
            $stars[] = self::star('foundation_fixed', $walk['root_concept_id'], $amounts, ['learning_remediation_id' => $walk['id']]);
        }

        return $stars;
    }

    /**
     * The badges one learner transaction earns, in catalogue order. A count
     * badge needs a new star of its reason in this transaction and the
     * count (after it) at or beyond its threshold; a streak badge needs this
     * transaction to have made today a study day for the first time; a
     * topic badge needs a concept mastered in this transaction whose
     * introducing topic has every concept it introduces mastered. Each
     * badge (a topic badge per topic lineage) is awarded once.
     *
     * @param  array<string, int>  $counts  the student's star counts per reason, including this transaction's stars
     * @param  list<string>  $newStarReasons  the reasons of this transaction's stars
     * @param  array{keys?: list<string>, topics?: list<string>}  $earned  the badge keys and topic lineages already earned
     * @param  list<array{lineage_id: string, curriculum_version_id: string, concepts: list<string>}>  $topics  the introducing topics of the concepts mastered in this transaction
     * @param  list<string>  $masteredConcepts  the student's mastered concepts after this transaction
     * @param  array{first_study_today: bool, current: int}|null  $streak
     * @return list<array{badge_key: string, instance_key: string|null, curriculum_version_id: string|null}>
     */
    public static function badges(array $counts, array $newStarReasons, array $earned, array $topics, array $masteredConcepts, ?array $streak): array
    {
        $keys = $earned['keys'] ?? [];
        $earnedTopics = $earned['topics'] ?? [];
        $badges = [];

        foreach (self::BADGE_ORDER as $key) {
            if ($key === 'topic_mastered') {
                foreach ($topics as $topic) {
                    if (in_array($topic['lineage_id'], $earnedTopics, true) || $topic['concepts'] === []
                        || array_diff($topic['concepts'], $masteredConcepts) !== []) {
                        continue;
                    }

                    $earnedTopics[] = $topic['lineage_id'];
                    $badges[] = ['badge_key' => 'topic_mastered', 'instance_key' => $topic['lineage_id'], 'curriculum_version_id' => $topic['curriculum_version_id']];
                }

                continue;
            }

            if (in_array($key, $keys, true)) {
                continue;
            }

            if (isset(self::COUNT_BADGES[$key])) {
                [$reason, $threshold] = self::COUNT_BADGES[$key];

                if (in_array($reason, $newStarReasons, true) && ($counts[$reason] ?? 0) >= $threshold) {
                    $badges[] = ['badge_key' => $key, 'instance_key' => null, 'curriculum_version_id' => null];
                }

                continue;
            }

            if ($streak !== null && $streak['first_study_today'] && $streak['current'] >= self::STREAK_BADGES[$key]) {
                $badges[] = ['badge_key' => $key, 'instance_key' => null, 'curriculum_version_id' => null];
            }
        }

        return $badges;
    }

    /**
     * @param  array<string, int>  $amounts
     * @param  array<string, mixed>  $references
     * @return array{reason: string, award_ref: string, amount: int, learning_response_id: string|null, response_correct: bool|null, response_evidence: bool|null, response_lineage_id: string|null, learning_concept_evidence_id: string|null, learning_concept_id: string|null, evidence_passed: bool|null, learning_remediation_id: string|null}
     */
    private static function star(string $reason, string $reference, array $amounts, array $references = []): array
    {
        return [
            'reason' => $reason,
            'award_ref' => $reference,
            'amount' => (int) ($amounts[$reason] ?? 0),
            'learning_response_id' => $references['learning_response_id'] ?? null,
            'response_correct' => $references['response_correct'] ?? null,
            'response_evidence' => $references['response_evidence'] ?? null,
            'response_lineage_id' => $references['response_lineage_id'] ?? null,
            'learning_concept_evidence_id' => $references['learning_concept_evidence_id'] ?? null,
            'learning_concept_id' => $references['learning_concept_id'] ?? null,
            'evidence_passed' => $references['evidence_passed'] ?? null,
            'learning_remediation_id' => $references['learning_remediation_id'] ?? null,
        ];
    }
}
