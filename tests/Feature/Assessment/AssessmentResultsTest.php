<?php

/*
| The results of a class check (Phase 5, T12, spec §5.6 Results; D-213,
| D-217, D-226, D-227): participation per status, per-item counts
| (`answered` never counts a paper "no answer"), letters and wrong numbers
| with the misconception behind them, the children per misconception in
| roll order, roster children only (a child who moved away disappears),
| matched by the child's user id, voided items with zero counts, no
| averages, 409 on drafts and cancelled checks, names from the current
| curriculum edition, and the audit row.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Content\Models\ContentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5AR_STAFF_MISCONCEPTION = ['learning_misconception_id', 'key', 'title', 'teacher_tip', 'learner_title', 'lang', 'learning_concept_id'];

const P5AR_RESULTS = [
    'assessment' => [
        'id', 'title', 'delivery', 'status', 'phase', 'opens_on', 'closes_on', 'item_count',
        'participation' => ['not_started', 'in_progress', 'submitted', 'ended_unsubmitted', 'not_entered', 'entered', 'absent'],
        'created_by' => ['display_name'], 'updated_at',
    ],
    'roster_count',
    'participation' => ['not_started', 'in_progress', 'submitted', 'ended_unsubmitted', 'not_entered', 'entered', 'absent'],
    'items' => ['*' => ['item_id', 'position', 'voided', 'type', 'prompt', 'lang', 'concept' => ['name', 'lang'], 'answered', 'correct', 'no_answer', 'letters', 'wrong_numbers']],
    'misconceptions' => ['*' => ['misconception' => P5AR_STAFF_MISCONCEPTION, 'enrollment_ids']],
    'children' => ['*' => ['student' => ['enrollment_id', 'display_name', 'roll_number'], 'status', 'result']],
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld(4);
    $this->results = fn (string $id) => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$id.'/results'));
});

/**
 * An in-app check of q0 (choice: B → m1), q2 (number: 7 → m2) and q3
 * (blank: B → m1), with child 1 handed in (B, 7, A), child 2 open (A, 13),
 * child 3 not started and child 4 answered and then moved away.
 *
 * @param  array<string, mixed>  $w
 */
