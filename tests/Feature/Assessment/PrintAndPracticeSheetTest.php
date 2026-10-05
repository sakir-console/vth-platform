<?php

/*
| Printable papers (Phase 5, T16 and T3, spec §5.6 Print and Practice
| sheet; D-209, C10): the question paper carries no answer and the key
| does; options are lettered in authored order; order items and the right
| column of pairs are shuffled, never already solved; voided items are left
| out; no child data; a cancelled check answers 409 and a draft 200; the
| practice sheet of a misconception answers 404 without material or
| outside the current catalogue.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\LearningConcept;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5PP_ITEM = ['position', 'type', 'prompt', 'lang', 'sentence', 'options', 'order_items', 'pairs', 'answer'];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    $this->print = fn (string $id, string $query) => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$id.'/print'.$query));
});

it('prints the question paper without answers and the key with them', function () {
    $arranged = p5QuestionSetFor($this->w, ['order', 'match']);
    $check = p5aPublished($this->w, [], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3], $arranged['questions'][0], $arranged['questions'][1]]);

    $questions = ($this->print)($check->id, '?copy=questions')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => [
            'copy',
            'assessment' => ['id', 'title', 'delivery', 'opens_on'],
            'class' => ['level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'section' => ['name'], 'subject' => ['id', 'key', 'name', 'name_en']],
            'items' => ['*' => P5PP_ITEM],
        ]])
        ->json('data');

    expect($questions['copy'])->toBe('questions')
        ->and(array_column($questions['items'], 'answer'))->toBe([null, null, null, null, null])
        ->and(array_column($questions['items'], 'type'))->toBe(['choice', 'number', 'blank', 'order', 'match'])
        ->and($questions['items'][0]['options'])->toBe([['letter' => 'A', 'text' => 'উত্তর 1'], ['letter' => 'B', 'text' => 'উত্তর 2']])
        ->and($questions['items'][2]['sentence'])->not->toBeNull()
        ->and($questions['class']['section'])->toBe(['name' => 'ক']);

    $key = ($this->print)($check->id, '?copy=key')->assertOk()->json('data');
    expect($key['copy'])->toBe('key')
        ->and($key['items'][0]['answer'])->toBe(['letter' => 'A', 'number' => null, 'order' => null, 'pairs' => null])
        ->and($key['items'][1]['answer'])->toBe(['letter' => null, 'number' => 12, 'order' => null, 'pairs' => null])
        ->and($key['items'][3]['answer']['order'])->toBe(['কার্ড 1', 'কার্ড 2', 'কার্ড 3'])
        ->and($key['items'][3]['order_items'])->not->toBe(['কার্ড 1', 'কার্ড 2', 'কার্ড 3'])
        ->and($key['items'][3]['order_items'])->toEqualCanonicalizing(['কার্ড 1', 'কার্ড 2', 'কার্ড 3'])
        ->and($key['items'][4]['pairs']['left'])->toBe(['কার্ড 1', 'কার্ড 2', 'কার্ড 3'])
        ->and($key['items'][4]['pairs']['right'])->not->toBe(['জোড়া 1', 'জোড়া 2', 'জোড়া 3'])
        ->and($key['items'][4]['answer']['pairs'])->toBe([
            ['left' => 'কার্ড 1', 'right' => 'জোড়া 1'], ['left' => 'কার্ড 2', 'right' => 'জোড়া 2'], ['left' => 'কার্ড 3', 'right' => 'জোড়া 3'],
        ])
        // The shuffle is the same on both copies.
        ->and($key['items'][3]['order_items'])->toBe($questions['items'][3]['order_items']);

    // No child data, and no audit row.
    $body = (string) ($this->print)($check->id, '?copy=key')->getContent();
    foreach ($this->w['enrollments'] as $index => $enrollment) {
        expect(str_contains($body, $enrollment->id))->toBeFalse()
            ->and(str_contains($body, $this->w['students'][$index]->display_name))->toBeFalse();
    }

    expect(DB::table('audit_logs')->where('event', 'like', '%print%')->count())->toBe(0);
});

it('leaves voided items out, prints drafts, and refuses a cancelled check', function () {
    $other = p5QuestionSetFor($this->w, ['choice']);
    $draft = p5AssessmentFor($this->w, ['delivery' => 'paper']);
    foreach ([$this->w['q'][0], $other['questions'][0], $this->w['q'][2]] as $index => $question) {
        p5ItemFor($draft, $question, $index + 1);
    }
    ContentVersion::query()->whereKey($other['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);

    $printed = ($this->print)($draft->id, '?copy=questions')->assertOk()->json('data');
    expect(array_column($printed['items'], 'position'))->toBe([1, 3])
        ->and($printed['assessment'])->toMatchArray(['id' => $draft->id, 'delivery' => 'paper', 'opens_on' => null]);

    $cancelled = p5aPublished($this->w, ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $this->w['instructor']->id]);
    ($this->print)($cancelled->id, '?copy=key')->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'cancelled');

    ($this->print)($draft->id, '')->assertStatus(422)->assertJsonValidationErrors(['copy']);
    ($this->print)($draft->id, '?copy=answers')->assertStatus(422)->assertJsonValidationErrors(['copy']);
    ($this->print)($draft->id, '?copy=key&enrollment_id=x')->assertStatus(422)->assertJsonValidationErrors(['enrollment_id']);
});

it('prints a practice sheet of a misconception with material, with its keys and staff texts', function () {
    $m1 = $this->w['catalogue']['m1'];
    $practice = p5PracticeVersionFor($this->w, $m1);
    $concept = LearningConcept::query()->findOrFail($m1->learning_concept_id);
    foreach ([1, 2, 3] as $position) {
        $question = checkQuestionFor($practice, 'choice', $position, $concept);
        checkOptionFor($question, 1, $position === 2);
        checkOptionFor($question, 2, $position !== 2);
    }

    $path = fn (string $id) => p5aPath($this->w, '/misconceptions/'.$id.'/practice-sheet');
    $sheet = p5aAsInstructor($this, $this->w)->getJson($path(strtoupper($m1->learning_misconception_id)))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => [
            'misconception' => ['learning_misconception_id', 'key', 'title', 'teacher_tip', 'learner_title', 'lang', 'learning_concept_id'],
            'content' => ['content_id', 'title', 'lang'],
            'questions' => ['*' => P5PP_ITEM],
        ]])
        ->json('data');

    expect($sheet['misconception'])->toMatchArray(['learning_misconception_id' => $m1->learning_misconception_id, 'title' => 'পরীক্ষামূলক ভুল ক', 'teacher_tip' => 'পরীক্ষামূলক শিক্ষক পরামর্শ'])
        ->and($sheet['content']['content_id'])->toBe($practice->content_id)
        ->and(array_column($sheet['questions'], 'position'))->toBe([1, 2, 3])
        ->and(array_map(fn (array $question): ?string => $question['answer']['letter'], $sheet['questions']))->toBe(['B', 'A', 'B']);

    // No material (m2), a misconception outside the catalogue, a non-ULID.
    p5aAsInstructor($this, $this->w)->getJson($path($this->w['catalogue']['m2']->learning_misconception_id))->assertNotFound();
    p5aAsInstructor($this, $this->w)->getJson($path(newUlid()))->assertNotFound();
    p5aAsInstructor($this, $this->w)->getJson($path('not-a-ulid'))->assertNotFound();
    p5aAsInstructor($this, $this->w)->getJson($path($m1->learning_misconception_id).'?copy=key')->assertStatus(422)->assertJsonValidationErrors(['copy']);

    expect(DB::table('audit_logs')->where('event', 'like', '%practice%')->count())->toBe(0);
});
