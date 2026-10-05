<?php

/*
| The teacher's question bank (Phase 5, T4, spec §5.6 Question bank, §7.4;
| D-203, D-207, D-227): only the questions of question sets placed under
| the class subject's current curriculum version, the filters (`paper_only`
| takes 0 or 1 only), the answer keys and links for staff,
| `used_in_ended_checks` (ended or closed in-app checks of this institute
| only), pagination and a fixed number of queries.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5QB_QUESTION = [
    'question_id', 'lineage_id', 'content_id', 'content_version_id', 'content_title', 'lang', 'type', 'prompt', 'explanation', 'hint',
    'sentence', 'concept' => ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number'], 'topic' => ['lineage_id', 'title', 'lang'],
    'options', 'items', 'number_answer', 'wrong_numbers', 'markable_on_paper', 'used_in_ended_checks',
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    $this->bank = fn (string $query = '') => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/question-bank'.$query));
});

it('lists only the questions of question sets placed under the current version, with keys and links', function () {
    // Not in the bank: the lesson's questions, a practice set, a draft question set.
    checkQuestionFor($this->w['version'], 'choice', 1, $this->w['outline']['concepts']['first']);
    $practice = p5PracticeVersionFor($this->w, $this->w['catalogue']['m1']);
    checkQuestionFor($practice, 'choice', 1, $this->w['outline']['concepts']['first']);
    $draft = contentFor($this->w['curriculum'], $this->w['author'], ContentAnchor::Topic, ContentKind::QuestionSet);
    $draftVersion = contentVersionFor($draft, $this->w['curriculumVersion'], $this->w['author'], $this->w['outline']['topics'][0], ['status' => ContentVersionStatus::Draft]);
    contentConceptFor($draftVersion, $this->w['outline']['concepts']['first']);
    checkQuestionFor($draftVersion, 'choice', 1, $this->w['outline']['concepts']['first']);

    $page = ($this->bank)()
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure([
            'data' => ['*' => P5QB_QUESTION],
            'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
            'curriculum_available',
            'filters' => [
                'topics' => ['*' => ['lineage_id', 'title', 'lang']],
                'concepts' => ['*' => ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number']],
                'misconceptions' => ['*' => ['learning_misconception_id', 'key', 'title', 'teacher_tip', 'learner_title', 'lang', 'learning_concept_id']],
            ],
        ])
        ->json();

    $q = $this->w['q'];
    $m1 = $this->w['catalogue']['m1']->learning_misconception_id;
    $m2 = $this->w['catalogue']['m2']->learning_misconception_id;

    expect(array_column($page['data'], 'question_id'))->toBe([$q[0]->id, $q[1]->id, $q[2]->id, $q[3]->id])
        ->and($page['curriculum_available'])->toBeTrue()
        ->and($page['meta'])->toBe(['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 4, 'from' => 1, 'to' => 4])
        ->and(array_column($page['filters']['misconceptions'], 'learning_misconception_id'))->toBe([$m1, $m2])
        ->and(array_column($page['filters']['topics'], 'lineage_id'))->toBe([$this->w['outline']['topics'][0]->lineage_id])
        ->and($page['data'][0]['options'][0])->toBe(['letter' => 'A', 'text' => 'উত্তর 1', 'is_correct' => true, 'misconception' => null])
        ->and($page['data'][0]['options'][1]['misconception']['learning_misconception_id'])->toBe($m1)
        ->and($page['data'][2])->toMatchArray(['type' => 'number', 'number_answer' => 12, 'markable_on_paper' => true, 'used_in_ended_checks' => 0])
        ->and($page['data'][2]['wrong_numbers'][0]['value'])->toBe(7)
        ->and($page['data'][2]['wrong_numbers'][0]['misconception']['learning_misconception_id'])->toBe($m2)
        ->and($page['data'][3]['sentence'])->not->toBeNull()
        ->and($page['data'][0]['topic']['lineage_id'])->toBe($this->w['outline']['topics'][0]->lineage_id);
});

it('filters by topic, concept, misconception, type and paper_only=1', function () {
    $arranged = p5QuestionSetFor($this->w, ['order', 'match'], $this->w['outline']['concepts']['second']);
    $ids = fn (string $query): array => array_column(($this->bank)($query)->assertOk()->json('data'), 'question_id');
    $q = $this->w['q'];

    expect($ids(''))->toHaveCount(6)
        ->and($ids('?paper_only=1'))->toBe([$q[0]->id, $q[1]->id, $q[2]->id, $q[3]->id])
        ->and($ids('?paper_only=0'))->toHaveCount(6)
        ->and($ids('?type=number'))->toBe([$q[2]->id])
        ->and($ids('?learning_concept_id='.$this->w['outline']['concepts']['second']->id))->toBe(array_map(fn ($question) => $question->id, $arranged['questions']))
        ->and($ids('?learning_misconception_id='.$this->w['catalogue']['m1']->learning_misconception_id))->toBe([$q[0]->id, $q[3]->id])
        ->and($ids('?topic_lineage_id='.$this->w['outline']['topics'][0]->lineage_id))->toHaveCount(6)
        ->and($ids('?topic_lineage_id='.newUlid()))->toBe([]);

    foreach (['paper_only=true', 'paper_only=yes', 'paper_only=2'] as $query) {
        ($this->bank)('?'.$query)->assertStatus(422)->assertJsonValidationErrors(['paper_only']);
    }

    ($this->bank)('?type=essay')->assertStatus(422)->assertJsonValidationErrors(['type']);
    ($this->bank)('?learning_concept_id=x')->assertStatus(422)->assertJsonValidationErrors(['learning_concept_id']);
    ($this->bank)('?sort=type&order=desc')->assertStatus(422)->assertJsonValidationErrors(['sort', 'order']);
});

it('paginates the bank', function () {
    $page = ($this->bank)('?per_page=3&page=2')->assertOk()->json();
    expect(array_column($page['data'], 'question_id'))->toBe([$this->w['q'][3]->id])
        ->and($page['meta'])->toBe(['current_page' => 2, 'last_page' => 2, 'per_page' => 3, 'total' => 4, 'from' => 4, 'to' => 4]);

    $empty = ($this->bank)('?page=5')->assertOk()->json();
    expect($empty['data'])->toBe([])
        ->and($empty['meta'])->toMatchArray(['current_page' => 5, 'from' => null, 'to' => null]);

    ($this->bank)('?per_page=51')->assertStatus(422)->assertJsonValidationErrors(['per_page']);
    ($this->bank)('?page=0')->assertStatus(422)->assertJsonValidationErrors(['page']);
});

it('counts ended or closed in-app checks of this institute that used a lineage', function () {
    // The world's own four questions (another world of the same curriculum adds its set to the bank).
    $used = function (): array {
        $byId = array_column(($this->bank)()->assertOk()->json('data'), 'used_in_ended_checks', 'question_id');

        return array_map(fn ($question): int => $byId[$question->id], $this->w['q']);
    };
    expect($used())->toBe([0, 0, 0, 0]);

    // An open check, a paper check that ended and a draft never count.
    p5aPublished($this->w, ['closes_on' => '2026-10-21']);
    p5aPublished($this->w, ['delivery' => 'paper', 'opens_on' => '2026-10-10', 'closes_on' => '2026-10-12']);
    $draft = p5AssessmentFor($this->w);
    p5ItemFor($draft, $this->w['q'][0]);
    expect($used())->toBe([0, 0, 0, 0]);

    // An in-app check that ended, and one closed early.
    p5aPublished($this->w, ['opens_on' => '2026-10-10', 'closes_on' => '2026-10-12'], [$this->w['q'][0], $this->w['q'][1], $this->w['q'][2]]);
    p5aPublished($this->w, ['status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $this->w['instructor']->id], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    expect($used())->toBe([2, 1, 2, 1]);

    // Another institute's ended check of the same curriculum never counts.
    $other = p5aWorld(1, '01811111156', '055556', '01977777756', 'sp5other', ['outline' => $this->w['outline'], 'catalogue' => $this->w['catalogue']], $this->w['author'], $this->w['reviewer']);
    p5aPublished($other, ['opens_on' => '2026-10-10', 'closes_on' => '2026-10-12'], [$this->w['q'][0], $this->w['q'][1], $this->w['q'][3]]);
    expect($used())->toBe([2, 1, 2, 1]);
});

it('runs the same number of queries for one question set and for five', function () {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        ($this->bank)()->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $one = $count();

    foreach (range(1, 4) as $n) {
        $set = p5QuestionSetFor($this->w, ['choice', 'number']);
        p5LinkFor($set['questions'][1], $this->w['catalogue']['m2'], null, 5);
    }

    p5aPublished($this->w, ['opens_on' => '2026-10-10', 'closes_on' => '2026-10-12']);

    expect($count())->toBe($one);
});

it('answers an empty page when the class subject has no published curriculum', function () {
    $maths = classSubjectFor($this->w['class'], $this->w['admin'], 'mathematics');
    $assignment = assignmentFor($this->w['section'], $maths, $this->w['instructorMembership'], $this->w['admin'], ['status' => InstructorAssignmentStatus::Active]);

    $page = p5aAsInstructor($this, $this->w)->getJson(institutePath($this->w['institute'], '/my-classes/'.$assignment->id.'/question-bank'))->assertOk()->json();
    expect($page)->toMatchArray([
        'data' => [],
        'curriculum_available' => false,
        'filters' => ['topics' => [], 'concepts' => [], 'misconceptions' => []],
    ])
        ->and($page['meta'])->toMatchArray(['total' => 0, 'from' => null, 'to' => null]);
});