function p5arInApp(array $w): Assessment
{
    $check = p5aPublished($w, ['closes_on' => '2026-10-21'], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    [$choice, $number, $blank] = p5aItems($check);
    $wrong = fn ($question) => ['option_id' => p5aOption($question, 2)->id, 'is_correct' => false];

    $first = p5AttemptFor($check, $w['enrollments'][0], ['status' => 'submitted', 'submitted_at' => learningStamp()]);
    p5AnswerFor($first, $choice, $wrong($w['q'][0]));
    p5AnswerFor($first, $number, ['number_value' => 7, 'is_correct' => false]);
    p5AnswerFor($first, $blank);

    $second = p5AttemptFor($check, $w['enrollments'][1]);
    p5AnswerFor($second, $choice);
    p5AnswerFor($second, $number, ['number_value' => 13, 'is_correct' => false]);

    $fourth = p5AttemptFor($check, $w['enrollments'][3], ['status' => 'submitted', 'submitted_at' => learningStamp()]);
    p5AnswerFor($fourth, $choice, $wrong($w['q'][0]));
    p5aMove($w['enrollments'][3], sectionFor($w['class'], $w['admin'], 'খ'), $w['admin']);

    return $check;
}

it('presents per-item letters, wrong numbers, misconceptions and the children in roll order', function () {
    $check = p5arInApp($this->w);
    [$choice, $number, $blank] = p5aItems($check);
    $m1 = $this->w['catalogue']['m1']->learning_misconception_id;
    $m2 = $this->w['catalogue']['m2']->learning_misconception_id;
    $e = array_map(fn ($enrollment) => $enrollment->id, $this->w['enrollments']);

    $data = ($this->results)($check->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJsonStructure(['data' => P5AR_RESULTS])->json('data');

    expect($data['roster_count'])->toBe(3)
        ->and($data['participation'])->toBe(['not_started' => 1, 'in_progress' => 1, 'submitted' => 1, 'ended_unsubmitted' => 0, 'not_entered' => 0, 'entered' => 0, 'absent' => 0])
        ->and(array_map(fn (array $child): array => [$child['student']['enrollment_id'], $child['status'], $child['result']], $data['children']))->toBe([
            [$e[0], 'submitted', ['correct' => 1, 'answered' => 3, 'total' => 3]],
            [$e[1], 'in_progress', ['correct' => 1, 'answered' => 2, 'total' => 3]],
            [$e[2], 'not_started', null],
        ]);

    [$first, $second, $third] = $data['items'];
    expect($first)->toMatchArray(['item_id' => $choice->id, 'position' => 1, 'voided' => false, 'type' => 'choice', 'answered' => 2, 'correct' => 1, 'no_answer' => 0, 'wrong_numbers' => []])
        ->and(array_map(fn (array $letter): array => [$letter['letter'], $letter['is_correct'], $letter['chosen'], $letter['misconception']['learning_misconception_id'] ?? null], $first['letters']))
        ->toBe([['A', true, 1, null], ['B', false, 1, $m1]])
        ->and($second)->toMatchArray(['type' => 'number', 'answered' => 2, 'correct' => 0, 'letters' => []])
        ->and(array_map(fn (array $wrong): array => [$wrong['value'], $wrong['count'], $wrong['misconception']['learning_misconception_id'] ?? null], $second['wrong_numbers']))
        ->toBe([[7, 1, $m2], [13, 1, null]])
        ->and($third)->toMatchArray(['type' => 'blank', 'answered' => 1, 'correct' => 1])
        ->and(array_column($third['letters'], 'chosen'))->toBe([1, 0])
        ->and($first['letters'][1]['misconception'])->toBe([
            'learning_misconception_id' => $m1, 'key' => 'p5_m1', 'title' => 'পরীক্ষামূলক ভুল ক', 'teacher_tip' => 'পরীক্ষামূলক শিক্ষক পরামর্শ',
            'learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'lang' => 'bn', 'learning_concept_id' => $this->w['outline']['concepts']['first']->id,
        ]);

    // The child who moved away (and hit m1) is not named anywhere.
    expect(array_map(fn (array $entry): array => [$entry['misconception']['learning_misconception_id'], $entry['enrollment_ids']], $data['misconceptions']))
        ->toBe([[$m1, [$e[0]]], [$m2, [$e[0]]]])
        ->and(str_contains((string) json_encode($data), $e[3]))->toBeFalse();

    foreach (p5aKeys($data) as $key) {
        expect($key)->not->toBeIn(['average', 'percent', 'percentage', 'share', 'rank', 'score', 'student_user_id']);
    }

    // After the end the open attempt is ended_unsubmitted.
    $this->travelTo('2026-10-22 06:00:00');
    expect(($this->results)($check->id)->assertOk()->json('data.participation'))
        ->toMatchArray(['in_progress' => 0, 'ended_unsubmitted' => 1, 'submitted' => 1]);

    $audit = DB::table('audit_logs')->where('event', 'assessment_results.viewed')->orderBy('id')->get();
    expect($audit)->toHaveCount(2)
        ->and($audit[0]->subject_type)->toBe('assessment')
        ->and($audit[0]->subject_id)->toBe($check->id)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assessment_id' => $check->id, 'assignment_id' => $this->w['assignment']->id, 'student_count' => 3, 'enrollment_ids' => [$e[0], $e[1], $e[2]],
        ]);
});

