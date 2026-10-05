<?php

/*
| Curriculum authoring (Phase 3, spec §5.1, §5.4, §6.2 routes 4–15):
| curricula of offerings, drafts that copy the current version with the same
| lineage, the whole-document save applied as a diff keyed by stable ids,
| its structural pre-check and validation, the concept registry and the
| exact response shapes.
*/

require_once __DIR__.'/../../Helpers/Curriculum.php';

use App\Modules\Curriculum\Models\CurriculumChapter;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
});

const SUMMARY_STRUCTURE = ['id', 'version_number', 'status', 'textbook_edition', 'textbook_title' => ['bn', 'en'], 'section_term', 'author' => ['id', 'display_name'], 'is_own', 'submitted_at', 'published_at', 'version'];

const LEVEL_STRUCTURE = ['id', 'key', 'level_number', 'name', 'name_en'];

const SUBJECT_STRUCTURE = ['id', 'key', 'name', 'name_en'];

/**
 * @return array<int|string, mixed>
 */
function versionDetailStructure(bool $published = false): array
{
    return [
        ...SUMMARY_STRUCTURE,
        'curriculum' => ['id', 'level' => LEVEL_STRUCTURE, 'subject' => SUBJECT_STRUCTURE],
        'page_count', 'source_version_id', ...($published ? ['published_by' => ['id', 'display_name']] : ['published_by']), 'document_sha256',
        'chapters' => ['*' => [
            'id', 'lineage_id', 'number', 'page_start', 'page_end', 'title' => ['bn', 'en'],
            'topics' => ['*' => [
                'id', 'lineage_id', 'position', 'page_start', 'page_end', 'title' => ['bn', 'en'],
                'exercises' => ['*' => ['id', 'lineage_id', 'page_number', 'label', 'position']],
                'concepts' => ['*' => ['key', 'relation']],
            ]],
        ]],
        'concepts' => ['*' => ['learning_concept_id', 'key', 'role', 'level_number', 'position', 'name' => ['bn', 'en'], 'description' => ['bn', 'en']]],
        'prerequisites' => ['*' => ['concept', 'requires']],
        // Phase 5 (spec §7.3): the misconception catalogue.
        'misconceptions' => ['*' => ['learning_misconception_id', 'key', 'concept', 'position', 'title' => ['bn', 'en'], 'learner_title' => ['bn', 'en'], 'teacher_tip' => ['bn', 'en'], 'guardian_tip' => ['bn', 'en']]],
        'problems', 'problem_count', 'placement_impact',
        'allowed_actions' => ['save', 'submit', 'request_changes', 'publish', 'discard'],
        'history' => ['entries' => ['*' => ['id', 'event', 'from_status', 'to_status', 'actor' => ['id', 'display_name'], 'message', 'occurred_at']], 'total'],
    ];
}

function savedDocument(object $test, string $versionId, array $document): array
{
    return saveVia($test, $versionId, $document)->assertOk()->json('data');
}

it('lists every catalog offering with its curriculum and the create action', function () {
    actAs($this, $this->author);

    $this->getJson('/api/v1/admin/curricula')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertExactJsonStructure(['data' => ['*' => ['level' => LEVEL_STRUCTURE, 'subject' => SUBJECT_STRUCTURE, 'curriculum', 'allowed_actions' => ['create_curriculum']]]])
        ->assertJsonPath('data.2.subject.key', 'mathematics')
        ->assertJsonPath('data.2.curriculum', null)
        ->assertJsonPath('data.2.allowed_actions.create_curriculum', true);

    $draft = draftVia($this, $this->author);

    $this->getJson('/api/v1/admin/curricula')
        ->assertOk()
        ->assertJsonPath('data.2.curriculum.id', $draft['curriculum']['id'])
        ->assertJsonPath('data.2.curriculum.current_version', null)
        ->assertJsonPath('data.2.curriculum.open_version.id', $draft['id'])
        ->assertJsonPath('data.2.curriculum.open_version.is_own', true)
        ->assertJsonPath('data.2.allowed_actions.create_curriculum', false);

    actAs($this, $this->reviewer);
    $this->getJson('/api/v1/admin/curricula')->assertOk()->assertJsonPath('data.0.allowed_actions.create_curriculum', false);
});

