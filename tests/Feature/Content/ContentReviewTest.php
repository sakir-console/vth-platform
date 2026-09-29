<?php

/*
| Lesson review (Phase 3, spec §5.2, §5.3, §5.5 "Submit problems", §5.10,
| §6.2 routes 17 and 22–28, §6.3): every problem code, submit and the
| frozen hash, request-changes, publish with its pin, hash and problem
| re-checks and the supersede, withdrawal, discard cell by cell, version
| increments, refusals on non-draft statuses, the preview in every status
| and language, the review queue and the list filters.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\ContentVersionEvent;
use App\Modules\Content\Support\ContentDocumentHash;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);
});

const LESSON_DELIVERY = [
    'content_id', 'version_id', 'version_number', 'document_sha256', 'kind', 'anchor', 'locale', 'available_locales',
    'title', 'summary', 'estimated_minutes', 'published_at', 'textbook', 'concepts', 'variants',
];

const CONTENT_LIST_ROW = [
    'id', 'kind', 'anchor', 'curriculum' => ['id', 'level', 'subject'], 'title' => ['bn', 'en'], 'topic', 'exercise',
    'concepts', 'published', 'open', 'latest_version_id', 'updated_at',
];

if (! function_exists('normalisedProblems')) {
    /**
     * Problems with their keys sorted, so entries compare whatever the
     * key order.
     *
     * @param  list<array<string, mixed>>  $problems
     * @return list<array<string, mixed>>
     */
    function normalisedProblems(array $problems): array
    {
        return array_map(function (array $problem): array {
            ksort($problem);

            return $problem;
        }, $problems);
    }

    /**
     * A complete lesson document in both languages with an image and an
     * audio block in the primary variant.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    function bilingualLessonDocument(array $draft, string $image, string $audio): array
    {
        return lessonDocument($draft, [
            'title' => ['bn' => 'গুণের পাঠ', 'en' => 'Multiplication'],
            'summary' => ['bn' => 'সংক্ষেপ', 'en' => 'Summary'],
            'estimated_minutes' => 8,
            'variants' => [
                'primary' => [
                    blockInput('heading', ['text' => 'গুণ কী'], ['text' => 'What is multiplication']),
                    blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে ', 'strong' => false], ['text' => 'বারবার যোগ', 'strong' => true]]], ['spans' => [['text' => 'Repeated addition', 'strong' => false]]]),
                    blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => 'আপেল'], ['alt' => 'Four apples', 'caption' => null], ['decorative' => false], $image),
                    blockInput('audio', ['transcript' => 'গুণের গল্প', 'audio_media_id' => $audio], ['transcript' => 'A story', 'audio_media_id' => $audio]),
                    blockInput('callout', ['text' => 'মনে রাখো'], ['text' => 'Remember'], ['tone' => 'remember']),
                ],
                'simpler_words' => [],
                'drawing' => [],
                'real_life' => [],
                'small_steps' => [],
            ],
        ]);
    }
}

// ---------------------------------------------------------------------------
// Problems
// ---------------------------------------------------------------------------

it('reports each submit problem on the draft and refuses the submit', function (callable $change, array $create, array $expected) {
    $media = ['image' => mediaAssetFor($this->author, MediaKind::Image)->id, 'audio' => mediaAssetFor($this->author, MediaKind::Audio)->id];
    $draft = lessonDraftVia($this, $this->author, $this->outline, $create);
    $document = lessonDocument($draft);
    $change($document, $media, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    // Expected entries name blocks by [variant, index]; resolve them to ids.
    $resolved = array_map(function (array $problem) use ($saved): array {
        if (isset($problem['block'])) {
            [$variant, $index] = $problem['block'];
            unset($problem['block']);
            $problem['block_id'] = $saved['variants'][$variant][$index]['id'];
        }

        return $problem;
    }, $expected);

    expect(normalisedProblems($saved['problems']))->toEqualCanonicalizing(normalisedProblems($resolved))
        ->and($saved['problem_count'])->toBe(count($resolved))
        ->and($saved['allowed_actions']['submit'])->toBeTrue();

    $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->assertJsonPath('problem_count', count($resolved))
        ->assertJsonPath('problems', $saved['problems']);

    $row = ContentVersion::query()->findOrFail($draft['id']);

    expect($row->status)->toBe(ContentVersionStatus::Draft)
        ->and($row->document_sha256)->toBeNull()
        ->and($row->version)->toBe($saved['version']);
})->with([
    'title_missing' => [fn (array &$d) => $d['title']['bn'] = null, [], [['code' => 'title_missing']]],
    'concepts_required' => [fn (array &$d) => $d['learning_concept_ids'] = [], [], [['code' => 'concepts_required']]],
    'pages_outside_topic (lesson range)' => [function (array &$d) {
        $d['page_start'] = 1;
        $d['page_end'] = 20;
    }, [], [['code' => 'pages_outside_topic']]],
    'pages_outside_topic (exercise page)' => [function (array &$d, array $m, array $o) {
        $d['curriculum_exercise_id'] = $o['exercise']->id;
        $d['page_start'] = 6;
        $d['page_end'] = 8;
    }, [], [['code' => 'pages_outside_topic']]],
    'primary_variant_empty' => [fn (array &$d) => $d['variants']['primary'] = [], [], [['code' => 'primary_variant_empty']]],
    'primary_variant_not_explaining' => [fn (array &$d) => $d['variants']['primary'] = [blockInput('heading', ['text' => 'গুণ কী'])], [], [['code' => 'primary_variant_not_explaining']]],
    'simpler_words without a paragraph' => [fn (array &$d) => $d['variants']['simpler_words'] = [blockInput('heading', ['text' => 'সহজ কথা'])], [], [['code' => 'variant_requirement_unmet', 'variant' => 'simpler_words']]],
    'drawing with a decorative image only' => [fn (array &$d, array $m) => $d['variants']['drawing'] = [blockInput('image', ['alt' => null, 'caption' => null], null, ['decorative' => true], $m['image'])], [], [['code' => 'variant_requirement_unmet', 'variant' => 'drawing']]],
    'real_life with a tip callout' => [fn (array &$d) => $d['variants']['real_life'] = [blockInput('callout', ['text' => 'টিপস'], null, ['tone' => 'tip'])], [], [['code' => 'variant_requirement_unmet', 'variant' => 'real_life']]],
    'small_steps with one step' => [fn (array &$d) => $d['variants']['small_steps'] = [blockInput('steps', ['items' => ['একটি ধাপ']])], [], [['code' => 'variant_requirement_unmet', 'variant' => 'small_steps']]],
    'block_text_missing (empty text)' => [fn (array &$d) => $d['variants']['primary'][] = blockInput('callout', ['text' => null], null, ['tone' => 'tip']), [], [['code' => 'block_text_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'bn']]],
    'block_text_missing (no Bangla row)' => [fn (array &$d) => $d['variants']['primary'][] = blockInput('steps', null), [], [['code' => 'block_text_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'bn']]],
    'alt_missing' => [fn (array &$d, array $m) => $d['variants']['primary'][] = blockInput('image', ['alt' => null, 'caption' => 'আপেল'], null, ['decorative' => false], $m['image']), [], [['code' => 'alt_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'bn']]],
    'transcript_missing' => [fn (array &$d, array $m) => $d['variants']['primary'][] = blockInput('audio', ['transcript' => null, 'audio_media_id' => $m['audio']]), [], [['code' => 'transcript_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'bn']]],
    'audio_missing (no Bangla row)' => [fn (array &$d) => $d['variants']['primary'][] = blockInput('audio', null), [], [['code' => 'audio_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'bn']]],
    'english_incomplete (a block without English)' => [function (array &$d) {
        $d['title']['en'] = 'Multiplication';
        $d['variants']['primary'][0]['translations']['en'] = ['text' => 'What is it'];
    }, [], [['code' => 'english_incomplete', 'variant' => 'primary', 'block' => ['primary', 1]]]],
    'english_incomplete (the title)' => [function (array &$d) {
        $d['title']['en'] = null;
        $d['variants']['primary'][0]['translations']['en'] = ['text' => 'What is it'];
        $d['variants']['primary'][1]['translations']['en'] = ['spans' => [['text' => 'Repeated addition', 'strong' => false]]];
    }, [], [['code' => 'english_incomplete']]],
    'English audio missing' => [function (array &$d, array $m) {
        $d['title']['en'] = 'Multiplication';
        $d['variants']['primary'][0]['translations']['en'] = ['text' => 'What is it'];
        $d['variants']['primary'][1]['translations']['en'] = ['spans' => [['text' => 'Repeated addition', 'strong' => false]]];
        $d['variants']['primary'][] = blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => $m['audio']]);
    }, [], [['code' => 'audio_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'en']]],
    'English transcript missing' => [function (array &$d, array $m) {
        $d['title']['en'] = 'Multiplication';
        $d['variants']['primary'][0]['translations']['en'] = ['text' => 'What is it'];
        $d['variants']['primary'][1]['translations']['en'] = ['spans' => [['text' => 'Repeated addition', 'strong' => false]]];
        $d['variants']['primary'][] = blockInput('audio', ['transcript' => 'গল্প', 'audio_media_id' => $m['audio']], ['transcript' => null, 'audio_media_id' => $m['audio']]);
    }, [], [['code' => 'transcript_missing', 'variant' => 'primary', 'block' => ['primary', 2], 'locale' => 'en']]],
    'refresher_variants_not_allowed' => [function (array &$d) {
        $d['estimated_minutes'] = 3;
        $d['variants']['simpler_words'] = [blockInput('paragraph', ['spans' => [['text' => 'সহজ', 'strong' => false]]])];
    }, ['kind' => 'refresher'], [['code' => 'refresher_variants_not_allowed']]],
    'refresher_too_long' => [function (array &$d) {
        $d['estimated_minutes'] = 3;
        $d['variants']['primary'] = array_fill(0, 13, blockInput('paragraph', ['spans' => [['text' => 'মনে করি', 'strong' => false]]]));
    }, ['kind' => 'refresher'], [['code' => 'refresher_too_long']]],
    'refresher_minutes_required (none)' => [fn (array &$d) => $d['estimated_minutes'] = null, ['kind' => 'refresher'], [['code' => 'refresher_minutes_required']]],
    'refresher_minutes_required (over 5)' => [fn (array &$d) => $d['estimated_minutes'] = 6, ['kind' => 'refresher'], [['code' => 'refresher_minutes_required']]],
]);

it('accepts every per-variant rule when met and a refresher within its limits', function () {
    $image = mediaAssetFor($this->author, MediaKind::Image)->id;
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $document['variants']['simpler_words'] = [blockInput('paragraph', ['spans' => [['text' => 'সহজ কথা', 'strong' => false]]])];
    $document['variants']['drawing'] = [blockInput('image', ['alt' => 'ছবি', 'caption' => null], null, ['decorative' => false], $image)];
    $document['variants']['real_life'] = [blockInput('callout', ['text' => 'বাজারে'], null, ['tone' => 'real_life'])];
    $document['variants']['small_steps'] = [blockInput('steps', ['items' => ['এক', 'দুই']])];

    expect(saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data.problems'))->toBe([]);

    $document = lessonDocument($draft, ['version' => $draft['version'] + 1]);
    $document['variants']['real_life'] = [blockInput('example', ['problem' => '৩ × ২', 'steps' => [], 'answer' => '৬'])];

    expect(saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data.problems'))->toBe([]);

    $refresher = lessonDraftVia($this, $this->author, $this->outline, ['kind' => 'refresher']);
    $saved = saveLessonVia($this, $refresher['id'], lessonDocument($refresher, [
        'estimated_minutes' => 5,
        'variants' => ['primary' => array_fill(0, 12, blockInput('paragraph', ['spans' => [['text' => 'মনে করি', 'strong' => false]]])), 'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => []],
    ]))->assertOk()->json('data');

    expect($saved['problems'])->toBe([]);
});

it('caps the problem list at 50 and counts them all', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft);
    $document['variants']['primary'] = array_fill(0, 40, blockInput('heading', ['text' => null]));
    $document['variants']['simpler_words'] = array_fill(0, 20, blockInput('heading', ['text' => null]));

    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    // 60 texts, the primary and the simpler-words rules.
    expect($saved['problems'])->toHaveCount(50)
        ->and($saved['problem_count'])->toBe(62);
});

it('reports curriculum_outdated until the draft is saved against the current curriculum', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);

    $shown = $this->getJson(lessonPath($draft['id']))->assertOk()->json('data');

    expect(lessonProblemCodes($shown))->toBe(['curriculum_outdated'])
        ->and($shown['curriculum_version']['is_current'])->toBeFalse();

    $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->assertJsonPath('problems', [['code' => 'curriculum_outdated']]);

    $resaved = saveLessonVia($this, $draft['id'], lessonDocumentFrom($shown))->assertOk()->json('data');

    expect($resaved['curriculum_version']['id'])->toBe($next['version']->id)
        ->and($resaved['problems'])->toBe([]);

    $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $resaved['version']])->assertOk()->assertJsonPath('data.status', 'in_review');
});

// ---------------------------------------------------------------------------
// Submit, request changes, publish
// ---------------------------------------------------------------------------

it('submits a complete draft with its hash', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $saved = saveLessonVia($this, $draft['id'], lessonDocument($draft))->assertOk()->json('data');

    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    $row = ContentVersion::query()->findOrFail($draft['id']);

    expect($submitted['status'])->toBe('in_review')
        ->and($submitted['version'])->toBe($saved['version'] + 1)
        ->and($submitted['document_sha256'])->toMatch('/^[0-9a-f]{64}$/')
        ->and($submitted['document_sha256'])->toBe(ContentDocumentHash::forVersion($row))
        ->and($submitted['submitted_at'])->not->toBeNull()
        ->and($submitted['problems'])->toBe([])
        ->and($submitted['allowed_actions'])->toBe(['save' => false, 'submit' => false, 'request_changes' => false, 'publish' => false, 'withdraw' => false, 'discard' => false, 'new_version' => false])
        ->and($submitted['history']['entries'][0])->toMatchArray(['event' => 'submitted', 'from_status' => 'draft', 'to_status' => 'in_review', 'message' => null]);

    expect(AuditLog::query()->where('event', 'content_version.submitted')->sole()->properties)->toEqual([
        'content_id' => $draft['content_id'], 'content_version_id' => $draft['id'], 'version' => $submitted['version'],
        'from_status' => 'draft', 'to_status' => 'in_review', 'sha256' => $submitted['document_sha256'],
    ]);

    actAs($this, $this->reviewer);
    $asReviewer = $this->getJson(lessonPath($draft['id']))->assertOk()->json('data');

    expect($asReviewer['is_own'])->toBeFalse()
        ->and($asReviewer['allowed_actions'])->toBe(['save' => false, 'submit' => false, 'request_changes' => true, 'publish' => true, 'withdraw' => false, 'discard' => true, 'new_version' => false]);
});

it('requests changes with a message and clears the hash', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'খুব ছোট'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);
    $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $inReview['version']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);

    $back = $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'উদাহরণটি আরও সহজ করুন।'])
        ->assertOk()
        ->json('data');

    expect($back['status'])->toBe('draft')
        ->and($back['version'])->toBe($inReview['version'] + 1)
        ->and($back['document_sha256'])->toBeNull()
        ->and($back['submitted_at'])->toBeNull()
        ->and($back['history']['entries'][0])->toMatchArray(['event' => 'changes_requested', 'from_status' => 'in_review', 'to_status' => 'draft', 'message' => 'উদাহরণটি আরও সহজ করুন।'])
        ->and($back['history']['entries'][0]['actor']['id'])->toBe($this->reviewer->id);

    // An author without the review permission is refused by the Form Request.
    actAs($this, $this->author);
    $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $back['version'], 'message' => 'উদাহরণটি আরও সহজ করুন।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');
});

it('publishes a version in review and supersedes the previous one', function () {
    $first = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);

    expect($first['status'])->toBe('published')
        ->and($first['published_by']['id'])->toBe($this->reviewer->id)
        ->and($first['published_at'])->not->toBeNull()
        ->and($first['allowed_actions']['withdraw'])->toBeTrue()
        ->and($first['allowed_actions']['new_version'])->toBeFalse();

    actAs($this, $this->author);
    $second = $this->postJson("/api/v1/admin/contents/{$first['content_id']}/versions", [])->assertCreated()->json('data');
    $document = lessonDocumentFrom($second);
    $document['variants']['primary'][0]['translations']['bn']['text'] = 'গুণ কাকে বলে';
    $saved = saveLessonVia($this, $second['id'], $document)->assertOk()->json('data');
    $submitted = $this->postJson(lessonPath($second['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($second['id'], 'publish'), ['version' => $submitted['version']])->assertOk()->json('data');
    $previous = ContentVersion::query()->findOrFail($first['id']);

    expect($published['status'])->toBe('published')
        ->and($published['version'])->toBe($submitted['version'] + 1)
        ->and($published['document_sha256'])->toBe($submitted['document_sha256'])
        ->and($previous->status)->toBe(ContentVersionStatus::Superseded)
        ->and($previous->superseded_at)->not->toBeNull()
        ->and($previous->version)->toBe($first['version'] + 1)
        ->and(array_column($published['versions'], 'status'))->toBe(['published', 'superseded']);

    $superseded = ContentVersionEvent::query()->where('content_version_id', $first['id'])->where('event', 'superseded')->sole();

    expect($superseded->actor_user_id)->toBe($this->reviewer->id)
        ->and($superseded->from_status)->toBe('published')
        ->and($superseded->to_status)->toBe('superseded')
        ->and(AuditLog::query()->where('event', 'content_version.superseded')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'content_version.published')->count())->toBe(2)
        ->and(ContentVersionEvent::query()->where('content_version_id', $second['id'])->where('event', 'published')->count())->toBe(1);
});

it('refuses to publish a document changed after submission', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    DB::table('content_block_translations')->where('content_block_id', $inReview['variants']['primary'][0]['id'])
        ->update(['body' => json_encode(['text' => 'বদলে গেছে'], JSON_UNESCAPED_UNICODE)]);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.document_changed');

    $row = ContentVersion::query()->findOrFail($inReview['id']);

    expect($row->status)->toBe(ContentVersionStatus::InReview)
        ->and($row->version)->toBe($inReview['version'])
        ->and(ContentVersionEvent::query()->where('event', 'published')->count())->toBe(0);
});

it('refuses to publish an incomplete document even when its hash was recomputed', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    DB::table('content_version_translations')->where('content_version_id', $inReview['id'])->where('locale', 'bn')->delete();
    $row = ContentVersion::query()->findOrFail($inReview['id']);
    $row->forceFill(['document_sha256' => ContentDocumentHash::forVersion($row)])->save();

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'content_version.incomplete')
        ->assertJsonPath('problems', [['code' => 'title_missing']])
        ->assertJsonPath('problem_count', 1);

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status)->toBe(ContentVersionStatus::InReview);
});

it('refuses to publish a version pinned to an older curriculum version', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.curriculum_outdated')
        ->assertJsonPath('current_curriculum_version_id', $next['version']->id);

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status)->toBe(ContentVersionStatus::InReview);
});

it('increments version on every transition and refuses a stale one', function () {
    $inReview = lessonInReviewVia($this, $this->author, $this->outline);
    $before = $inReview['version'];

    actAs($this, $this->reviewer);
    $back = $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $before, 'message' => 'আরেকটু দেখুন দয়া করে।'])->assertOk()->json('data');

    actAs($this, $this->author);
    $again = $this->postJson(lessonPath($inReview['id'], 'submit'), ['version' => $back['version']])->assertOk()->json('data');

    expect([$back['version'], $again['version']])->toBe([$before + 1, $before + 2])
        ->and($again['document_sha256'])->toBe($inReview['document_sha256']);

    // The same status again, but the reviewer acts on the page read before.
    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $before])
        ->assertConflict()
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('version', $before + 2);

    $published = $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $before + 2])->assertOk()->json('data');

    expect($published['version'])->toBe($before + 3);

    $withdrawn = $this->postJson(lessonPath($inReview['id'], 'withdraw'), ['version' => $published['version'], 'reason' => 'ভুল তথ্য পাওয়া গেছে।'])->assertOk()->json('data');

    expect($withdrawn['version'])->toBe($before + 4);
});

it('refuses self-review for an author who is also a reviewer, and audits it', function () {
    $dual = contentDual();
    $inReview = lessonInReviewVia($this, $dual, $this->outline);

    expect($inReview['allowed_actions']['publish'])->toBeFalse()
        ->and($inReview['allowed_actions']['request_changes'])->toBeFalse()
        ->and($inReview['allowed_actions']['discard'])->toBeTrue();

    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertForbidden()
        ->assertJsonPath('code', 'content_version.self_review_forbidden');
    $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'নিজের পাঠ নিজে দেখছি।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'content_version.self_review_forbidden');

    expect(AuditLog::query()->where('event', 'content_version.refused')->get()->pluck('properties')->all())->toEqual([
        ['content_version_id' => $inReview['id'], 'reason_code' => 'self_review_forbidden'],
        ['content_version_id' => $inReview['id'], 'reason_code' => 'self_review_forbidden'],
    ])
        ->and(ContentVersion::query()->findOrFail($inReview['id'])->status)->toBe(ContentVersionStatus::InReview);
});

// ---------------------------------------------------------------------------
// Withdraw and discard
// ---------------------------------------------------------------------------

it('withdraws a published lesson with a reason', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);

    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => 'ছোট'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);
    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    actAs($this, $this->author);
    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => 'ভুল তথ্য পাওয়া গেছে।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');

    actAs($this, $this->reviewer);
    $withdrawn = $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => 'ভুল তথ্য পাওয়া গেছে।'])
        ->assertOk()
        ->json('data');

    expect($withdrawn['status'])->toBe('withdrawn')
        ->and($withdrawn['withdrawn_at'])->not->toBeNull()
        ->and($withdrawn['allowed_actions']['withdraw'])->toBeFalse()
        ->and($withdrawn['history']['entries'][0])->toMatchArray(['event' => 'withdrawn', 'from_status' => 'published', 'to_status' => 'withdrawn', 'message' => 'ভুল তথ্য পাওয়া গেছে।'])
        ->and(ContentVersion::query()->findOrFail($published['id'])->withdrawn_by_user_id)->toBe($this->reviewer->id);

    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $withdrawn['version'], 'reason' => 'আবার সরিয়ে নিচ্ছি।'])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.invalid_transition')
        ->assertJsonPath('status', 'withdrawn');
});

it('lets the author withdraw their own published lesson when they also review', function () {
    $dual = contentDual();
    $published = publishedLessonVia($this, $dual, $this->reviewer, $this->outline);

    actAs($this, $dual);
    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => 'জরুরি কারণে সরানো হলো।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'withdrawn');
});

it('discards cell by cell', function () {
    $otherAuthor = curriculumAuthor('other-author@example.com');

    // Owner path: the author's own draft, no reason needed.
    $own = lessonDraftVia($this, $this->author, $this->outline);
    $this->postJson(lessonPath($own['id'], 'discard'), ['version' => $own['version']])
        ->assertOk()
        ->assertJsonPath('data.status', 'discarded');

    // An author-only account on another author's draft.
    $foreign = lessonDraftVia($this, $otherAuthor, $this->outline);
    actAs($this, $this->author);
    $this->postJson(lessonPath($foreign['id'], 'discard'), ['version' => $foreign['version'], 'reason' => 'এটি আর দরকার নেই।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'content_version.author_only');

    // An author-only account on its own version in review.
    $inReview = lessonInReviewVia($this, $this->author, [...$this->outline, 'topics' => [$this->outline['topics'][1]]], null, ['learning_concept_ids' => [$this->outline['concepts']['second']->id]]);
    $this->postJson(lessonPath($inReview['id'], 'discard'), ['version' => $inReview['version']])
        ->assertConflict()
        ->assertJsonPath('code', 'content_version.invalid_transition')
        ->assertJsonPath('status', 'in_review');

    // A reviewer without a reason, then with one; a stale version first.
    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($foreign['id'], 'discard'), ['version' => $foreign['version']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);
    $this->postJson(lessonPath($foreign['id'], 'discard'), ['version' => $foreign['version'] + 5, 'reason' => 'এটি আর দরকার নেই।'])
        ->assertConflict()
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('version', $foreign['version']);
    $this->postJson(lessonPath($foreign['id'], 'discard'), ['version' => $foreign['version'], 'reason' => 'খুব ছোট'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $discarded = $this->postJson(lessonPath($foreign['id'], 'discard'), ['version' => $foreign['version'], 'reason' => 'এটি আর দরকার নেই।'])->assertOk()->json('data');

    expect($discarded['status'])->toBe('discarded')
        ->and($discarded['version'])->toBe($foreign['version'] + 1)
        ->and($discarded['history']['entries'][0])->toMatchArray(['event' => 'discarded', 'from_status' => 'draft', 'to_status' => 'discarded', 'message' => 'এটি আর দরকার নেই।']);

    $this->postJson(lessonPath($inReview['id'], 'discard'), ['version' => $inReview['version'], 'reason' => 'পর্যালোচনায় বাতিল।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'discarded');

    expect(AuditLog::query()->where('event', 'content_version.discarded')->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'content_version.refused')->sole()->properties)->toEqual(['content_version_id' => $foreign['id'], 'reason_code' => 'author_only']);
});

it('refuses every write on a status that does not allow it', function (string $status, string $action, string $actor) {
    $content = contentFor($this->outline['curriculum'], $this->author);
    $version = contentVersionFor($content, $this->outline['version'], $this->author, $this->outline['topics'][0], ['status' => $status], $this->reviewer);
    actAs($this, $actor === 'author' ? $this->author : $this->reviewer);

    $response = $action === 'document'
        ? saveLessonVia($this, $version->id, lessonDocument(['version' => $version->version, 'topic' => ['id' => $this->outline['topics'][0]->id], 'concepts' => []]))
        : $this->postJson(lessonPath($version->id, $action), ['version' => $version->version, 'message' => 'একটি বার্তা এখানে।', 'reason' => 'একটি কারণ এখানে।']);

    $response->assertConflict()
        ->assertJsonPath('code', 'content_version.invalid_transition')
        ->assertJsonPath('status', $status);

    expect(ContentVersion::query()->findOrFail($version->id)->status->value)->toBe($status);
})->with(function () {
    $cases = [];

    foreach (['in_review', 'published', 'superseded', 'withdrawn', 'discarded'] as $status) {
        $cases["save on {$status}"] = [$status, 'document', 'author'];
        $cases["submit on {$status}"] = [$status, 'submit', 'author'];
    }

    foreach (['draft', 'published', 'superseded', 'withdrawn', 'discarded'] as $status) {
        $cases["request-changes on {$status}"] = [$status, 'request-changes', 'reviewer'];
        $cases["publish on {$status}"] = [$status, 'publish', 'reviewer'];
    }

    // Phase 4 (D-159, D-173): a superseded version can be withdrawn
    // (CheckQuestionReviewTest proves it).
    foreach (['draft', 'in_review', 'withdrawn', 'discarded'] as $status) {
        $cases["withdraw on {$status}"] = [$status, 'withdraw', 'reviewer'];
    }

    foreach (['published', 'superseded', 'withdrawn', 'discarded'] as $status) {
        $cases["discard on {$status}"] = [$status, 'discard', 'reviewer'];
    }

    return $cases;
});

// ---------------------------------------------------------------------------
// Preview
// ---------------------------------------------------------------------------

it('previews a lesson in each language with Studio media URLs', function () {
    $image = mediaAssetFor($this->author, MediaKind::Image);
    $audio = mediaAssetFor($this->author, MediaKind::Audio);
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_exercise_id' => $this->outline['exercise']->id]);
    $inReview = lessonInReviewVia($this, $this->author, $this->outline, bilingualLessonDocument($draft, $image->id, $audio->id));

    actAs($this, $this->reviewer);
    $published = $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk()->json('data');
    $blocks = $published['variants']['primary'];
    $mediaShape = fn ($asset) => [
        'id' => $asset->id, 'kind' => $asset->kind->value, 'mime_type' => $asset->mime_type, 'size_bytes' => $asset->size_bytes,
        'width' => $asset->width, 'height' => $asset->height, 'duration_ms' => null, 'url' => "/api/v1/admin/media/{$asset->id}/file",
    ];

    $english = $this->getJson(lessonPath($inReview['id'], 'preview').'?locale=en')
        ->assertOk()
        ->assertJsonStructure(['data' => LESSON_DELIVERY])
        ->json('data');

    expect($english['locale'])->toBe('en')
        ->and($english['available_locales'])->toBe(['bn', 'en'])
        ->and($english['title'])->toBe('Multiplication')
        ->and($english['summary'])->toBe('Summary')
        ->and($english['document_sha256'])->toBe($published['document_sha256'])
        ->and($english['published_at'])->toBe($published['published_at'])
        ->and($english['estimated_minutes'])->toBe(8)
        ->and($english['textbook'])->toMatchArray([
            'curriculum_version_id' => $this->outline['version']->id,
            'textbook_title' => 'পরীক্ষামূলক গণিত',
            'textbook_edition' => '২০২৭',
            'section_term' => 'chapter',
            'chapter' => ['number' => 1, 'title' => 'পরীক্ষামূলক অধ্যায়'],
            'exercise' => ['id' => $this->outline['exercise']->id, 'page_number' => 5, 'label' => '3'],
            'page_start' => null,
            'page_end' => null,
        ])
        ->and($english['concepts'])->toBe([['learning_concept_id' => $this->outline['concepts']['first']->id, 'key' => 'test_mathematics_first_idea', 'name' => 'পরীক্ষামূলক ধারণা']])
        ->and($english['variants'])->toBe([['variant' => 'primary', 'blocks' => [
            ['id' => $blocks[0]['id'], 'lineage_id' => $blocks[0]['lineage_id'], 'type' => 'heading', 'text' => 'What is multiplication'],
            ['id' => $blocks[1]['id'], 'lineage_id' => $blocks[1]['lineage_id'], 'type' => 'paragraph', 'spans' => [['text' => 'Repeated addition', 'strong' => false]]],
            ['id' => $blocks[2]['id'], 'lineage_id' => $blocks[2]['lineage_id'], 'type' => 'image', 'decorative' => false, 'alt' => 'Four apples', 'caption' => null, 'media' => $mediaShape($image)],
            ['id' => $blocks[3]['id'], 'lineage_id' => $blocks[3]['lineage_id'], 'type' => 'audio', 'transcript' => 'A story', 'media' => $mediaShape($audio)],
            ['id' => $blocks[4]['id'], 'lineage_id' => $blocks[4]['lineage_id'], 'type' => 'callout', 'tone' => 'remember', 'text' => 'Remember'],
        ],
            // Phase 4 (D-198): one generated slide; 47 visible characters and one image hold 5 + 8 + 4 s.
            'deck' => ['source' => 'blocks', 'slides' => [[
                'kind' => 'blocks', 'index' => 1, 'key' => $blocks[0]['lineage_id'], 'hold_ms' => 17000,
                'block_lineage_ids' => [$blocks[0]['lineage_id'], $blocks[1]['lineage_id'], $blocks[2]['lineage_id'], $blocks[4]['lineage_id']],
                'narration_lineage_id' => $blocks[3]['lineage_id'],
            ]]],
        ]]);

    $bangla = $this->getJson(lessonPath($inReview['id'], 'preview').'?locale=bn')->assertOk()->json('data');

    expect($bangla['locale'])->toBe('bn')
        ->and($bangla['available_locales'])->toBe(['bn', 'en'])
        ->and($bangla['title'])->toBe('গুণের পাঠ')
        ->and($bangla['variants'][0]['blocks'][1]['spans'])->toBe([['text' => 'গুণ মানে ', 'strong' => false], ['text' => 'বারবার যোগ', 'strong' => true]])
        ->and($bangla['variants'][0]['blocks'][2]['caption'])->toBe('আপেল');

    // Without a locale the request language (the account's) is used.
    $this->getJson(lessonPath($inReview['id'], 'preview'))->assertOk()->assertJsonPath('data.locale', 'bn');
    $this->reviewer->forceFill(['locale' => 'en'])->save();
    actAs($this, $this->reviewer->refresh());
    $this->getJson(lessonPath($inReview['id'], 'preview'))->assertOk()->assertJsonPath('data.locale', 'en');

    $this->getJson(lessonPath($inReview['id'], 'preview').'?locale=fr')->assertUnprocessable()->assertJsonValidationErrors(['locale']);
    $this->getJson(lessonPath(newUlid(), 'preview'))->assertNotFound();
});

it('previews an incomplete draft in Bangla with empty required text', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline);
    $document = lessonDocument($draft, ['title' => ['bn' => null, 'en' => null]]);
    $document['variants']['primary'][0]['translations']['bn'] = ['text' => null];
    $document['variants']['simpler_words'] = [blockInput('heading', null)];
    saveLessonVia($this, $draft['id'], $document)->assertOk();

    $preview = $this->getJson(lessonPath($draft['id'], 'preview').'?locale=en')
        ->assertOk()
        ->assertJsonStructure(['data' => LESSON_DELIVERY])
        ->json('data');

    expect($preview['locale'])->toBe('bn')
        ->and($preview['available_locales'])->toBe(['bn'])
        ->and($preview['document_sha256'])->toBeNull()
        ->and($preview['published_at'])->toBeNull()
        ->and($preview['title'])->toBe('')
        ->and($preview['variants'][0]['blocks'][0]['text'])->toBe('')
        ->and($preview['variants'][1]['variant'])->toBe('simpler_words')
        ->and($preview['variants'][1]['blocks'][0]['text'])->toBe('');
});

it('previews a lesson version in every status', function (string $status) {
    $content = contentFor($this->outline['curriculum'], $this->author);
    $version = contentVersionFor($content, $this->outline['version'], $this->author, $this->outline['topics'][0], ['status' => $status], $this->reviewer);
    $block = blockFor($version, BlockType::Heading);
    blockTranslationFor($block, 'bn', ['text' => 'গুণ কী']);

    actAs($this, $this->reviewer);
    $preview = $this->getJson(lessonPath($version->id, 'preview'))->assertOk()->json('data');

    expect($preview['version_id'])->toBe($version->id)
        ->and($preview['title'])->toBe('পরীক্ষামূলক পাঠ')
        ->and($preview['variants'])->toBe([['variant' => 'primary', 'blocks' => [['id' => $block->id, 'lineage_id' => $block->lineage_id, 'type' => 'heading', 'text' => 'গুণ কী']],
            'deck' => ['source' => 'blocks', 'slides' => [[
                'kind' => 'blocks', 'index' => 1, 'key' => $block->lineage_id, 'hold_ms' => 6000, 'block_lineage_ids' => [$block->lineage_id], 'narration_lineage_id' => null,
            ]]],
        ]])
        ->and($preview['textbook']['topic']['id'])->toBe($this->outline['topics'][0]->id);
})->with(['draft', 'in_review', 'published', 'superseded', 'withdrawn', 'discarded']);

it('previews a concept lesson without a textbook reference', function () {
    $draft = lessonDraftVia($this, $this->author, $this->outline, ['anchor' => 'concept', 'curriculum_topic_id' => null, 'learning_concept_ids' => [$this->outline['concepts']['foundation']->id]]);

    $this->getJson(lessonPath($draft['id'], 'preview'))
        ->assertOk()
        ->assertJsonPath('data.anchor', 'concept')
        ->assertJsonPath('data.textbook', null)
        ->assertJsonPath('data.concepts.0.learning_concept_id', $this->outline['concepts']['foundation']->id);
});

// ---------------------------------------------------------------------------
// The list and the review queue
// ---------------------------------------------------------------------------

it('filters the list by status per lesson', function (string $status, array $expected) {
    $topic = $this->outline['topics'][0];
    $pin = $this->outline['version'];
    $make = function (string $name, array $statuses) use ($topic, $pin): string {
        $content = contentFor($this->outline['curriculum'], $this->author);

        foreach ($statuses as $versionStatus) {
            contentVersionFor($content, $pin, $this->author, $topic, ['status' => $versionStatus], $this->reviewer);
        }

        DB::table('content_version_translations')->whereIn('content_version_id', ContentVersion::query()->where('content_id', $content->id)->pluck('id'))->update(['title' => $name]);

        return $content->id;
    };

    $ids = [
        'published' => $make('published', ['published']),
        'draft' => $make('draft', ['draft']),
        'in_review' => $make('in_review', ['in_review']),
        'withdrawn' => $make('withdrawn', ['withdrawn']),
        'published_with_draft' => $make('published_with_draft', ['published', 'draft']),
        'all_discarded' => $make('all_discarded', ['discarded']),
        'withdrawn_then_discarded' => $make('withdrawn_then_discarded', ['withdrawn', 'discarded']),
    ];

    actAs($this, $this->reviewer);
    $rows = $this->getJson('/api/v1/admin/contents?status='.$status.'&per_page=50')
        ->assertOk()
        ->assertJsonStructure(['data' => ['*' => CONTENT_LIST_ROW], 'links', 'meta'])
        ->json('data');

    expect(array_column($rows, 'id'))->toEqualCanonicalizing(array_map(fn (string $key): string => $ids[$key], $expected));
})->with([
    'any' => ['any', ['published', 'draft', 'in_review', 'withdrawn', 'published_with_draft', 'all_discarded', 'withdrawn_then_discarded']],
    'published' => ['published', ['published', 'published_with_draft']],
    'open' => ['open', ['draft', 'in_review', 'published_with_draft']],
    'draft' => ['draft', ['draft', 'published_with_draft']],
    'in_review' => ['in_review', ['in_review']],
    'withdrawn' => ['withdrawn', ['withdrawn', 'withdrawn_then_discarded']],
]);

it('shows a list row from the latest version that is not discarded', function () {
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, ['curriculum_exercise_id' => $this->outline['exercise']->id]);

    actAs($this, $this->author);
    $draft = $this->postJson("/api/v1/admin/contents/{$published['content_id']}/versions", [])->assertCreated()->json('data');
    $document = lessonDocumentFrom($draft);
    $document['title']['bn'] = 'নতুন শিরোনাম';
    $document['variants']['real_life'] = [blockInput('example', ['problem' => '৩ × ২', 'steps' => [], 'answer' => '৬'])];
    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    $row = $this->getJson('/api/v1/admin/contents')->assertOk()->json('data.0');

    expect($row['id'])->toBe($published['content_id'])
        ->and($row['title'])->toBe(['bn' => 'নতুন শিরোনাম', 'en' => null])
        ->and($row['latest_version_id'])->toBe($draft['id'])
        ->and($row['topic'])->toBe(['lineage_id' => $this->outline['topics'][0]->lineage_id, 'chapter_number' => 1, 'title' => ['bn' => 'পরীক্ষামূলক বিষয়', 'en' => null], 'page_start' => 2, 'page_end' => 10])
        ->and($row['exercise'])->toBe(['page_number' => 5, 'label' => '3'])
        ->and($row['published'])->toMatchArray(['version_id' => $published['id'], 'version_number' => 1, 'variants' => ['primary'], 'outdated' => false])
        ->and($row['open'])->toMatchArray(['version_id' => $draft['id'], 'version_number' => 2, 'status' => 'draft', 'is_own' => true, 'submitted_at' => null, 'variants' => ['primary', 'real_life']])
        ->and($row['open']['author'])->toBe(['id' => $this->author->id, 'display_name' => $this->author->display_name]);

    // Discarding the draft brings back the published version's title.
    $this->postJson(lessonPath($draft['id'], 'discard'), ['version' => $saved['version']])->assertOk();

    $row = $this->getJson('/api/v1/admin/contents')->assertOk()->json('data.0');

    expect($row['title']['bn'])->toBe('পরীক্ষামূলক পাঠ')
        ->and($row['latest_version_id'])->toBe($published['id'])
        ->and($row['open'])->toBeNull();

    // Search matches the title the row shows; the other filters narrow it.
    expect($this->getJson('/api/v1/admin/contents?q='.rawurlencode('পরীক্ষামূলক'))->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/admin/contents?q='.rawurlencode('নতুন'))->json('data'))->toHaveCount(0)
        ->and($this->getJson('/api/v1/admin/contents?kind=refresher')->json('data'))->toHaveCount(0)
        ->and($this->getJson('/api/v1/admin/contents?anchor=topic')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/admin/contents?curriculum_id='.newUlid())->json('data'))->toHaveCount(0);

    // A republished curriculum makes the published version outdated.
    republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);

    expect($this->getJson('/api/v1/admin/contents')->json('data.0.published.outdated'))->toBeTrue();
});

it('orders the list by the latest change', function () {
    $topic = $this->outline['topics'][0];
    $made = [];

    foreach ([3, 1, 2] as $daysAgo) {
        $content = contentFor($this->outline['curriculum'], $this->author);
        contentVersionFor($content, $this->outline['version'], $this->author, $topic, ['updated_at' => now()->subDays($daysAgo)]);
        $made[$daysAgo] = $content->id;
    }

    actAs($this, $this->author);

    expect(array_column($this->getJson('/api/v1/admin/contents?sort=updated')->assertOk()->json('data'), 'id'))->toBe([$made[1], $made[2], $made[3]])
        ->and(array_column($this->getJson('/api/v1/admin/contents')->json('data'), 'id'))->toBe([$made[1], $made[2], $made[3]]);
});

it('orders the review queue by submission', function () {
    $topic = $this->outline['topics'][0];
    $other = curriculumAuthor('other-author@example.com');
    $made = [];

    foreach ([['author' => $this->author, 'hours' => 2], ['author' => $other, 'hours' => 5], ['author' => $this->reviewer, 'hours' => 1]] as $index => $case) {
        $content = contentFor($this->outline['curriculum'], $case['author']);
        $reviewer = $case['author']->is($this->reviewer) ? $this->author : $this->reviewer;
        contentVersionFor($content, $this->outline['version'], $case['author'], $topic, ['status' => 'in_review', 'submitted_at' => now()->subHours($case['hours'])], $reviewer);
        $made[$index] = $content->id;
    }

    // A draft is not in the queue.
    contentVersionFor(contentFor($this->outline['curriculum'], $this->author), $this->outline['version'], $this->author, $topic);

    actAs($this, $this->reviewer);
    $rows = $this->getJson('/api/v1/admin/contents?status=in_review&sort=submitted')->assertOk()->json('data');

    expect(array_column($rows, 'id'))->toBe([$made[1], $made[0], $made[2]])
        ->and(array_map(fn (array $row): bool => $row['open']['is_own'], $rows))->toBe([false, false, true])
        ->and(array_column(array_column($rows, 'open'), 'status'))->toBe(['in_review', 'in_review', 'in_review']);

    $this->getJson('/api/v1/admin/contents?sort=submitted')->assertUnprocessable()->assertJsonValidationErrors(['sort']);
    $this->getJson('/api/v1/admin/contents?status=draft&sort=submitted')->assertUnprocessable()->assertJsonValidationErrors(['sort']);
    $this->getJson('/api/v1/admin/contents?status=unknown')->assertUnprocessable()->assertJsonValidationErrors(['status']);
});