it('counts paper marks: "no answer" is never answered, and absent children have no result', function () {
    $paper = p5aPublished($this->w, ['delivery' => 'paper'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    [$choice, $number, $blank] = p5aItems($paper);

    $entered = p5SheetFor($this->w, $paper, $this->w['enrollments'][0]);
    p5MarkFor($entered, $choice, ['option_id' => p5aOption($this->w['q'][0], 2)->id, 'is_correct' => false]);
    p5MarkFor($entered, $number);
    p5MarkFor($entered, $blank, ['option_id' => null, 'no_answer' => true, 'is_correct' => false]);
    p5SheetFor($this->w, $paper, $this->w['enrollments'][1], ['status' => 'absent']);

    $data = ($this->results)($paper->id)->assertOk()->assertExactJsonStructure(['data' => P5AR_RESULTS])->json('data');

    expect($data['participation'])->toBe(['not_started' => 0, 'in_progress' => 0, 'submitted' => 0, 'ended_unsubmitted' => 0, 'not_entered' => 2, 'entered' => 1, 'absent' => 1])
        ->and(array_map(fn (array $child): array => [$child['status'], $child['result']], $data['children']))->toBe([
            ['entered', ['correct' => 1, 'answered' => 2, 'total' => 3]],
            ['absent', null],
            ['not_entered', null],
            ['not_entered', null],
        ])
        ->and(array_map(fn (array $item): array => [$item['answered'], $item['correct'], $item['no_answer']], $data['items']))->toBe([[1, 0, 0], [1, 1, 0], [0, 0, 1]])
        ->and($data['misconceptions'][0]['enrollment_ids'])->toBe([$this->w['enrollments'][0]->id]);
});

it('gives voided items zero counts and leaves them out of every total', function () {
    $other = p5QuestionSetFor($this->w, ['choice']);
    $check = p5aPublished($this->w, [], [$this->w['q'][0], $this->w['q'][1], $this->w['q'][2], $other['questions'][0]]);
    $items = p5aItems($check);
    $attempt = p5AttemptFor($check, $this->w['enrollments'][0]);

    foreach ($items as $item) {
        p5AnswerFor($attempt, $item);
    }

    ContentVersion::query()->whereKey($other['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);
    $data = ($this->results)($check->id)->assertOk()->json('data');

    expect($data['items'][3])->toMatchArray(['voided' => true, 'answered' => 0, 'correct' => 0, 'no_answer' => 0])
        ->and(array_column($data['items'][3]['letters'], 'chosen'))->toBe([0, 0])
        ->and($data['children'][0]['result'])->toBe(['correct' => 3, 'answered' => 3, 'total' => 3]);
});

it('answers 409 on a draft or cancelled check, and 404 outside the section', function () {
    $draft = p5AssessmentFor($this->w);
    $cancelled = p5aPublished($this->w, ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $this->w['instructor']->id]);

    ($this->results)($draft->id)->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'draft');
    ($this->results)($cancelled->id)->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'cancelled');
    ($this->results)(newUlid())->assertNotFound();

    $closed = p5aPublished($this->w, ['status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $this->w['instructor']->id]);
    ($this->results)($closed->id)->assertOk()->assertJsonPath('data.assessment.phase', 'closed');

    expect(DB::table('audit_logs')->where('event', 'assessment_results.viewed')->count())->toBe(1);
});

it('names misconceptions from the current curriculum edition: a dropped one shows as null', function () {
    $check = p5arInApp($this->w);
    $edition = curriculumVersionFor($this->w['curriculum'], $this->w['author'], [], $this->w['reviewer']);
    copyOutline($this->w['curriculumVersion'], $edition);
    p5MisconceptionFor($edition, $this->w['outline']['concepts']['first'], 'p5_m1', $this->w['author'], 1, ['title' => 'নতুন সংস্করণের ভুল ক']);
    publishInPlaceOf($edition, $this->w['curriculumVersion'], $this->w['reviewer']);

    $data = ($this->results)($check->id)->assertOk()->json('data');
    $m1 = $this->w['catalogue']['m1']->learning_misconception_id;

    expect($data['items'][0]['letters'][1]['misconception']['title'])->toBe('নতুন সংস্করণের ভুল ক')
        ->and($data['items'][1]['wrong_numbers'][0])->toBe(['value' => 7, 'count' => 1, 'misconception' => null])
        ->and(array_map(fn (array $entry): string => $entry['misconception']['learning_misconception_id'], $data['misconceptions']))->toBe([$m1]);
});