it('creates a curriculum once per offering and refuses reviewers and unknown offerings', function () {
    actAs($this, $this->author);
    $payload = ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId('mathematics')];

    $created = $this->postJson('/api/v1/admin/curricula', $payload)
        ->assertCreated()
        ->assertExactJsonStructure(['data' => [
            'id', 'level' => LEVEL_STRUCTURE, 'subject' => SUBJECT_STRUCTURE, 'current_version', 'open_version', 'versions', 'allowed_actions' => ['create_version'],
        ]])
        ->assertJsonPath('data.allowed_actions.create_version', true)
        ->json('data');

    $this->postJson('/api/v1/admin/curricula', $payload)
        ->assertUnprocessable()
        ->assertExactJson(['message' => __('api.errors.curriculum_duplicate'), 'code' => 'curriculum.duplicate', 'curriculum_id' => $created['id']]);

    $scienceId = newUlid();
    DB::table('subjects')->insert(['id' => $scienceId, 'key' => 'science', 'name' => 'বিজ্ঞান', 'name_en' => 'Science', 'sort_order' => 4, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

    $this->postJson('/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => $scienceId])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'academic_structure.subject_not_offered');

    $this->postJson('/api/v1/admin/curricula', ['academic_level_id' => newUlid(), 'subject_id' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['academic_level_id', 'subject_id']);

    actAs($this, $this->reviewer);
    $this->postJson('/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId('bangla')])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');

    expect(AuditLog::query()->where('event', 'curriculum.created')->count())->toBe(1);
});

it('starts version 1 empty and a later version as a copy with the same lineage', function () {
    $draft = draftVia($this, $this->author);

    expect($draft)
        ->version_number->toBe(1)
        ->status->toBe('draft')
        ->section_term->toBe('chapter')
        ->source_version_id->toBeNull()
        ->chapters->toBe([])
        ->concepts->toBe([])
        ->placement_impact->toBeNull()
        ->and($draft['history']['total'])->toBe(1)
        ->and($draft['history']['entries'][0]['event'])->toBe('created');

    $saved = savedDocument($this, $draft['id'], sampleDocument($draft['version']));
    $submitted = $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved['version']])->assertOk()->json('data');
    actAs($this, $this->reviewer);
    $published = $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/publish", ['version' => $submitted['version']])->assertOk()->json('data');

    $next = draftVia($this, $this->author);

    expect($next['version_number'])->toBe(2)
        ->and($next['source_version_id'])->toBe($published['id'])
        ->and($next['page_count'])->toBe(120)
        ->and($next['placement_impact'])->toBe(['lessons_losing_placement' => 0])
        ->and(array_column($next['chapters'], 'lineage_id'))->toBe(array_column($published['chapters'], 'lineage_id'))
        ->and(array_column($next['chapters'], 'id'))->not->toBe(array_column($published['chapters'], 'id'))
        ->and(array_column($next['chapters'][0]['topics'], 'lineage_id'))->toBe(array_column($published['chapters'][0]['topics'], 'lineage_id'))
        ->and($next['chapters'][0]['topics'][0]['exercises'][0]['lineage_id'])->toBe($published['chapters'][0]['topics'][0]['exercises'][0]['lineage_id'])
        ->and($next['chapters'][0]['topics'][0]['exercises'][0]['id'])->not->toBe($published['chapters'][0]['topics'][0]['exercises'][0]['id'])
        ->and($next['chapters'][0]['title'])->toBe($published['chapters'][0]['title'])
        ->and($next['concepts'])->toBe($published['concepts'])
        ->and($next['prerequisites'])->toBe($published['prerequisites'])
        ->and($next['chapters'][0]['topics'][0]['concepts'])->toBe($published['chapters'][0]['topics'][0]['concepts']);

    $this->postJson("/api/v1/admin/curricula/{$next['curriculum']['id']}/versions", ['textbook_edition' => '২০২৮', 'textbook_title' => ['bn' => 'আরেকটি']])
        ->assertUnprocessable()
        ->assertExactJson(['message' => __('api.errors.curriculum_version_open_exists'), 'code' => 'curriculum_version.open_exists', 'open_version_id' => $next['id']]);
});

it('saves a document and keeps ids and lineage stable across saves, moves and deletes', function () {
    $draft = draftVia($this, $this->author);
    $first = savedDocument($this, $draft['id'], sampleDocument($draft['version']));

    expect($first['version'])->toBe($draft['version'] + 1)
        ->and($first['chapters'])->toHaveCount(1)
        ->and($first['chapters'][0]['topics'][0]['exercises'][0])->toMatchArray(['page_number' => 28, 'label' => '3', 'position' => 1])
        ->and(array_column($first['concepts'], 'key'))->toBe(['test_times_tables', 'test_multiplication', 'test_division'])
        ->and($first['problems'])->toBe([])
        ->and($first['problem_count'])->toBe(0);

    // Unchanged re-save: every id and lineage is kept.
    $again = savedDocument($this, $draft['id'], documentFrom($first));
    expect($again['chapters'])->toBe($first['chapters']);

    // Move topic 2 into a new chapter 5 and move the exercise of topic 1 into
    // topic 2 while topic 1 is deleted by the same save.
    $document = documentFrom($again);
    [$topicOne, $topicTwo] = $document['chapters'][0]['topics'];
    $topicTwo['exercises'][] = $topicOne['exercises'][0];
    $topicTwo['exercises'][0]['page_number'] = 31;
    $topicTwo['concepts'][] = ['key' => 'test_multiplication', 'relation' => 'introduces'];
    $document['chapters'][0]['topics'] = [];
    $document['chapters'][] = ['id' => null, 'number' => 5, 'page_start' => 30, 'page_end' => 40, 'title' => ['bn' => 'পরীক্ষামূলক অধ্যায় ৫', 'en' => null], 'topics' => [$topicTwo]];

    $moved = savedDocument($this, $draft['id'], $document);
    $movedTopic = $moved['chapters'][1]['topics'][0];
    $oldTopicTwo = $again['chapters'][0]['topics'][1];
    $oldExercise = $again['chapters'][0]['topics'][0]['exercises'][0];

    expect($moved['chapters'][0]['id'])->toBe($again['chapters'][0]['id'])
        ->and($moved['chapters'][0]['topics'])->toBe([])
        ->and($movedTopic['id'])->toBe($oldTopicTwo['id'])
        ->and($movedTopic['lineage_id'])->toBe($oldTopicTwo['lineage_id'])
        ->and($movedTopic['position'])->toBe(1)
        ->and($movedTopic['exercises'][0]['id'])->toBe($oldExercise['id'])
        ->and($movedTopic['exercises'][0]['lineage_id'])->toBe($oldExercise['lineage_id'])
        ->and($movedTopic['exercises'][0]['page_number'])->toBe(31)
        ->and(CurriculumTopic::query()->whereKey($again['chapters'][0]['topics'][0]['id'])->exists())->toBeFalse()
        ->and(DB::table('curriculum_topic_translations')->where('curriculum_topic_id', $again['chapters'][0]['topics'][0]['id'])->exists())->toBeFalse()
        ->and(CurriculumChapter::query()->where('curriculum_version_id', $draft['id'])->count())->toBe(2)
        ->and(CurriculumExercise::query()->where('curriculum_version_id', $draft['id'])->count())->toBe(1);

    // Deleting a chapter deletes it with its translations.
    $document = documentFrom($moved);
    array_shift($document['chapters']);
    $trimmed = savedDocument($this, $draft['id'], $document);

    expect($trimmed['chapters'])->toHaveCount(1)
        ->and(DB::table('curriculum_chapter_translations')->where('curriculum_chapter_id', $moved['chapters'][0]['id'])->exists())->toBeFalse();

    expect(AuditLog::query()->where('event', 'curriculum_version.saved')->count())->toBe(4);
});

it('refuses ids of other versions and ids used twice at their path', function () {
    $otherDraft = draftVia($this, $this->author, 'bangla');
    $other = savedDocument($this, $otherDraft['id'], sampleDocument($otherDraft['version']));
    $draft = draftVia($this, $this->author);
    $mine = savedDocument($this, $draft['id'], sampleDocument($draft['version']));

    $foreign = documentFrom($mine);
    $foreign['chapters'][0]['topics'][1]['id'] = $other['chapters'][0]['topics'][1]['id'];
    saveVia($this, $draft['id'], $foreign)->assertUnprocessable()->assertJsonValidationErrors(['chapters.0.topics.1.id']);

    $foreign = documentFrom($mine);
    $foreign['chapters'][0]['id'] = $other['chapters'][0]['id'];
    saveVia($this, $draft['id'], $foreign)->assertUnprocessable()->assertJsonValidationErrors(['chapters.0.id']);

    $twice = documentFrom($mine);
    $twice['chapters'][] = [...$twice['chapters'][0], 'id' => null, 'number' => 5, 'topics' => [$twice['chapters'][0]['topics'][0]]];
    $response = saveVia($this, $draft['id'], $twice)->assertUnprocessable();
    expect(array_keys($response->json('errors')))->toContain('chapters.1.topics.0.id')
        ->not->toContain('chapters.0.topics.0.id')
        ->and($response->json('errors')['chapters.1.topics.0.id'][0])->toBe(__('validation.distinct', ['attribute' => __('curriculum.fields.id')]));

    $twice = documentFrom($mine);
    $twice['chapters'][0]['topics'][1]['exercises'][] = $twice['chapters'][0]['topics'][0]['exercises'][0];
    saveVia($this, $draft['id'], $twice)->assertUnprocessable()->assertOnlyJsonValidationErrors(['chapters.0.topics.1.exercises.0.id']);

    expect(CurriculumVersion::query()->findOrFail($draft['id'])->version)->toBe($mine['version']);
});

it('refuses each collection above its limit at its path before any rule runs', function (string $path, callable $inflate) {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $inflate($document);

    saveVia($this, $draft['id'], $document)->assertUnprocessable()->assertJsonValidationErrors([$path]);
})->with([
    'chapters' => ['chapters', function (array &$d) {
        $d['chapters'] = array_fill(0, 300, $d['chapters'][0]);
    }],
    'topics of a chapter' => ['chapters.0.topics', function (array &$d) {
        $d['chapters'][0]['topics'] = array_fill(0, 500, $d['chapters'][0]['topics'][1]);
    }],
    'exercises of a topic' => ['chapters.0.topics.0.exercises', function (array &$d) {
        $d['chapters'][0]['topics'][0]['exercises'] = array_fill(0, 600, ['id' => null, 'page_number' => 28, 'label' => '1']);
    }],
    'concepts of a topic' => ['chapters.0.topics.0.concepts', function (array &$d) {
        $d['chapters'][0]['topics'][0]['concepts'] = array_fill(0, 200, ['key' => 'test_division', 'relation' => 'practises']);
    }],
    'concepts' => ['concepts', function (array &$d) {
        $d['concepts'] = array_fill(0, 2000, $d['concepts'][0]);
    }],
    'prerequisites' => ['prerequisites', function (array &$d) {
        $d['prerequisites'] = array_fill(0, 4000, $d['prerequisites'][0]);
    }],
    'topics in total' => ['chapters', function (array &$d) {
        $d['chapters'] = array_fill(0, 30, [...$d['chapters'][0], 'topics' => array_fill(0, 14, $d['chapters'][0]['topics'][1])]);
    }],
    'exercises in total' => ['chapters', function (array &$d) {
        $d['chapters'][0]['topics'] = array_fill(0, 20, [...$d['chapters'][0]['topics'][0], 'exercises' => array_fill(0, 60, ['id' => null, 'page_number' => 28, 'label' => '1'])]);
    }],
    'another object' => ['chapters.0.title', function (array &$d) {
        $d['chapters'][0]['title'] = array_fill_keys(array_map(fn ($i) => "k{$i}", range(1, 210)), 'x');
    }],
]);

it('refuses nesting deeper than ten levels and bodies above 4 MiB', function () {
    $draft = draftVia($this, $this->author);
    $deep = sampleDocument($draft['version']);
    $deep['chapters'][0]['topics'][0]['title']['bn'] = [[[[[['too deep']]]]]];

    saveVia($this, $draft['id'], $deep)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['chapters.0.topics.0.title.bn.0.0.0.0']);

    config(['vth.studio.document_max_entries' => 40]);
    saveVia($this, $draft['id'], sampleDocument($draft['version']))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(['document'])
        ->assertJsonPath('errors.document.0', __('curriculum.validation.too_many_entries'));
    config(['vth.studio.document_max_entries' => 50000]);

    $large = sampleDocument($draft['version']);
    $large['textbook_edition'] = str_repeat('ক', 1_500_000);
    $response = saveVia($this, $draft['id'], $large);

    $response->assertStatus(413)->assertJsonPath('code', 'http.error');
});

