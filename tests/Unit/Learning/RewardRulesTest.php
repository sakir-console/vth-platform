<?php

use App\Modules\Learning\Support\RewardRules;

/*
| Stars and badges (D-193, D-194, spec §6.14), pure: every star row and
| badge row, the once-per-reference rules, thresholds reached exactly and
| exceeded, and topic badges.
*/

const P4_AMOUNTS = ['correct_answer' => 1, 'lesson_finished' => 3, 'review_passed' => 2, 'concept_mastered' => 5, 'foundation_fixed' => 3];

/**
 * @param  array<string, mixed>  $overrides
 * @return array{id: string, kind: string, content_id: string, content_kind: string, completed: bool, outcome: string|null, focus_concept_id: string|null}
 */
function rewardRun(array $overrides = []): array
{
    return ['id' => 'run1', 'kind' => 'lesson', 'content_id' => 'content1', 'content_kind' => 'lesson', 'completed' => false, 'outcome' => null, 'focus_concept_id' => null, ...$overrides];
}

/**
 * @param  list<array<string, mixed>>  $stars
 * @return list<string>
 */
function starSummary(array $stars): array
{
    return array_map(fn (array $star): string => "{$star['reason']}:{$star['award_ref']}:{$star['amount']}", $stars);
}

it('awards a correct evidence answer one star, referenced by its question lineage', function () {
    $stars = RewardRules::stars(P4_AMOUNTS, ['id' => 'resp1', 'correct' => true, 'evidence' => true, 'lineage_id' => 'lin1'], rewardRun(), [], null, []);

    expect($stars)->toBe([[
        'reason' => 'correct_answer', 'award_ref' => 'lin1', 'amount' => 1,
        'learning_response_id' => 'resp1', 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => 'lin1',
        'learning_concept_evidence_id' => null, 'learning_concept_id' => null, 'evidence_passed' => null, 'learning_remediation_id' => null,
    ]]);
});

it('awards nothing for a wrong, non-evidence or already starred answer', function (array $response, array $earned) {
    expect(RewardRules::stars(P4_AMOUNTS, $response, rewardRun(), [], null, $earned))->toBe([]);
})->with([
    'a wrong answer' => [['id' => 'r', 'correct' => false, 'evidence' => true, 'lineage_id' => 'lin1'], []],
    'a correct non-evidence answer' => [['id' => 'r', 'correct' => true, 'evidence' => false, 'lineage_id' => 'lin1'], []],
    'a lineage that already earned its star' => [['id' => 'r', 'correct' => true, 'evidence' => true, 'lineage_id' => 'lin1'], ['answer_lineages' => ['lin1']]],
]);

it('awards lesson_finished once per content for a passed or read lesson of kind lesson', function (array $run, array $earned, array $expected) {
    expect(starSummary(RewardRules::stars(P4_AMOUNTS, null, rewardRun($run), [], null, $earned)))->toBe($expected);
})->with([
    'a passed lesson' => [['completed' => true, 'outcome' => 'passed'], [], ['lesson_finished:content1:3']],
    'a read lesson' => [['completed' => true, 'outcome' => 'read'], [], ['lesson_finished:content1:3']],
    'a lesson not yet passed' => [['completed' => true, 'outcome' => 'not_yet'], [], []],
    'a lesson still open' => [['completed' => false, 'outcome' => null], [], []],
    'a second finish of one content' => [['completed' => true, 'outcome' => 'passed'], ['lesson_contents' => ['content1']], []],
    'a refresher opened from the tree' => [['completed' => true, 'outcome' => 'passed', 'content_kind' => 'refresher'], [], []],
    'a walk learn run of a lesson' => [['completed' => true, 'outcome' => 'passed', 'focus_concept_id' => 'c1'], [], ['lesson_finished:content1:3']],
    'a probe' => [['completed' => true, 'outcome' => 'passed', 'kind' => 'probe', 'focus_concept_id' => 'c1'], [], []],
]);

it('writes an answer star before the completion star of the round it closes', function () {
    $stars = RewardRules::stars(P4_AMOUNTS, ['id' => 'resp1', 'correct' => true, 'evidence' => true, 'lineage_id' => 'lin1'], rewardRun(['completed' => true, 'outcome' => 'passed']), [], null, []);

    expect(starSummary($stars))->toBe(['correct_answer:lin1:1', 'lesson_finished:content1:3']);
});

