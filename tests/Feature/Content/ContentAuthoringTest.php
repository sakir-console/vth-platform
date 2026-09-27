<?php

/*
| Lesson authoring (Phase 3, spec §5.2, §5.5, §5.9, §6.1, §6.3 routes 18–21):
| creating lessons against the current curriculum version, whole-document
| saves applied as a diff by block id, stored JSON, the structural
| pre-check, media references, refusals, re-pinning after a republish and
| new versions.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentBlock;
use App\Modules\Content\Models\ContentVersion;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
});

const CONTENT_VERSION_DETAIL = [
    'id', 'content_id', 'version_number', 'status', 'version', 'kind', 'anchor',
    'curriculum' => ['id', 'level', 'subject'],
    'curriculum_version' => ['id', 'version_number', 'textbook_edition', 'is_current'],
    'topic', 'exercise', 'concepts', 'page_start', 'page_end', 'estimated_minutes',
    'title' => ['bn', 'en'], 'summary' => ['bn', 'en'],
    'variants' => ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'],
    'media', 'author' => ['id', 'display_name'], 'is_own', 'source_version_id', 'submitted_at', 'document_sha256',
    'published_at', 'published_by', 'withdrawn_at', 'problems', 'problem_count',
    'allowed_actions' => ['save', 'submit', 'request_changes', 'publish', 'withdraw', 'discard', 'new_version'],
    'versions' => [['id', 'version_number', 'status', 'published_at']],
    'history' => ['entries' => [['id', 'event', 'from_status', 'to_status', 'actor' => ['id', 'display_name'], 'message', 'occurred_at']], 'total'],
];

it('creates a topic lesson pinned to the current curriculum version', function () {
    $topic = $this->outline['topics'][0];
    $body = createLessonVia($this, $this->author, $this->outline)
        ->assertCreated()
        ->assertJsonStructure(['data' => CONTENT_VERSION_DETAIL])
        ->json('data');

    expect($body['status'])->toBe('draft')
        ->and($body['version_number'])->toBe(1)
        ->and($body['version'])->toBe(1)
        ->and($body['kind'])->toBe('lesson')
        ->and($body['anchor'])->toBe('topic')
        ->and($body['curriculum_version'])->toBe(['id' => $this->outline['version']->id, 'version_number' => 1, 'textbook_edition' => '২০২৭', 'is_current' => true])
        ->and($body['topic'])->toBe([
            'id' => $topic->id, 'lineage_id' => $topic->lineage_id, 'chapter_id' => $this->outline['chapter']->id, 'chapter_number' => 1,
            'title' => ['bn' => 'পরীক্ষামূলক বিষয়', 'en' => null], 'page_start' => 2, 'page_end' => 10,
        ])
        ->and($body['exercise'])->toBeNull()
        ->and($body['concepts'])->toBe([['learning_concept_id' => $this->outline['concepts']['first']->id, 'key' => 'test_mathematics_first_idea', 'name' => ['bn' => 'পরীক্ষামূলক ধারণা', 'en' => null]]])
        ->and($body['title'])->toBe(['bn' => 'পরীক্ষামূলক পাঠ', 'en' => null])
        ->and($body['variants'])->toBe(['primary' => [], 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []])
        ->and($body['is_own'])->toBeTrue()
        ->and($body['allowed_actions'])->toBe(['save' => true, 'submit' => true, 'request_changes' => false, 'publish' => false, 'withdraw' => false, 'discard' => true, 'new_version' => false])
        ->and(lessonProblemCodes($body))->toContain('primary_variant_empty')
        ->and($body['history']['total'])->toBe(1)
        ->and($body['history']['entries'][0]['event'])->toBe('created');

    $audit = AuditLog::query()->whereIn('event', ['content.created', 'content_version.created'])->orderBy('id')->get();

    expect($audit->pluck('event')->all())->toBe(['content.created', 'content_version.created'])
        ->and($audit[0]->properties)->toEqual(['content_id' => $body['content_id'], 'curriculum_id' => $this->outline['curriculum']->id, 'kind' => 'lesson', 'topic_id' => $topic->id]);
});

it('creates exercise, concept and refresher lessons', function () {
    $exercise = createLessonVia($this, $this->author, $this->outline, ['curriculum_exercise_id' => $this->outline['exercise']->id])->assertCreated()->json('data');

    expect($exercise['exercise'])->toBe(['id' => $this->outline['exercise']->id, 'lineage_id' => $this->outline['exercise']->lineage_id, 'page_number' => 5, 'label' => '3']);

    $concept = createLessonVia($this, $this->author, $this->outline, [
        'anchor' => 'concept', 'curriculum_topic_id' => null,
        'learning_concept_ids' => [$this->outline['concepts']['foundation']->id, $this->outline['concepts']['second']->id],
    ])->assertCreated()->json('data');

    expect($concept['anchor'])->toBe('concept')
        ->and($concept['topic'])->toBeNull()
        ->and(array_column($concept['concepts'], 'learning_concept_id'))->toEqualCanonicalizing([$this->outline['concepts']['foundation']->id, $this->outline['concepts']['second']->id]);

    $refresher = createLessonVia($this, $this->author, $this->outline, ['kind' => 'refresher', 'title' => ['bn' => 'মনে করি', 'en' => 'Remember']])->assertCreated()->json('data');

    expect($refresher['kind'])->toBe('refresher')
        ->and($refresher['title'])->toBe(['bn' => 'মনে করি', 'en' => 'Remember'])
        ->and(lessonProblemCodes($refresher))->toContain('refresher_minutes_required');
});

it('refuses a lesson for a curriculum without a published version', function () {
    $english = curriculumFor($this->author, 'english');
    curriculumVersionFor($english, $this->author);

    createLessonVia($this, $this->author, [...$this->outline, 'curriculum' => $english])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'curriculum_version.no_published');
});

it('refuses anchors outside the current curriculum version', function (callable $overrides, string $field) {
    $old = $this->outline['version'];
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);
    $otherTopic = $next['topics'][$this->outline['topics'][1]->lineage_id];
    $otherExercise = exerciseFor($otherTopic, 12, '9');
    $foreign = learningConceptFor('test_foreign_idea', $this->author, 'english');
    $context = ['old' => $old, 'next' => $next, 'other_exercise' => $otherExercise, 'foreign' => $foreign, 'new_first_topic' => $next['topics'][$this->outline['topics'][0]->lineage_id]];

    createLessonVia($this, $this->author, $this->outline, $overrides($this->outline, $context))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors([$field]);

    expect(ContentVersion::query()->count())->toBe(0);
})->with([
    'a topic of an older version' => [fn (array $o, array $c) => ['curriculum_topic_id' => $o['topics'][0]->id], 'curriculum_topic_id'],
    'an exercise of another topic' => [fn (array $o, array $c) => ['curriculum_topic_id' => $c['new_first_topic']->id, 'curriculum_exercise_id' => $c['other_exercise']->id, 'learning_concept_ids' => []], 'curriculum_exercise_id'],
    'a concept of another subject' => [fn (array $o, array $c) => ['curriculum_topic_id' => $c['new_first_topic']->id, 'learning_concept_ids' => [$c['foreign']->id]], 'learning_concept_ids.0'],
    'a concept lesson without concepts' => [fn (array $o, array $c) => ['anchor' => 'concept', 'curriculum_topic_id' => null, 'learning_concept_ids' => []], 'learning_concept_ids'],
    'a topic on a concept lesson' => [fn (array $o, array $c) => ['anchor' => 'concept', 'curriculum_topic_id' => $c['new_first_topic']->id], 'curriculum_topic_id'],
    'no topic on a topic lesson' => [fn (array $o, array $c) => ['curriculum_topic_id' => null], 'curriculum_topic_id'],
]);

it('upserts blocks by id and keeps their lineage, also across variants', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');
    [$heading, $paragraph] = $saved['variants']['primary'];

    expect($saved['version'])->toBe($draft['version'] + 1)
        ->and($heading['type'])->toBe('heading')
        ->and($heading['lineage_id'])->toHaveLength(26)
        ->and($paragraph['translations']['bn']['spans'])->toBe([['text' => 'গুণ মানে ', 'strong' => false], ['text' => 'বারবার যোগ', 'strong' => true]]);

    $document = lessonDocumentFrom($saved);
    $document['variants']['simpler_words'] = [$document['variants']['primary'][1]];
    $document['variants']['primary'] = [
        $document['variants']['primary'][0],
        blockInput('steps', ['items' => ['প্রথম ধাপ', '', 'দ্বিতীয় ধাপ']]),
    ];
    $document['variants']['primary'][0]['translations']['bn']['text'] = 'গুণ কাকে বলে';

    $moved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect($moved['variants']['primary'][0]['id'])->toBe($heading['id'])
        ->and($moved['variants']['primary'][0]['lineage_id'])->toBe($heading['lineage_id'])
        ->and($moved['variants']['primary'][0]['translations']['bn']['text'])->toBe('গুণ কাকে বলে')
        ->and($moved['variants']['primary'][1]['translations']['bn']['items'])->toBe(['প্রথম ধাপ', 'দ্বিতীয় ধাপ'])
        ->and($moved['variants']['simpler_words'][0]['id'])->toBe($paragraph['id'])
        ->and($moved['variants']['simpler_words'][0]['lineage_id'])->toBe($paragraph['lineage_id']);

    $row = ContentBlock::query()->findOrFail($paragraph['id']);

    expect($row->variant->value)->toBe('simpler_words')
        ->and($row->position)->toBe(1);

    // Deleting a block removes it and its translations.
    $document = lessonDocumentFrom($moved);
    $document['variants']['simpler_words'] = [];
    saveLessonVia($this, $draft['id'], $document)->assertOk();

    expect(ContentBlock::query()->whereKey($paragraph['id'])->exists())->toBeFalse()
        ->and(DB::table('content_block_translations')->where('content_block_id', $paragraph['id'])->count())->toBe(0)
        ->and(ContentBlock::query()->where('content_version_id', $draft['id'])->count())->toBe(2);
});

it('refuses a type change, a foreign block id and one block id in two variants', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');

    $changed = lessonDocumentFrom($saved);
    $changed['variants']['primary'][0] = [...$changed['variants']['primary'][0], 'type' => 'callout', 'settings' => (object) ['tone' => 'tip'], 'translations' => ['bn' => ['text' => 'মনে রাখো'], 'en' => null]];
    saveLessonVia($this, $draft['id'], $changed)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['variants.primary.0.type' => __('content.validation.type_changed')]);

    $foreign = lessonDocumentFrom($saved);
    $foreign['variants']['primary'][0]['id'] = newUlid();
    saveLessonVia($this, $draft['id'], $foreign)->assertUnprocessable()->assertJsonValidationErrors(['variants.primary.0.id']);

    $twice = lessonDocumentFrom($saved);
    $twice['variants']['real_life'] = [$twice['variants']['primary'][1]];
    saveLessonVia($this, $draft['id'], $twice)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['variants.real_life.0.id'])
        ->assertJsonMissingValidationErrors(['variants.primary.1.id']);

    expect(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($saved['version']);
});

it('refuses concept ids outside the pinned and current curriculum versions', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $foreign = learningConceptFor('test_other_subject_idea', $this->author, 'english');
    $registryOnly = learningConceptFor('test_registry_only', $this->author);

    saveLessonVia($this, $draft['id'], lessonDocument($draft, ['learning_concept_ids' => [$this->outline['concepts']['first']->id, $foreign->id, $registryOnly->id]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['learning_concept_ids.1', 'learning_concept_ids.2'])
        ->assertJsonMissingValidationErrors(['learning_concept_ids.0']);

    saveLessonVia($this, $draft['id'], lessonDocument($draft, ['learning_concept_ids' => [$this->outline['concepts']['first']->id, $this->outline['concepts']['first']->id]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['learning_concept_ids.1']);
});

it('stores an empty settings map as an object and the audio id only in its column', function () {
    $audio = mediaAssetFor($this->author, MediaKind::Audio);
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $document['variants']['primary'][] = blockInput('audio', ['transcript' => 'গুণের গল্প', 'audio_media_id' => $audio->id]);

    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk();

    expect($saved->getContent())->toContain('"settings":{}');

    $heading = $saved->json('data.variants.primary.0');
    $audioBlock = $saved->json('data.variants.primary.2');

    expect(DB::table('content_blocks')->where('id', $heading['id'])->value('settings'))->toBe('{}')
        ->and($audioBlock['translations']['bn'])->toBe(['transcript' => 'গুণের গল্প', 'audio_media_id' => $audio->id])
        ->and($saved->json('data.media.0.id'))->toBe($audio->id)
        ->and($saved->json('data.media.0.url'))->toBe("/api/v1/admin/media/{$audio->id}/file");

    $row = DB::table('content_block_translations')->where('content_block_id', $audioBlock['id'])->first();

    expect(json_decode($row->body, true))->toBe(['transcript' => 'গুণের গল্প'])
        ->and($row->body)->not->toContain('audio_media_id')
        ->and($row->audio_media_id)->toBe($audio->id)
        ->and($row->audio_media_kind)->toBe('audio');
});

it('runs the structural pre-check before any rule', function (callable $change, string $path) {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $change($document);

    saveLessonVia($this, $draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors([$path]);
})->with([
    'blocks of a variant (10×)' => [function (array &$d) {
        $d['variants']['primary'] = array_fill(0, 400, blockInput('heading', ['text' => 'ক']));
    }, 'variants.primary'],
    'blocks in total' => [function (array &$d) {
        foreach (['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'] as $variant) {
            $d['variants'][$variant] = array_fill(0, 40, blockInput('heading', ['text' => 'ক']));
        }
    }, 'variants'],
    'concepts (10×)' => [function (array &$d) {
        $d['learning_concept_ids'] = array_map(fn () => newUlid(), range(1, 100));
    }, 'learning_concept_ids'],
    'a settings object with 21 keys' => [function (array &$d) {
        $d['variants']['primary'][0]['settings'] = array_combine(array_map(fn ($i) => "k{$i}", range(1, 21)), range(1, 21));
    }, 'variants.primary.0.settings'],
    'spans (10×)' => [function (array &$d) {
        $d['variants']['primary'][1]['translations']['bn']['spans'] = array_fill(0, 200, ['text' => 'ক', 'strong' => false]);
    }, 'variants.primary.1.translations.bn.spans'],
    'nesting deeper than 10' => [function (array &$d) {
        $d['variants']['primary'][1]['translations']['bn']['spans'][0]['text'] = ['a' => ['b' => ['c' => 'd']]];
    }, 'variants.primary.1.translations.bn.spans.0.text.a.b'],
]);

it('refuses a document above 4 MiB with 413', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);

    saveLessonVia($this, $draft['id'], lessonDocument($draft, ['padding' => str_repeat('x', 4 * 1024 * 1024 + 10)]))
        ->assertStatus(413)
        ->assertJsonPath('code', 'http.error');
});

it('upserts and deletes translations', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft, ['title' => ['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson'], 'summary' => ['bn' => 'সংক্ষেপ', 'en' => 'Summary']]);
    $document['variants']['primary'][0]['translations']['en'] = ['text' => 'What is multiplication'];
    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect($saved['title'])->toBe(['bn' => 'পরীক্ষামূলক পাঠ', 'en' => 'Test lesson'])
        ->and($saved['summary'])->toBe(['bn' => 'সংক্ষেপ', 'en' => 'Summary'])
        ->and($saved['variants']['primary'][0]['translations']['en'])->toBe(['text' => 'What is multiplication']);

    $document = lessonDocumentFrom($saved);
    $document['title']['en'] = null;
    $document['summary']['en'] = null;
    $document['variants']['primary'][0]['translations']['en'] = null;
    $cleared = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect($cleared['title']['en'])->toBeNull()
        ->and($cleared['summary']['en'])->toBeNull()
        ->and($cleared['variants']['primary'][0]['translations']['en'])->toBeNull()
        ->and(DB::table('content_version_translations')->where('content_version_id', $draft['id'])->pluck('locale')->all())->toBe(['bn'])
        ->and(DB::table('content_block_translations')->where('content_block_id', $saved['variants']['primary'][0]['id'])->pluck('locale')->all())->toBe(['bn']);
});

it('refuses media that are missing, not stored or of the wrong kind', function (callable $media, string $slot) {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $id = $media($this->author);
    $document = lessonDocument($draft);
    $document['variants']['primary'][] = $slot === 'image'
        ? blockInput('image', ['alt' => 'একটি ছবি', 'caption' => null], null, ['decorative' => false], $id)
        : blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => $id]);
    $field = $slot === 'image' ? 'variants.primary.2.image_media_id' : 'variants.primary.2.translations.bn.audio_media_id';

    saveLessonVia($this, $draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'media.unavailable')
        ->assertJsonPath('media_id', $id)
        ->assertJsonPath('field', $field);
})->with([
    'missing image' => [fn () => newUlid(), 'image'],
    'uploading image' => [fn ($author) => mediaAssetFor($author, MediaKind::Image, ['status' => MediaStatus::Uploading])->id, 'image'],
    'audio as image' => [fn ($author) => mediaAssetFor($author, MediaKind::Audio)->id, 'image'],
    'missing audio' => [fn () => newUlid(), 'audio'],
    'uploading audio' => [fn ($author) => mediaAssetFor($author, MediaKind::Audio, ['status' => MediaStatus::Uploading])->id, 'audio'],
    'image as audio' => [fn ($author) => mediaAssetFor($author, MediaKind::Image)->id, 'audio'],
]);

it('refuses server-owned fields and texts over their limits', function (callable $change, string $path, string $message) {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $change($document);

    saveLessonVia($this, $draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($message === '' ? [$path] : [$path => $message]);
})->with([
    'lineage_id at the root' => [fn (array &$d) => $d['lineage_id'] = newUlid(), 'lineage_id', ''],
    'lineage_id in a block' => [fn (array &$d) => $d['variants']['primary'][0]['lineage_id'] = newUlid(), 'variants.primary.0.lineage_id', ''],
    'curriculum_version_id' => [fn (array &$d) => $d['curriculum_version_id'] = newUlid(), 'curriculum_version_id', ''],
    'status' => [fn (array &$d) => $d['status'] = 'published', 'status', ''],
    'a long title' => [fn (array &$d) => $d['title']['bn'] = str_repeat('ক', 151), 'title.bn', '১৫০'],
    'a long heading' => [fn (array &$d) => $d['variants']['primary'][0]['translations']['bn']['text'] = str_repeat('ক', 121), 'variants.primary.0.translations.bn.text', '১২০'],
    'minutes over 30' => [fn (array &$d) => $d['estimated_minutes'] = 31, 'estimated_minutes', '৩০'],
    'one page only' => [fn (array &$d) => $d['page_start'] = 3, 'page_end', ''],
    'a sixth variant' => [fn (array &$d) => $d['variants']['extra'] = [], 'variants', ''],
    'a missing variant' => [function (array &$d) {
        unset($d['variants']['small_steps']);
    }, 'variants', ''],
]);

it('accepts Bengali digits in numbers', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);

    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft, ['page_start' => '৩', 'page_end' => '৮', 'estimated_minutes' => '১২']))->assertOk()->json('data');

    expect([$saved['page_start'], $saved['page_end'], $saved['estimated_minutes']])->toBe([3, 8, 12]);
});

it('refuses stale, foreign and non-draft saves', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');

    saveLessonVia($this, $draft['id'], lessonDocument($draft))
        ->assertConflict()
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('version', $saved['version']);

    actAs($this, curriculumAuthor('other-author@example.com'));
    saveLessonVia($this, $draft['id'], lessonDocument($saved))
        ->assertForbidden()
        ->assertJsonPath('code', 'content_version.author_only');

    expect(AuditLog::query()->where('event', 'content_version.refused')->sole()->properties)
        ->toEqual(['content_version_id' => $draft['id'], 'reason_code' => 'author_only']);

    actAs($this, $this->reviewer);
    saveLessonVia($this, $draft['id'], lessonDocument($saved))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    actAs($this, $this->author);
    $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk();
    saveLessonVia($this, $draft['id'], lessonDocument($saved, ['version' => $saved['version'] + 1]))
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.invalid_transition')
        ->assertJsonPath('status', 'in_review');

    saveLessonVia($this, newUlid(), lessonDocument($saved))->assertNotFound();
});

it('re-pins a draft to a republished curriculum on save', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline, [
        'curriculum_exercise_id' => $this->outline['exercise']->id,
        'learning_concept_ids' => [$this->outline['concepts']['first']->id, $this->outline['concepts']['foundation']->id],
    ]);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [], [$this->outline['concepts']['foundation']->id]);
    $mapped = $next['topics'][$this->outline['topics'][0]->lineage_id];
    // The exercise does not survive into the new edition.
    DB::table('curriculum_exercises')->where('curriculum_topic_id', $mapped->id)->delete();

    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');

    expect($saved['curriculum_version'])->toBe(['id' => $next['version']->id, 'version_number' => 2, 'textbook_edition' => '২০২৭', 'is_current' => true])
        ->and($saved['topic']['id'])->toBe($mapped->id)
        ->and($saved['topic']['lineage_id'])->toBe($this->outline['topics'][0]->lineage_id)
        ->and($saved['exercise'])->toBeNull()
        ->and(array_column($saved['concepts'], 'learning_concept_id'))->toBe([$this->outline['concepts']['first']->id])
        ->and(DB::table('content_version_concepts')->where('content_version_id', $draft['id'])->pluck('curriculum_version_id')->unique()->all())->toBe([$next['version']->id]);
});

it('refuses a re-pin when the topic lineage is gone', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [$this->outline['topics'][0]->lineage_id]);

    saveLessonVia($this, $draft['id'], lessonDocument($draft))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.anchor_unavailable')
        ->assertJsonPath('field', 'curriculum_topic_id');

    expect(ContentVersion::query()->findOrFail($draft['id'])->curriculum_version_id)->toBe($this->outline['version']->id);
});

it('refuses a concept lesson whose concepts are all gone after a republish', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['anchor' => 'concept', 'curriculum_topic_id' => null, 'learning_concept_ids' => [$this->outline['concepts']['foundation']->id]]);
    republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [], [$this->outline['concepts']['foundation']->id]);

    saveLessonVia($this, $draft['id'], lessonDocument($draft))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.anchor_unavailable')
        ->assertJsonPath('field', 'learning_concept_ids');
});

it('starts a new version with the same block lineage, pinned to the current curriculum', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);

    actAs($this, $this->author);
    $draft = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])
        ->assertCreated()
        ->assertJsonStructure(['data' => CONTENT_VERSION_DETAIL])
        ->json('data');

    expect($draft['version_number'])->toBe(2)
        ->and($draft['status'])->toBe('draft')
        ->and($draft['source_version_id'])->toBe($published['id'])
        ->and($draft['curriculum_version']['id'])->toBe($next['version']->id)
        ->and($draft['topic']['id'])->toBe($next['topics'][$this->outline['topics'][0]->lineage_id]->id)
        ->and($draft['title'])->toBe($published['title'])
        ->and(array_column($draft['variants']['primary'], 'lineage_id'))->toBe(array_column($published['variants']['primary'], 'lineage_id'))
        ->and(array_intersect(array_column($draft['variants']['primary'], 'id'), array_column($published['variants']['primary'], 'id')))->toBe([])
        ->and($draft['variants']['primary'][1]['translations'])->toBe($published['variants']['primary'][1]['translations']);

    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.open_exists')
        ->assertJsonPath('open_version_id', $draft['id']);
});

it('copies the latest version that is not discarded', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    actAs($this, $this->author);
    $second = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertCreated()->json('data');
    $document = lessonDocumentFrom($second);
    $document['variants']['primary'][0]['translations']['bn']['text'] = 'বাতিল হবে';
    $saved = saveLessonVia($this, $second['id'], $document)->assertOk()->json('data');
    $this->postJson(lessonPath($second['id'], 'discard'), ['version' => $saved['version']])->assertOk();

    $third = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertCreated()->json('data');

    expect($third['version_number'])->toBe(3)
        ->and($third['source_version_id'])->toBe($published['id'])
        ->and($third['variants']['primary'][0]['translations']['bn']['text'])->toBe('গুণ কী');
});

it('lets a new topic lesson version choose a topic of the current version', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [$this->outline['topics'][0]->lineage_id]);
    $second = $next['topics'][$this->outline['topics'][1]->lineage_id];

    actAs($this, $this->author);
    $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.anchor_unavailable')
        ->assertJsonPath('field', 'curriculum_topic_id');

    $draft = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", ['curriculum_topic_id' => $second->id])->assertCreated()->json('data');

    expect($draft['topic']['id'])->toBe($second->id);

    $this->postJson('/api/v1/admin/contents/'.newUlid().'/versions', [])->assertNotFound();
});