it('normalises Bengali digits in numbers and labels', function () {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version'], ['page_count' => '১২০']);
    $document['chapters'][0]['page_start'] = '২০';
    $document['chapters'][0]['topics'][0]['exercises'][0] = ['id' => null, 'page_number' => '২৮', 'label' => 'অনুশীলনী  ৩'];

    $saved = savedDocument($this, $draft['id'], $document);

    expect($saved['page_count'])->toBe(120)
        ->and($saved['chapters'][0]['page_start'])->toBe(20)
        ->and($saved['chapters'][0]['topics'][0]['exercises'][0])->toMatchArray(['page_number' => 28, 'label' => 'অনুশীলনী 3']);
});

it('validates fields, limits and prohibited fields', function (callable $change, string $path) {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $change($document);

    saveVia($this, $draft['id'], $document)->assertUnprocessable()->assertJsonValidationErrors([$path]);
})->with([
    'edition too long' => [fn (array &$d) => $d['textbook_edition'] = str_repeat('ক', 41), 'textbook_edition'],
    'unknown section term' => [fn (array &$d) => $d['section_term'] = 'part', 'section_term'],
    'page count 1000' => [fn (array &$d) => $d['page_count'] = 1000, 'page_count'],
    'chapter number 0' => [fn (array &$d) => $d['chapters'][0]['number'] = 0, 'chapters.0.number'],
    'chapter end before start' => [fn (array &$d) => $d['chapters'][0]['page_end'] = 19, 'chapters.0.page_end'],
    'chapter start only' => [fn (array &$d) => $d['chapters'][0]['page_end'] = null, 'chapters.0.page_end'],
    'duplicate chapter number' => [function (array &$d) {
        $d['chapters'][] = [...$d['chapters'][0], 'topics' => []];
    }, 'chapters.1.number'],
    'topic title too long' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['title']['bn'] = str_repeat('ক', 151), 'chapters.0.topics.0.title.bn'],
    'exercise page 0' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['exercises'][0]['page_number'] = 0, 'chapters.0.topics.0.exercises.0.page_number'],
    'exercise label markup' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['exercises'][0]['label'] = '<b>3</b>', 'chapters.0.topics.0.exercises.0.label'],
    'duplicate exercise label' => [function (array &$d) {
        $d['chapters'][0]['topics'][0]['exercises'][] = ['id' => null, 'page_number' => 28, 'label' => '3'];
    }, 'chapters.0.topics.0.exercises.1.label'],
    'bad concept key' => [fn (array &$d) => $d['concepts'][0]['key'] = 'Times-Tables', 'concepts.0.key'],
    'duplicate concept key' => [fn (array &$d) => $d['concepts'][2]['key'] = 'test_multiplication', 'concepts.2.key'],
    'level on a taught concept' => [fn (array &$d) => $d['concepts'][1]['level_number'] = 2, 'concepts.1.level_number'],
    'level 13' => [fn (array &$d) => $d['concepts'][0]['level_number'] = 13, 'concepts.0.level_number'],
    'concept name too long' => [fn (array &$d) => $d['concepts'][0]['name']['bn'] = str_repeat('ক', 121), 'concepts.0.name.bn'],
    'unknown topic concept' => [fn (array &$d) => $d['chapters'][0]['topics'][1]['concepts'][0]['key'] = 'test_unknown', 'chapters.0.topics.1.concepts.0.key'],
    'topic concept twice' => [function (array &$d) {
        $d['chapters'][0]['topics'][1]['concepts'][] = ['key' => 'test_division', 'relation' => 'practises'];
    }, 'chapters.0.topics.1.concepts.1.key'],
    'foundation introduced' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['concepts'][1]['relation'] = 'introduces', 'chapters.0.topics.0.concepts.1.relation'],
    'two introducers' => [function (array &$d) {
        $d['chapters'][0]['topics'][1]['concepts'][] = ['key' => 'test_multiplication', 'relation' => 'introduces'];
    }, 'chapters.0.topics.1.concepts.1.relation'],
    'unknown key in an edge' => [fn (array &$d) => $d['prerequisites'][0]['requires'] = 'test_unknown', 'prerequisites.0.requires'],
    'self edge' => [fn (array &$d) => $d['prerequisites'][0]['requires'] = 'test_division', 'prerequisites.0.requires'],
    'duplicate edge' => [function (array &$d) {
        $d['prerequisites'][] = $d['prerequisites'][0];
    }, 'prerequisites.2.requires'],
    'lineage id sent' => [fn (array &$d) => $d['chapters'][0]['lineage_id'] = newUlid(), 'chapters.0.lineage_id'],
    'lineage id of an exercise' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['exercises'][0]['lineage_id'] = newUlid(), 'chapters.0.topics.0.exercises.0.lineage_id'],
    'status sent' => [fn (array &$d) => $d['status'] = 'published', 'status'],
    'author sent' => [fn (array &$d) => $d['author_user_id'] = newUlid(), 'author_user_id'],
]);

