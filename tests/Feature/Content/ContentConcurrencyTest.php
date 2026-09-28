<?php

/*
| Real lock contention for lesson and media writers against vth_platform_test
| (spec §5.2, §5.9, §5.11, §5.12, §10.1 B7), with committed data
| (CommittedTestData) so that a second connection can hold row locks or
| commit competing changes first. The Class 3 catalog inserted by the
| migrations is used; no catalog rows are added.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Actions\UploadMediaAsset;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentBlock;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Audit\AuditLog;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
    Storage::fake('content_media');
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

function contentRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

/**
 * Publishes a new, empty curriculum version on the race connection in place
 * of the current one, as a reviewer's publish would, and returns its id.
 */
function racePublishCurriculum(ConnectionInterface $race, mixed $outline, string $authorId, string $reviewerId): string
{
    $id = newUlid();
    $current = $race->table('curriculum_versions')->where('id', $outline['version']->id)->lockForUpdate()->first();
    $race->table('curriculum_versions')->where('id', $current->id)->update(['status' => 'superseded', 'superseded_at' => now(), 'version' => $current->version + 1]);
    $race->table('curriculum_versions')->insert([
        'id' => $id, 'curriculum_id' => $current->curriculum_id, 'subject_id' => $current->subject_id, 'version_number' => $current->version_number + 1,
        'status' => 'published', 'textbook_edition' => '২০২৮', 'section_term' => 'chapter', 'author_user_id' => $authorId,
        'submitted_at' => now(), 'document_sha256' => str_repeat('c', 64), 'published_at' => now(), 'published_by_user_id' => $reviewerId,
        'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

it('makes a lesson publish wait for the curriculum lock, then refuses it once the curriculum moved on', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    $race = contentRace();
    $race->table('curricula')->where('id', $this->outline['curriculum']->id)->lockForUpdate()->first();

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $next = racePublishCurriculum($race, $this->outline, $this->author->id, $this->reviewer->id);
    $race->commit();

    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'content_version.curriculum_outdated')
        ->assertJsonPath('current_curriculum_version_id', $next);

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review')
        ->and(DB::table('content_version_events')->where('content_version_id', $inReview['id'])->where('event', 'published')->exists())->toBeFalse();
});

it('publishes a lesson version once when two reviewers compete', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    $second = curriculumReviewer('second.reviewer@example.com');

    // The first reviewer's publish holds the lesson row; the second waits and gives up.
    $race = contentRace();
    $race->table('contents')->where('id', $inReview['content_id'])->lockForUpdate()->first();

    actAs($this, $second);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->rollBack();

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->assertJsonPath('data.status', 'published');

    actAs($this, $second);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'content_version.invalid_transition')
        ->assertJsonPath('status', 'published');

    expect(DB::table('content_version_events')->where('content_version_id', $inReview['id'])->where('event', 'published')->count())->toBe(1)
        ->and(ContentVersion::query()->where('content_id', $inReview['content_id'])->where('status', 'published')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'content_version.published')->where('subject_id', $inReview['id'])->count())->toBe(1);
});

it('makes create, new version and save wait for the curriculum lock, then pins to the newly published version', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $stillOld = lessonDraftVia($this, $this->author, $this->outline);
    $stillOld = saveLessonVia($this, $stillOld['id'], lessonDocument($stillOld))->assertOk()->json('data');
    $contents = DB::table('contents')->count();

    $race = contentRace();
    $race->table('curricula')->where('id', $this->outline['curriculum']->id)->lockForUpdate()->first();

    actAs($this, $this->author);
    createLessonVia($this, $this->author, $this->outline)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    expect(DB::table('contents')->count())->toBe($contents)
        ->and(ContentVersion::query()->where('content_id', $published['content_id'])->count())->toBe(1)
        ->and(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($draft['version']);

    $race->rollBack();
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);

    actAs($this, $this->author);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');

    expect($saved['curriculum_version']['id'])->toBe($next['version']->id)
        ->and($saved['curriculum_version']['is_current'])->toBeTrue()
        ->and($saved['topic']['id'])->toBe($next['topics'][$this->outline['topics'][1]->lineage_id]->id);

    $refused = $this->postJson(lessonPath($stillOld['id'], 'submit'), ['version' => $stillOld['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->json();

    expect(lessonProblemCodes($refused))->toContain('curriculum_outdated')
        ->and(ContentVersion::query()->findOrFail($stillOld['id'])->status->value)->toBe('draft');
});

it('refuses an author save that races the revocation of the author role', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);

    $race = contentRace();
    $race->table('platform_role_assignments')->where('user_id', $this->author->id)->update(['revoked_at' => now()]);

    actAs($this, $this->author);
    saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    actAs($this, $this->author->refresh());
    saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    expect(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($draft['version'])
        ->and(ContentBlock::query()->where('content_version_id', $draft['id'])->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'content_version.saved')->count())->toBe(0);
});