it('awards review_passed only when the focus concept passed on evidence in the round, once per concept and date', function (array $evidence, array $earned, array $expected) {
    $run = rewardRun(['kind' => 'review', 'completed' => true, 'outcome' => 'passed', 'focus_concept_id' => 'c1']);

    expect(starSummary(RewardRules::stars(P4_AMOUNTS, null, $run, $evidence, null, $earned)))->toBe($expected);
})->with([
    'focus evidence passed' => [[['id' => 'ev1', 'concept_id' => 'c1', 'passed' => true, 'from_state' => 'learning', 'to_state' => 'provisional']], [], ['review_passed:run1:2']],
    'focus evidence failed (a flow pass on repeats)' => [[['id' => 'ev1', 'concept_id' => 'c1', 'passed' => false, 'from_state' => 'learning', 'to_state' => 'learning']], [], []],
    'no focus evidence' => [[['id' => 'ev1', 'concept_id' => 'c2', 'passed' => true, 'from_state' => null, 'to_state' => 'provisional']], [], []],
    'a refresher star for the concept already today' => [[['id' => 'ev1', 'concept_id' => 'c1', 'passed' => true, 'from_state' => 'learning', 'to_state' => 'provisional']], ['review_concepts_today' => ['c1']], []],
]);

it('names the focus evidence row on a refresher star', function () {
    $run = rewardRun(['kind' => 'review', 'completed' => true, 'outcome' => 'passed', 'focus_concept_id' => 'c1']);
    $stars = RewardRules::stars(P4_AMOUNTS, null, $run, [['id' => 'ev1', 'concept_id' => 'c1', 'passed' => true, 'from_state' => 'learning', 'to_state' => 'provisional']], null, []);

    expect($stars[0])->toMatchArray(['learning_concept_evidence_id' => 'ev1', 'learning_concept_id' => 'c1', 'evidence_passed' => true, 'learning_response_id' => null]);
});

it('awards concept_mastered the first time a concept becomes mastered, never again after regaining it', function () {
    $evidence = [
        ['id' => 'ev1', 'concept_id' => 'c1', 'passed' => true, 'from_state' => 'provisional', 'to_state' => 'mastered'],
        ['id' => 'ev2', 'concept_id' => 'c2', 'passed' => true, 'from_state' => 'mastered', 'to_state' => 'mastered'],
        ['id' => 'ev3', 'concept_id' => 'c3', 'passed' => true, 'from_state' => null, 'to_state' => 'provisional'],
        ['id' => 'ev4', 'concept_id' => 'c4', 'passed' => true, 'from_state' => 'provisional', 'to_state' => 'mastered'],
    ];

    $stars = RewardRules::stars(P4_AMOUNTS, null, rewardRun(), $evidence, null, ['mastered_concepts' => ['c4']]);

    expect(starSummary($stars))->toBe(['concept_mastered:c1:5'])
        ->and($stars[0])->toMatchArray(['learning_concept_evidence_id' => 'ev1', 'learning_concept_id' => 'c1', 'evidence_passed' => true]);
});

it('awards foundation_fixed once per root concept when the walk ends fixed', function (?array $walk, array $earned, array $expected) {
    expect(starSummary(RewardRules::stars(P4_AMOUNTS, null, rewardRun(), [], $walk, $earned)))->toBe($expected);
})->with([
    'a fixed walk' => [['id' => 'walk1', 'root_concept_id' => 'root1', 'resolution' => 'foundation_fixed'], [], ['foundation_fixed:root1:3']],
    'a walk still active' => [['id' => 'walk1', 'root_concept_id' => 'root1', 'resolution' => null], [], []],
    'a walk ended with the root still hard' => [['id' => 'walk1', 'root_concept_id' => 'root1', 'resolution' => 'root_still_hard'], [], []],
    'no gap found' => [['id' => 'walk1', 'root_concept_id' => 'root1', 'resolution' => 'no_gap_found'], [], []],
    'a second fixed walk for the same root' => [['id' => 'walk2', 'root_concept_id' => 'root1', 'resolution' => 'foundation_fixed'], ['walk_roots' => ['root1']], []],
    'no walk' => [null, [], []],
]);

it('writes every star of one transaction in the pinned order with the configured amounts', function () {
    $amounts = [...P4_AMOUNTS, 'lesson_finished' => 7];
    $run = rewardRun(['completed' => true, 'outcome' => 'passed', 'focus_concept_id' => 'c1']);
    $stars = RewardRules::stars($amounts, ['id' => 'resp1', 'correct' => true, 'evidence' => true, 'lineage_id' => 'lin1'], $run,
        [['id' => 'ev1', 'concept_id' => 'c1', 'passed' => true, 'from_state' => 'provisional', 'to_state' => 'mastered']],
        ['id' => 'walk1', 'root_concept_id' => 'root1', 'resolution' => 'foundation_fixed'], []);

    expect(starSummary($stars))->toBe(['correct_answer:lin1:1', 'lesson_finished:content1:7', 'concept_mastered:c1:5', 'foundation_fixed:root1:3'])
        ->and($stars[3]['learning_remediation_id'])->toBe('walk1')
        ->and(array_column($stars, 'reason'))->toBe(array_values(array_intersect(RewardRules::STAR_ORDER, array_column($stars, 'reason'))));
});