it('refuses a stale version, another author\'s draft and a version in review', function () {
    $draft = draftVia($this, $this->author);
    $saved = savedDocument($this, $draft['id'], sampleDocument($draft['version']));

    saveVia($this, $draft['id'], sampleDocument($draft['version']))
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.resource_conflict'), 'code' => 'resource.conflict', 'version' => $saved['version']]);

    $otherAuthor = curriculumAuthor('other.author@example.com');
    actAs($this, $otherAuthor);
    saveVia($this, $draft['id'], documentFrom($saved))->assertForbidden()->assertJsonPath('code', 'curriculum_version.author_only');

    expect(AuditLog::query()->where('event', 'curriculum_version.refused')->sole()->properties)
        ->toEqual(['curriculum_version_id' => $draft['id'], 'reason_code' => 'author_only']);

    actAs($this, $this->reviewer);
    saveVia($this, $draft['id'], documentFrom($saved))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    actAs($this, $this->author);
    $submitted = $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved['version']])->assertOk()->json('data');
    saveVia($this, $draft['id'], documentFrom($submitted))
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.curriculum_version_invalid_transition'), 'code' => 'curriculum_version.invalid_transition', 'status' => 'in_review']);

    saveVia($this, newUlid(), documentFrom($submitted))->assertNotFound();
});