it('never finalises an upload whose reservation the cleanup holds or removed', function () {
    $real = Storage::disk('content_media');
    $race = null;
    $disk = Mockery::mock($real);
    $disk->shouldReceive('put')->andReturnUsing(function (string $path, string $bytes) use ($real, &$race) {
        // The cleanup locks the stale reservation while the file is written.
        $race = contentRace();
        $race->table('media_assets')->where('storage_path', $path)->lockForUpdate()->first();

        return $real->put($path, $bytes);
    });
    Storage::set('content_media', $disk);

    actAs($this, $this->author);
    $upload = fn () => $this->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('raced.png', pngBytes()), 'label' => 'পরীক্ষার ছবি'], ['Accept' => 'application/json']);

    $upload()->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    // The cleanup then removes the reservation and commits.
    $race->table('media_assets')->where('status', MediaStatus::Uploading->value)->delete();
    $race->commit();

    expect(MediaAsset::query()->count())->toBe(0)
        ->and($real->allFiles())->toBe([])
        ->and(AuditLog::query()->where('event', 'media_asset.uploaded')->count())->toBe(0);

    // A finalised upload is never touched by a later cleanup run.
    Storage::set('content_media', $real);
    $stored = $upload()->assertCreated()->json('data');
    DB::table('media_assets')->where('id', $stored['id'])->update(['created_at' => now()->subDays(3)]);
    touch($real->path(MediaAsset::query()->findOrFail($stored['id'])->storage_path), now()->subDays(3)->getTimestamp());

    $this->artisan('vth:content-media:clean')->assertSuccessful();

    expect(MediaAsset::query()->findOrFail($stored['id'])->status)->toBe(MediaStatus::Stored)
        ->and($real->exists(MediaAsset::query()->findOrFail($stored['id'])->storage_path))->toBeTrue();
});

it('opens one new lesson version when two are requested at once', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $row = DB::table('content_versions')->where('id', $published['id'])->first();
    $raceId = newUlid();

    // The first request holds the lesson row and inserts its draft.
    $race = contentRace();
    $race->table('contents')->where('id', $published['content_id'])->lockForUpdate()->first();
    $race->table('content_versions')->insert([
        'id' => $raceId, 'content_id' => $row->content_id, 'curriculum_id' => $row->curriculum_id, 'anchor' => $row->anchor,
        'curriculum_version_id' => $row->curriculum_version_id, 'curriculum_topic_id' => $row->curriculum_topic_id,
        'curriculum_exercise_id' => $row->curriculum_exercise_id, 'version_number' => 2, 'status' => 'draft',
        'author_user_id' => $this->author->id, 'source_version_id' => $row->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    actAs($this, $this->author);
    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.open_exists')
        ->assertJsonPath('open_version_id', $raceId);

    expect(ContentVersion::query()->where('content_id', $published['content_id'])->count())->toBe(2)
        ->and(ContentVersion::query()->where('content_id', $published['content_id'])->whereIn('status', ['draft', 'in_review'])->pluck('id')->all())->toBe([$raceId]);
});

it('applies only the first of two lesson saves sent with the same version', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $image = mediaAssetFor($this->author, MediaKind::Image);

    // A save waiting for the version row gives up.
    $race = contentRace();
    $race->table('content_versions')->where('id', $draft['id'])->lockForUpdate()->first();
    actAs($this, $this->author);
    saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    $race->rollBack();

    $first = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');
    $counts = [
        ContentBlock::query()->where('content_version_id', $draft['id'])->count(),
        ContentBlock::query()->where('content_version_id', $draft['id'])->orderBy('id')->pluck('lineage_id')->all(),
    ];

    $second = lessonDocument($draft);
    $second['variants']['drawing'] = [blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => null], null, ['decorative' => false], $image->id)];

    saveLessonVia($this, $draft['id'], $second)
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.resource_conflict'), 'code' => 'resource.conflict', 'version' => $first['version']]);

    expect([
        ContentBlock::query()->where('content_version_id', $draft['id'])->count(),
        ContentBlock::query()->where('content_version_id', $draft['id'])->orderBy('id')->pluck('lineage_id')->all(),
    ])->toBe($counts)
        ->and(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($first['version']);
});

