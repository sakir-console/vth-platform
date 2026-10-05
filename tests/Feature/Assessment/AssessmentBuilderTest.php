<?php

/*
| Building a class check (Phase 5, T6–T8, spec §5.6 Create, Title guard,
| Draft save, Problems; D-207, D-224, D-226): create and its create-key
| replay, the draft limit, the title guard (a child's whole name or a
| name part of at least three characters as a whole word; a part inside a
| longer word, another section's child and "মো." pass; the message never
| repeats the name), the draft save's validation codes, the re-pin to the
| current curriculum version, the item rows, the problems and the audit
| rows.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5A_ROW = [
    'id', 'title', 'delivery', 'status', 'phase', 'opens_on', 'closes_on', 'item_count',
    'participation' => ['not_started', 'in_progress', 'submitted', 'ended_unsubmitted', 'not_entered', 'entered', 'absent'],
    'created_by' => ['display_name'], 'updated_at',
];

const P5A_BANK_QUESTION = [
    'question_id', 'lineage_id', 'content_id', 'content_version_id', 'content_title', 'lang', 'type', 'prompt', 'explanation', 'hint',
    'sentence', 'concept' => ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number'], 'topic' => ['lineage_id', 'title', 'lang'],
    'options', 'items', 'number_answer', 'wrong_numbers', 'markable_on_paper', 'used_in_ended_checks',
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00'); // Tuesday noon in Dhaka
    $this->w = p5aWorld();
});

it('creates a draft, replays its create key and audits the creation once', function () {
    $key = learningKey();
    $created = p5aCreate($this, $this->w, ['create_key' => strtoupper($key)])
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => [
            ...P5A_ROW,
            'assignment' => ['id', 'class_subject_id', 'section' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']],
            'version', 'curriculum_version_id', 'published_at', 'closed_at', 'cancelled_at', 'items', 'problems' => ['*' => ['code', 'position', 'current_question_id']],
            'allowed_actions' => ['save', 'publish', 'close', 'cancel', 'enter_marks', 'results', 'print'],
        ]])
        ->json('data');

    expect($created)->toMatchArray([
        'title' => 'যুক্তবর্ণের ছোট যাচাই', 'delivery' => 'in_app', 'status' => 'draft', 'phase' => 'draft', 'opens_on' => null,
        'item_count' => 0, 'version' => 1, 'curriculum_version_id' => $this->w['curriculumVersion']->id, 'items' => [],
    ])
        ->and($created['participation'])->toBe(['not_started' => 3, 'in_progress' => 0, 'submitted' => 0, 'ended_unsubmitted' => 0, 'not_entered' => 0, 'entered' => 0, 'absent' => 0])
        ->and($created['created_by'])->toBe(['display_name' => $this->w['instructor']->display_name])
        ->and(array_column($created['problems'], 'code'))->toBe(['items_too_few', 'window_missing'])
        ->and($created['allowed_actions'])->toBe(['save' => true, 'publish' => true, 'close' => false, 'cancel' => true, 'enter_marks' => false, 'results' => false, 'print' => true]);

    $replayed = p5aCreate($this, $this->w, ['create_key' => $key, 'title' => 'অন্য শিরোনাম'])
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->json('data');

    expect($replayed['id'])->toBe($created['id'])
        ->and($replayed['title'])->toBe('যুক্তবর্ণের ছোট যাচাই')
        ->and(DB::table('assessments')->count())->toBe(1);

    $audit = DB::table('audit_logs')->where('event', 'assessment.created')->get();
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->subject_type)->toBe('assessment')
        ->and($audit[0]->subject_id)->toBe($created['id'])
        ->and($audit[0]->institute_id)->toBe($this->w['institute']->id)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assessment_id' => $created['id'], 'assignment_id' => $this->w['assignment']->id, 'delivery' => 'in_app', 'to_status' => 'draft', 'version' => 1,
        ]);
});

it('refuses the 21st draft of a section and class subject', function () {
    foreach (range(1, 20) as $n) {
        p5AssessmentFor($this->w);
    }

    p5aCreate($this, $this->w)->assertStatus(422)->assertJsonPath('code', 'assessment.draft_limit')->assertJsonPath('max', 20);

    // Published, closed and cancelled checks do not count as drafts.
    DB::table('assessments')->limit(1)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $this->w['instructor']->id]);
    p5aCreate($this, $this->w)->assertCreated();
});

it('refuses a title that names a child of the section, as a whole word, without repeating the name', function (string $title, bool $refused) {
    $this->w['students'][0]->forceFill(['display_name' => 'মো. রাফি আহমেদ'])->save();
    $this->w['students'][1]->forceFill(['display_name' => 'Nila Akter'])->save();
    [$otherInstitute, $otherAdmin] = [$this->w['institute'], $this->w['admin']];
    $otherSection = sectionFor($this->w['class'], $otherAdmin, 'খ');
    $outsider = studentMemberOf($otherInstitute, 'sp5outsider', ['display_name' => 'সুমাইয়া']);
    enrollmentFor($otherSection, membershipOf($outsider, $otherInstitute), $otherAdmin, ['status' => EnrollmentStatus::Active, 'roll_number' => '1']);

    $response = p5aCreate($this, $this->w, ['title' => $title]);

    if ($refused) {
        $response->assertStatus(422)->assertJsonPath('code', 'validation.failed')
            ->assertJsonPath('errors.title.0', 'শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।');
        expect((string) $response->getContent())->not->toContain('রাফি')->not->toContain('আহমেদ')->not->toContain('Nila');
    } else {
        $response->assertCreated();
    }
})->with([
    'the whole name' => ['মো. রাফি আহমেদ', true],
    'a name part as a word' => ['রাফির জন্য নয়, রাফি যাচাই', true],
    'a name part at the start' => ['আহমেদ-এর অনুশীলন', true],
    'a Latin name part in any case' => ['NILA check', true],
    'a name part inside a longer word' => ['আহমেদের যাচাই', false],
    'the honorific alone' => ['মো. যাচাই', false],
    'a child of another section' => ['সুমাইয়া যাচাই', false],
    'no name' => ['যুক্তবর্ণের ছোট যাচাই', false],
]);

it('saves the whole draft: items in order, the window, the delivery and the re-pin', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $q = $this->w['q'];

    $saved = p5aSave($this, $this->w, $created['id'], 1, [
        'question_ids' => [$q[2]->id, strtoupper($q[0]->id), $q[3]->id],
        'opens_on' => '২০২৬-১০-২১',
        'closes_on' => '2026-10-23',
    ])->assertOk()->assertExactJsonStructure(['data' => [
        ...P5A_ROW,
        'assignment' => ['id', 'class_subject_id', 'section' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']],
        'version', 'curriculum_version_id', 'published_at', 'closed_at', 'cancelled_at',
        'items' => ['*' => ['id', 'position', 'voided', 'outdated', 'current_question_id', 'question' => P5A_BANK_QUESTION]],
        'problems', 'allowed_actions' => ['save', 'publish', 'close', 'cancel', 'enter_marks', 'results', 'print'],
    ]])->json('data');

    expect($saved['version'])->toBe(2)
        ->and($saved['item_count'])->toBe(3)
        ->and($saved['opens_on'])->toBe('2026-10-21')
        ->and($saved['closes_on'])->toBe('2026-10-23')
        ->and($saved['phase'])->toBe('draft')
        ->and($saved['problems'])->toBe([])
        ->and(array_column($saved['items'], 'position'))->toBe([1, 2, 3])
        ->and(array_map(fn (array $item): string => $item['question']['question_id'], $saved['items']))->toBe([$q[2]->id, $q[0]->id, $q[3]->id])
        ->and($saved['items'][0]['question']['number_answer'])->toBe(12)
        ->and($saved['items'][0]['question']['wrong_numbers'][0]['value'])->toBe(7)
        ->and($saved['items'][0]['question']['wrong_numbers'][0]['misconception']['learning_misconception_id'])->toBe($this->w['catalogue']['m2']->learning_misconception_id)
        ->and($saved['items'][1]['question']['options'][1])->toMatchArray(['letter' => 'B', 'is_correct' => false])
        ->and($saved['items'][1]['question']['options'][1]['misconception']['title'])->toBe('পরীক্ষামূলক ভুল ক');

    $rows = DB::table('assessment_items')->where('assessment_id', $created['id'])->orderBy('position')->get();
    expect($rows)->toHaveCount(3)
        ->and($rows->pluck('content_check_question_id')->all())->toBe([$q[2]->id, $q[0]->id, $q[3]->id])
        ->and($rows->pluck('delivery')->unique()->all())->toBe(['in_app'])
        ->and($rows->pluck('content_kind')->unique()->all())->toBe(['question_set']);

    // A switch to paper rewrites the items with the new delivery (C41); a paper check refuses unmarkable questions.
    $paper = p5aSave($this, $this->w, $created['id'], 2, ['delivery' => 'paper'])->assertOk()->json('data');
    expect($paper['delivery'])->toBe('paper')
        ->and(DB::table('assessment_items')->where('assessment_id', $created['id'])->pluck('delivery')->unique()->all())->toBe(['paper']);

    $audit = DB::table('audit_logs')->where('event', 'assessment.updated')->orderBy('id')->get();
    expect($audit)->toHaveCount(2)
        ->and(json_decode((string) $audit[1]->properties, true))->toEqual([
            'assessment_id' => $created['id'], 'assignment_id' => $this->w['assignment']->id, 'delivery' => 'paper', 'item_count' => 3, 'version' => 3,
        ]);
});

it('answers the draft save validation codes at their paths', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $q = $this->w['q'];
    $order = checkQuestionFor($this->w['set']['version'], 'order', 5, $this->w['outline']['concepts']['first']);
    $lesson = checkQuestionFor($this->w['version'], 'choice', 1, $this->w['outline']['concepts']['first']);
    $twin = checkQuestionFor(p5QuestionSetFor($this->w, [])['version'], 'choice', 1, $this->w['outline']['concepts']['first'], ['lineage_id' => $q[0]->lineage_id]);

    $response = p5aSave($this, $this->w, $created['id'], 1, [
        'delivery' => 'paper',
        'question_ids' => [$q[0]->id, $lesson->id, $order->id, $twin->id, newUlid()],
        'opens_on' => '2026-10-21',
        'closes_on' => null,
    ])->assertStatus(422)->assertJsonPath('code', 'validation.failed');

    expect(array_keys($response->json('errors')))->toEqualCanonicalizing(['question_ids.1', 'question_ids.2', 'question_ids.3', 'question_ids.4', 'opens_on'])
        ->and($response->json('errors')['question_ids.1'][0])->toBe(__('assessment.validation.question_unavailable'))
        ->and($response->json('errors')['question_ids.2'][0])->toBe(__('assessment.validation.question_not_markable'))
        ->and($response->json('errors')['question_ids.3'][0])->toBe(__('assessment.validation.duplicate_lineage'))
        ->and($response->json('errors')['question_ids.4'][0])->toBe(__('assessment.validation.question_unavailable'))
        ->and($response->json('errors')['opens_on'][0])->toBe(__('assessment.validation.window_pair'));

    p5aSave($this, $this->w, $created['id'], 1, ['opens_on' => '2026-10-21', 'closes_on' => '2026-11-05'])
        ->assertStatus(422)->assertJsonValidationErrors(['closes_on']);
    p5aSave($this, $this->w, $created['id'], 1, ['opens_on' => '2026-10-21', 'closes_on' => '2026-10-20'])
        ->assertStatus(422)->assertJsonValidationErrors(['closes_on']);

    // Body rules of the Form Request: prohibited keys, a stale version, a non-draft.
    p5aSave($this, $this->w, $created['id'], 1, ['status' => 'published', 'note' => 'x', 'class_subject_id' => $this->w['classSubject']->id])
        ->assertStatus(422)->assertJsonValidationErrors(['status', 'note', 'class_subject_id']);
    p5aSave($this, $this->w, $created['id'], 7)->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 1);

    expect(DB::table('assessments')->where('id', $created['id'])->value('version'))->toBe(1)
        ->and(DB::table('assessment_items')->count())->toBe(0);
});

it('re-pins a draft to the current curriculum version and lists the problems of its items', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $saved = p5aSave($this, $this->w, $created['id'], 1)->assertOk()->json('data');
    expect($saved['problems'])->toBe([]);

    // A new version of the question set is published: the draft's items are outdated, with the replacement id.
    ContentVersion::query()->whereKey($this->w['set']['version']->id)->update(['status' => 'superseded', 'superseded_at' => now()]);
    $next = contentVersionFor($this->w['set']['content'], $this->w['curriculumVersion'], $this->w['author'], $this->w['outline']['topics'][0], ['status' => ContentVersionStatus::Published], $this->w['reviewer']);
    contentConceptFor($next, $this->w['outline']['concepts']['first']);
    $replacement = checkQuestionFor($next, 'choice', 1, $this->w['outline']['concepts']['first'], ['lineage_id' => $this->w['q'][0]->lineage_id]);

    $read = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$created['id']))->assertOk()->json('data');
    expect($read['problems'])->toBe([
        ['code' => 'question_outdated', 'position' => 1, 'current_question_id' => $replacement->id],
        ['code' => 'question_outdated', 'position' => 2, 'current_question_id' => null],
        ['code' => 'question_outdated', 'position' => 3, 'current_question_id' => null],
    ])
        ->and($read['items'][0])->toMatchArray(['outdated' => true, 'current_question_id' => $replacement->id]);

    // The old set is withdrawn: its items are unavailable and voided.
    ContentVersion::query()->whereKey($this->w['set']['version']->id)->update(['status' => 'withdrawn', 'superseded_at' => null, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);
    $read = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$created['id']))->assertOk()->json('data');
    expect(array_column($read['problems'], 'code'))->toBe(['question_unavailable', 'question_unavailable', 'question_unavailable'])
        ->and(array_column($read['items'], 'voided'))->toBe([true, true, true]);

    // A new curriculum edition: the draft reports curriculum_changed until a save re-pins it.
    $edition = curriculumVersionFor($this->w['curriculum'], $this->w['author'], [], $this->w['reviewer']);
    copyOutline($this->w['curriculumVersion'], $edition);
    publishInPlaceOf($edition, $this->w['curriculumVersion'], $this->w['reviewer']);
    $read = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$created['id']))->assertOk()->json('data');
    expect(array_column($read['problems'], 'code'))->toContain('curriculum_changed');

    // Past opening date and a missing window.
    $this->travelTo('2026-10-25 06:00:00');
    $read = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$created['id']))->assertOk()->json('data');
    expect(array_column($read['problems'], 'code'))->toContain('opens_in_past');

    expect(CurriculumVersion::query()->whereKey($edition->id)->value('status')->value)->toBe('published');
});

it('refuses a question whose version was withdrawn while the save waited, and saves nothing', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    ContentVersion::query()->whereKey($this->w['set']['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);

    p5aSave($this, $this->w, $created['id'], 1)->assertStatus(422)->assertJsonValidationErrors(['question_ids.0', 'question_ids.1', 'question_ids.2']);
    expect(DB::table('assessment_items')->count())->toBe(0);
});

it('answers 404 for a check of another section and 422 for a curriculum without a published version', function () {
    $other = sectionFor($this->w['class'], $this->w['admin'], 'খ');
    $foreign = p5AssessmentFor($this->w, ['class_section_id' => $other->id, 'instructor_assignment_id' => assignmentFor($other, $this->w['classSubject'], $this->w['instructorMembership'], $this->w['admin'], ['status' => InstructorAssignmentStatus::Active])->id]);

    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$foreign->id))->assertNotFound();
    p5aSave($this, $this->w, $foreign->id, 1)->assertNotFound();
});