it('reuses registry concepts by key and drops the links and edges of a removed concept', function () {
    $existing = learningConceptFor('test_multiplication', $this->author);
    $draft = draftVia($this, $this->author);
    $saved = savedDocument($this, $draft['id'], sampleDocument($draft['version']));
    $multiplication = collect($saved['concepts'])->firstWhere('key', 'test_multiplication');

    expect($multiplication['learning_concept_id'])->toBe($existing->id)
        ->and(LearningConcept::query()->where('subject_id', subjectId('mathematics'))->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->pluck('subject_id')->sort()->values()->all())
        ->toBe(LearningConcept::query()->whereKeyNot($existing->id)->pluck('id')->sort()->values()->all());

    $document = documentFrom($saved);
    $document['concepts'] = array_values(array_filter($document['concepts'], fn ($c) => $c['key'] !== 'test_times_tables'));
    $document['chapters'][0]['topics'][0]['concepts'] = [['key' => 'test_multiplication', 'relation' => 'introduces']];
    $document['prerequisites'] = [['concept' => 'test_division', 'requires' => 'test_multiplication']];
    $trimmed = savedDocument($this, $draft['id'], $document);

    expect(array_column($trimmed['concepts'], 'key'))->toBe(['test_multiplication', 'test_division'])
        ->and($trimmed['prerequisites'])->toBe([['concept' => 'test_division', 'requires' => 'test_multiplication']])
        ->and(DB::table('curriculum_version_concepts')->where('curriculum_version_id', $draft['id'])->count())->toBe(2)
        ->and(DB::table('curriculum_topic_concepts')->where('curriculum_version_id', $draft['id'])->count())->toBe(2)
        ->and(LearningConcept::query()->where('key', 'test_times_tables')->exists())->toBeTrue();
});

