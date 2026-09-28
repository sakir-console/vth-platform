<?php

/*
| Real lock contention for curriculum writers against vth_platform_test, with
| committed data (CommittedTestData) so a second connection can hold row
| locks or commit competing changes first. The Class 3 catalog inserted by
| the migrations is used; no catalog rows are added.
*/

require_once __DIR__.'/../../Helpers/Curriculum.php';

use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Support\Audit\AuditLog;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

function curriculumRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

function curriculumPath(string $versionId, string $action): string
{
    return "/api/v1/admin/curriculum-versions/{$versionId}/{$action}";
}

it('makes a new draft wait for the curriculum lock, then refuses a second open version', function () {
    actAs($this, $this->author);
    $curriculumId = $this->postJson('/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId('mathematics')])->assertCreated()->json('data.id');
    $payload = ['textbook_edition' => '২০২৭', 'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত']];

    $race = curriculumRace();
    $race->table('curricula')->where('id', $curriculumId)->lockForUpdate()->first();

    $this->postJson("/api/v1/admin/curricula/{$curriculumId}/versions", $payload)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $openId = newUlid();
    $race->table('curriculum_versions')->insert([
        'id' => $openId, 'curriculum_id' => $curriculumId, 'subject_id' => subjectId('mathematics'), 'version_number' => 1, 'status' => 'draft',
        'textbook_edition' => '২০২৭', 'section_term' => 'chapter', 'author_user_id' => $this->author->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $race->commit();

    $this->postJson("/api/v1/admin/curricula/{$curriculumId}/versions", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'curriculum_version.open_exists')
        ->assertJsonPath('open_version_id', $openId);

    expect(CurriculumVersion::query()->where('curriculum_id', $curriculumId)->count())->toBe(1);
});

it('publishes a version once when two reviewers compete', function () {
    $inReview = inReviewVia($this, $this->author);
    $second = curriculumReviewer('second.reviewer@example.com');

    $race = curriculumRace();
    $race->table('curricula')->where('id', $inReview['curriculum']['id'])->lockForUpdate()->first();

    actAs($this, $this->reviewer);
    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->rollBack();

    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->assertJsonPath('data.status', 'published');

    actAs($this, $second);
    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition')
        ->assertJsonPath('status', 'published');

    expect(DB::table('curriculum_version_events')->where('curriculum_version_id', $inReview['id'])->where('event', 'published')->count())->toBe(1)
        ->and(CurriculumVersion::query()->where('curriculum_id', $inReview['curriculum']['id'])->where('status', 'published')->count())->toBe(1);
});

it('lets the first of a publish and a request for changes win', function () {
    // The request for changes commits first: the publish sees a draft.
    $inReview = inReviewVia($this, $this->author);
    $race = curriculumRace();
    $race->table('curriculum_versions')->where('id', $inReview['id'])->lockForUpdate()->first();
    $race->table('curriculum_versions')->where('id', $inReview['id'])->update(['status' => 'draft', 'submitted_at' => null, 'document_sha256' => null, 'version' => $inReview['version'] + 1]);
    $race->table('curriculum_version_events')->insert([
        'id' => newUlid(), 'curriculum_version_id' => $inReview['id'], 'version_author_user_id' => $this->author->id, 'event' => 'changes_requested',
        'from_status' => 'in_review', 'to_status' => 'draft', 'actor_user_id' => $this->reviewer->id, 'message' => 'অনুগ্রহ করে আবার দেখুন।',
    ]);

    actAs($this, $this->reviewer);
    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition')
        ->assertJsonPath('status', 'draft');

    // The publish commits first: the request for changes sees a published version.
    actAs($this, $this->author);
    $resubmitted = $this->postJson(curriculumPath($inReview['id'], 'submit'), ['version' => $inReview['version'] + 1])->assertOk()->json('data');

    actAs($this, $this->reviewer);
    $this->postJson(curriculumPath($inReview['id'], 'publish'), ['version' => $resubmitted['version']])->assertOk();
    $this->postJson(curriculumPath($inReview['id'], 'request-changes'), ['version' => $resubmitted['version'], 'message' => 'অনুগ্রহ করে আবার দেখুন।'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition')
        ->assertJsonPath('status', 'published');
});

it('applies only the first of two saves sent with the same version', function () {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);

    $first = saveVia($this, $draft['id'], $document)->assertOk()->json('data');
    $counts = [
        CurriculumTopic::query()->where('curriculum_version_id', $draft['id'])->count(),
        CurriculumExercise::query()->where('curriculum_version_id', $draft['id'])->count(),
        CurriculumTopic::query()->where('curriculum_version_id', $draft['id'])->orderBy('id')->pluck('lineage_id')->all(),
    ];

    $second = $document;
    $second['chapters'][0]['topics'][] = ['id' => null, 'page_start' => 30, 'page_end' => 31, 'title' => ['bn' => 'অতিরিক্ত বিষয়', 'en' => null], 'exercises' => [], 'concepts' => []];

    saveVia($this, $draft['id'], $second)
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.resource_conflict'), 'code' => 'resource.conflict', 'version' => $first['version']]);

    expect([
        CurriculumTopic::query()->where('curriculum_version_id', $draft['id'])->count(),
        CurriculumExercise::query()->where('curriculum_version_id', $draft['id'])->count(),
        CurriculumTopic::query()->where('curriculum_version_id', $draft['id'])->orderBy('id')->pluck('lineage_id')->all(),
    ])->toBe($counts);
});

it('waits for a registry key another transaction is inserting, then reuses it', function () {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $document['concepts'][] = ['key' => 'test_race_key', 'role' => 'taught', 'level_number' => null, 'name' => ['bn' => 'প্রতিযোগিতার ধারণা', 'en' => null], 'description' => ['bn' => null, 'en' => null]];
    $document['chapters'][0]['topics'][1]['concepts'][] = ['key' => 'test_race_key', 'relation' => 'introduces'];

    $raceId = newUlid();
    $race = curriculumRace();
    $race->table('learning_concepts')->insert([
        'id' => $raceId, 'subject_id' => subjectId('mathematics'), 'key' => 'test_race_key', 'created_by_user_id' => $this->reviewer->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    saveVia($this, $draft['id'], $document)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    expect(CurriculumVersion::query()->findOrFail($draft['id'])->version)->toBe($draft['version'])
        ->and(LearningConcept::query()->where('key', 'like', 'test_%')->count())->toBe(0)
        ->and(DB::table('curriculum_version_concepts')->where('curriculum_version_id', $draft['id'])->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->count())->toBe(0);

    $race->commit();

    $saved = saveVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect(collect($saved['concepts'])->firstWhere('key', 'test_race_key')['learning_concept_id'])->toBe($raceId)
        ->and(LearningConcept::query()->where('key', 'test_race_key')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->where('subject_id', $raceId)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->count())->toBe(3);
});

it('reuses a registry key another transaction commits after the save took its snapshot', function () {
    require_once __DIR__.'/../../Helpers/Race.php';

    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $document['concepts'][] = ['key' => 'test_late_key', 'role' => 'taught', 'level_number' => null, 'name' => ['bn' => 'দেরিতে আসা ধারণা', 'en' => null], 'description' => ['bn' => null, 'en' => null]];
    $document['chapters'][0]['topics'][1]['concepts'][] = ['key' => 'test_late_key', 'relation' => 'introduces'];
    $raceId = newUlid();

    // The other transaction commits the key right after this save looked
    // the keys up, so the save's INSERT IGNORE skips it as a duplicate.
    afterFirstQuery('/from `learning_concepts`/', function () use ($raceId) {
        $race = curriculumRace();
        $race->table('learning_concepts')->insert([
            'id' => $raceId, 'subject_id' => subjectId('mathematics'), 'key' => 'test_late_key', 'created_by_user_id' => $this->reviewer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $race->commit();
    });

    actAs($this, $this->author);
    $saved = saveVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect(collect($saved['concepts'])->firstWhere('key', 'test_late_key')['learning_concept_id'])->toBe($raceId)
        ->and(LearningConcept::query()->where('key', 'test_late_key')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->where('subject_id', $raceId)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'learning_concept.created')->count())->toBe(3);
});