it('sees a curriculum publish that commits after the snapshot of a lesson publish or submit', function () {
    require_once __DIR__.'/../../Helpers/Race.php';

    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    $draft = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');
    $next = null;

    // The reviewer's publish of the curriculum commits after the lesson
    // publish took its snapshot (the authority re-check), as it would
    // while the lesson publish waits for the curricula lock.
    afterFirstQuery('/role_permissions/', function () use (&$next) {
        $race = contentRace();
        $next = racePublishCurriculum($race, $this->outline, $this->author->id, $this->reviewer->id);
        $race->commit();
    });

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'content_version.curriculum_outdated')
        ->assertJsonPath('current_curriculum_version_id', $next);

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review')
        ->and(DB::table('content_version_events')->where('content_version_id', $inReview['id'])->where('event', 'published')->exists())->toBeFalse();

    // The draft still pinned to the superseded version cannot be submitted.
    actAs($this, $this->author);
    $refused = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $draft['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->json();

    expect(lessonProblemCodes($refused))->toContain('curriculum_outdated')
        ->and(ContentVersion::query()->findOrFail($draft['id'])->status->value)->toBe('draft');
});

it('answers open_exists when a competing new version commits after the snapshot', function () {
    require_once __DIR__.'/../../Helpers/Race.php';

    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $row = DB::table('content_versions')->where('id', $published['id'])->first();
    $raceId = newUlid();

    // The first request inserts its draft and commits while the second
    // waits for the lesson row, after the second took its snapshot.
    afterFirstQuery('/role_permissions/', function () use ($row, $raceId) {
        $race = contentRace();
        $race->table('contents')->where('id', $row->content_id)->lockForUpdate()->first();
        $race->table('content_versions')->insert([
            'id' => $raceId, 'content_id' => $row->content_id, 'curriculum_id' => $row->curriculum_id, 'anchor' => $row->anchor,
            'curriculum_version_id' => $row->curriculum_version_id, 'curriculum_topic_id' => $row->curriculum_topic_id,
            'curriculum_exercise_id' => $row->curriculum_exercise_id, 'version_number' => 2, 'status' => 'draft',
            'author_user_id' => $this->author->id, 'source_version_id' => $row->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $race->commit();
    });

    actAs($this, $this->author);
    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.open_exists')
        ->assertJsonPath('open_version_id', $raceId);

    expect(ContentVersion::query()->where('content_id', $published['content_id'])->count())->toBe(2);
});

it('serialises media reservations so the library size is never exceeded', function () {
    config(['vth.content.media.max_total_bytes' => 1_000_000]);
    $lock = UploadMediaAsset::quotaLockName();
    $upload = fn () => $this->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('quota.png', pngBytes()), 'label' => 'পরীক্ষার ছবি'], ['Accept' => 'application/json']);

    // Another upload holds the reservation lock: this one waits and gives up.
    $race = DB::connection('race');
    expect((int) $race->selectOne('select get_lock(?, 0) as acquired', [$lock])->acquired)->toBe(1);

    actAs($this, $this->author);
    $upload()->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    // It reserves the rest of the library and releases the lock.
    $race->table('media_assets')->insert([
        'id' => newUlid(), 'kind' => 'image', 'status' => MediaStatus::Uploading->value, 'disk' => 'content_media', 'storage_path' => 'image/'.newUlid(),
        'mime_type' => 'image/webp', 'size_bytes' => 1_000_000, 'sha256' => str_repeat('a', 64),
        'source_sha256' => str_repeat('b', 64), 'width' => 1, 'height' => 1, 'label' => 'সম্পূর্ণ', 'uploaded_by_user_id' => $this->author->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $race->selectOne('select release_lock(?) as released', [$lock]);

    $upload()->assertStatus(503)->assertJsonPath('code', 'media.storage_failed');

    expect(MediaAsset::query()->count())->toBe(1)
        ->and((int) DB::selectOne('select is_free_lock(?) as free', [$lock])->free)->toBe(1);
});