it('refuses a prerequisite cycle with its keys and writes nothing', function () {
    $draft = draftVia($this, $this->author);
    $saved = savedDocument($this, $draft['id'], sampleDocument($draft['version']));
    $document = documentFrom($saved);
    $document['prerequisites'][] = ['concept' => 'test_times_tables', 'requires' => 'test_division'];

    saveVia($this, $draft['id'], $document)
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => __('api.errors.curriculum_version_prerequisite_cycle'),
            'code' => 'curriculum_version.prerequisite_cycle',
            'cycle' => ['test_division', 'test_multiplication', 'test_times_tables', 'test_division'],
        ]);

    expect(CurriculumVersion::query()->findOrFail($draft['id'])->version)->toBe($saved['version'])
        ->and(DB::table('curriculum_concept_prerequisites')->where('curriculum_version_id', $draft['id'])->count())->toBe(2);
});

it('answers the exact version shapes, with draft problems and a history of ten', function () {
    $draft = draftVia($this, $this->author);

    $this->getJson("/api/v1/admin/curriculum-versions/{$draft['id']}")
        ->assertOk()
        ->assertExactJsonStructure(['data' => versionDetailStructure()])
        ->assertJsonPath('data.problems', [['code' => 'no_chapters'], ['code' => 'no_taught_concepts']])
        ->assertJsonPath('data.problem_count', 2)
        ->assertJsonPath('data.allowed_actions', ['save' => true, 'submit' => true, 'request_changes' => false, 'publish' => false, 'discard' => true]);

    $saved = savedDocument($this, $draft['id'], sampleDocument($draft['version']));

    for ($i = 0; $i < 6; $i++) {
        $saved = $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved['version']])->assertOk()->json('data');
        actAs($this, $this->reviewer);
        $saved = $this->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/request-changes", ['version' => $saved['version'], 'message' => 'অনুগ্রহ করে অধ্যায়টি আবার দেখুন।'])->assertOk()->json('data');
        actAs($this, $this->author);
    }

    $detail = $this->getJson("/api/v1/admin/curriculum-versions/{$draft['id']}")->assertOk()->assertExactJsonStructure(['data' => versionDetailStructure()])->json('data');

    expect($detail['history']['total'])->toBe(13)
        ->and($detail['history']['entries'])->toHaveCount(10)
        ->and($detail['history']['entries'][0]['event'])->toBe('changes_requested')
        ->and($detail['history']['entries'][0]['message'])->toBe('অনুগ্রহ করে অধ্যায়টি আবার দেখুন।');

    $this->getJson("/api/v1/admin/curriculum-versions/{$draft['id']}/events?per_page=5")
        ->assertOk()
        ->assertExactJsonStructure([
            'data' => ['*' => ['id', 'event', 'from_status', 'to_status', 'actor' => ['id', 'display_name'], 'message', 'occurred_at']],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
        ])
        ->assertJsonPath('meta.total', 13)
        ->assertJsonPath('data.0.event', 'changes_requested')
        ->assertJsonPath('data.1.event', 'submitted')
        ->assertJsonPath('data.4.event', 'changes_requested');

    $this->getJson("/api/v1/admin/curricula/{$draft['curriculum']['id']}")
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'id', 'level' => LEVEL_STRUCTURE, 'subject' => SUBJECT_STRUCTURE, 'current_version', 'open_version' => SUMMARY_STRUCTURE,
            'versions' => ['*' => SUMMARY_STRUCTURE], 'allowed_actions' => ['create_version'],
        ]])
        ->assertJsonPath('data.allowed_actions.create_version', false);

    $this->getJson('/api/v1/admin/curricula/'.newUlid())->assertNotFound();
    $this->getJson('/api/v1/admin/curriculum-versions/'.newUlid())->assertNotFound();
    $this->getJson('/api/v1/admin/curriculum-versions/'.newUlid().'/events')->assertNotFound();
});