it('awards count badges when a new star of their reason reaches the threshold, exactly or beyond', function (array $counts, array $newReasons, array $earnedKeys, array $expected) {
    $badges = RewardRules::badges($counts, $newReasons, ['keys' => $earnedKeys], [], [], null);

    expect(array_column($badges, 'badge_key'))->toBe($expected);
})->with([
    'the first lesson' => [['lesson_finished' => 1], ['lesson_finished'], [], ['first_lesson']],
    'the fifth lesson' => [['lesson_finished' => 5], ['lesson_finished'], ['first_lesson'], ['lessons_5']],
    'four lessons' => [['lesson_finished' => 4], ['lesson_finished'], ['first_lesson'], []],
    'the twentieth lesson' => [['lesson_finished' => 20], ['lesson_finished'], ['first_lesson', 'lessons_5'], ['lessons_20']],
    'beyond a threshold at the next qualifying event' => [['lesson_finished' => 7], ['lesson_finished'], [], ['first_lesson', 'lessons_5']],
    'a count without a new star of its reason' => [['lesson_finished' => 5], ['correct_answer'], ['first_lesson'], []],
    'the first mastered concept' => [['concept_mastered' => 1], ['concept_mastered'], [], ['first_mastered']],
    'ten mastered concepts' => [['concept_mastered' => 10], ['concept_mastered'], ['first_mastered'], ['mastered_10']],
    'five refreshers' => [['review_passed' => 5], ['review_passed'], [], ['refreshers_5']],
    'four refreshers' => [['review_passed' => 4], ['review_passed'], [], []],
    'the first fixed walk' => [['foundation_fixed' => 1], ['foundation_fixed'], [], ['foundation_fixed']],
    'a second fixed walk' => [['foundation_fixed' => 2], ['foundation_fixed'], ['foundation_fixed'], []],
    'several at once in catalogue order' => [['lesson_finished' => 1, 'concept_mastered' => 1, 'foundation_fixed' => 1], ['lesson_finished', 'concept_mastered', 'foundation_fixed'], [], ['first_lesson', 'first_mastered', 'foundation_fixed']],
]);

it('awards streak badges only on the first study of a day that reaches the streak', function (?array $streak, array $earnedKeys, array $expected) {
    expect(array_column(RewardRules::badges([], [], ['keys' => $earnedKeys], [], [], $streak), 'badge_key'))->toBe($expected);
})->with([
    'a third day' => [['first_study_today' => true, 'current' => 3], [], ['streak_3']],
    'a second day' => [['first_study_today' => true, 'current' => 2], [], []],
    'a third day already counted today' => [['first_study_today' => false, 'current' => 3], [], []],
    'a seventh day' => [['first_study_today' => true, 'current' => 7], ['streak_3'], ['streak_7']],
    'beyond thirty' => [['first_study_today' => true, 'current' => 31], [], ['streak_3', 'streak_7', 'streak_30']],
    'already earned' => [['first_study_today' => true, 'current' => 8], ['streak_3', 'streak_7'], []],
    'no streak facts' => [null, [], []],
]);

it('awards a topic badge when every concept the topic introduces is mastered, once per topic lineage', function () {
    $topics = [
        ['lineage_id' => 'topicA', 'curriculum_version_id' => 'cv1', 'concepts' => ['c1', 'c2']],
        ['lineage_id' => 'topicB', 'curriculum_version_id' => 'cv1', 'concepts' => ['c3', 'c4']],
        ['lineage_id' => 'topicC', 'curriculum_version_id' => 'cv1', 'concepts' => ['c5']],
        ['lineage_id' => 'topicA', 'curriculum_version_id' => 'cv1', 'concepts' => ['c1', 'c2']],
    ];

    $badges = RewardRules::badges([], [], ['topics' => ['topicC']], $topics, ['c1', 'c2', 'c3', 'c5'], null);

    expect($badges)->toBe([['badge_key' => 'topic_mastered', 'instance_key' => 'topicA', 'curriculum_version_id' => 'cv1']]);
});

it('places topic badges at their catalogue position among the others', function () {
    $badges = RewardRules::badges(['concept_mastered' => 1], ['concept_mastered'], [], [['lineage_id' => 'topicA', 'curriculum_version_id' => 'cv1', 'concepts' => ['c1']]], ['c1'], ['first_study_today' => true, 'current' => 3]);

    expect(array_column($badges, 'badge_key'))->toBe(['first_mastered', 'topic_mastered', 'streak_3'])
        ->and(RewardRules::BADGE_ORDER)->toBe(['first_lesson', 'lessons_5', 'lessons_20', 'first_mastered', 'mastered_10', 'topic_mastered', 'foundation_fixed', 'refreshers_5', 'streak_3', 'streak_7', 'streak_30']);
});