it('lets a Global Admin read curricula but not write them', function () {
    $draft = draftVia($this, $this->author);
    actAs($this, globalAdmin());

    $this->getJson('/api/v1/admin/curricula')->assertOk();
    $this->getJson("/api/v1/admin/curriculum-versions/{$draft['id']}")
        ->assertOk()
        ->assertJsonPath('data.is_own', false)
        ->assertJsonPath('data.allowed_actions', ['save' => false, 'submit' => false, 'request_changes' => false, 'publish' => false, 'discard' => false]);
    $this->postJson("/api/v1/admin/curricula/{$draft['curriculum']['id']}/versions", ['textbook_edition' => '১', 'textbook_title' => ['bn' => 'ক']])->assertForbidden();
});

it('lists the concept registry of a subject with a key filter', function () {
    foreach (['test_alpha', 'test_beta', 'other_gamma'] as $key) {
        learningConceptFor($key, $this->author);
    }

    learningConceptFor('test_letters', $this->author, 'bangla');
    actAs($this, $this->reviewer);

    $this->getJson('/api/v1/admin/learning-concepts?subject_id='.subjectId('mathematics'))
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => ['id', 'key', 'created_at']], 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to']])
        ->assertJsonPath('data.*.key', ['other_gamma', 'test_alpha', 'test_beta']);

    $this->getJson('/api/v1/admin/learning-concepts?subject_id='.subjectId('mathematics').'&q=test_')
        ->assertOk()
        ->assertJsonPath('data.*.key', ['test_alpha', 'test_beta']);

    $this->getJson('/api/v1/admin/learning-concepts')->assertUnprocessable()->assertJsonValidationErrors(['subject_id']);
});
