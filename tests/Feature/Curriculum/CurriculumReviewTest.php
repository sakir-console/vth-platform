<?php

/*
| Curriculum review (Phase 3, spec §5.1, §5.3, §5.4, §8): submit problems and
| the frozen hash, four-eyes request-changes and publish, supersession,
| discard rules cell by cell, version pins on every transition, the
| placement impact and the audit trail.
*/

require_once __DIR__.'/../../Helpers/Content.php';

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumDocumentHash;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
});

function versionPath(string $id, string $action = ''): string
{
    return "/api/v1/admin/curriculum-versions/{$id}".($action === '' ? '' : "/{$action}");
}

/**
 * @return list<string>
 */
function problemCodes(array $body): array
{
    return array_values(array_unique(array_column($body['problems'], 'code')));
}

it('refuses to submit an incomplete draft with every problem code', function (callable $change, string $code, ?string $idKey) {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $change($document);
    $saved = saveVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect(problemCodes($saved))->toContain($code);

    $body = $this->postJson(versionPath($draft['id'], 'submit'), ['version' => $saved['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'curriculum_version.incomplete')
        ->assertJsonPath('message', __('api.errors.curriculum_version_incomplete'))
        ->json();

    $problem = collect($body['problems'])->firstWhere('code', $code);

    expect($body['problem_count'])->toBe(count($body['problems']))
        ->and($problem)->not->toBeNull()
        ->and(array_keys($problem))->toBe($idKey === null ? ['code'] : ['code', $idKey])
        ->and(CurriculumVersion::query()->findOrFail($draft['id'])->status->value)->toBe('draft');
})->with([
    'textbook title missing' => [fn (array &$d) => $d['textbook_title']['bn'] = null, 'textbook_title_missing', null],
    'no chapters' => [function (array &$d) {
        $d['chapters'] = [];
    }, 'no_chapters', null],
    'chapter title missing' => [fn (array &$d) => $d['chapters'][0]['title']['bn'] = null, 'chapter_title_missing', 'chapter_id'],
    'chapter pages missing' => [function (array &$d) {
        $d['chapters'][0]['page_start'] = null;
        $d['chapters'][0]['page_end'] = null;
    }, 'chapter_pages_missing', 'chapter_id'],
    'chapter without topics' => [function (array &$d) {
        $d['chapters'][] = ['id' => null, 'number' => 5, 'page_start' => 36, 'page_end' => 40, 'title' => ['bn' => 'অধ্যায় ৫', 'en' => null], 'topics' => []];
    }, 'chapter_without_topics', 'chapter_id'],
    'topic title missing' => [fn (array &$d) => $d['chapters'][0]['topics'][1]['title']['bn'] = null, 'topic_title_missing', 'topic_id'],
    'topic pages missing' => [function (array &$d) {
        $d['chapters'][0]['topics'][1]['page_start'] = null;
        $d['chapters'][0]['topics'][1]['page_end'] = null;
    }, 'topic_pages_missing', 'topic_id'],
    'topic outside its chapter' => [fn (array &$d) => $d['chapters'][0]['topics'][1]['page_end'] = 36, 'topic_outside_chapter', 'topic_id'],
    'topic without concepts' => [function (array &$d) {
        $d['chapters'][0]['topics'][0]['concepts'] = [['key' => 'test_multiplication', 'relation' => 'introduces']];
        $d['chapters'][0]['topics'][] = ['id' => null, 'page_start' => 30, 'page_end' => 31, 'title' => ['bn' => 'বিষয় ৩', 'en' => null], 'exercises' => [], 'concepts' => []];
    }, 'topic_without_concepts', 'topic_id'],
    'exercise outside its topic' => [fn (array &$d) => $d['chapters'][0]['topics'][0]['exercises'][0]['page_number'] = 30, 'exercise_outside_topic', 'exercise_id'],
    'pages beyond the page count' => [fn (array &$d) => $d['page_count'] = 30, 'pages_beyond_page_count', 'chapter_id'],
    'no taught concepts' => [function (array &$d) {
        $d['concepts'] = [$d['concepts'][0]];
        $d['chapters'][0]['topics'][0]['concepts'] = [['key' => 'test_times_tables', 'relation' => 'practises']];
        $d['chapters'][0]['topics'][1]['concepts'] = [['key' => 'test_times_tables', 'relation' => 'practises']];
        $d['prerequisites'] = [];
    }, 'no_taught_concepts', null],
    'concept name missing' => [fn (array &$d) => $d['concepts'][2]['name']['bn'] = null, 'concept_name_missing', 'learning_concept_id'],
    'taught concept not introduced' => [fn (array &$d) => $d['chapters'][0]['topics'][1]['concepts'][0]['relation'] = 'practises', 'taught_concept_not_introduced', 'learning_concept_id'],
    'foundation level missing' => [fn (array &$d) => $d['concepts'][0]['level_number'] = null, 'foundation_level_missing', 'learning_concept_id'],
    'English title only' => [fn (array &$d) => $d['chapters'][0]['title']['en'] = 'Test chapter 4', 'english_incomplete', null],
    'English chapter missing' => [fn (array &$d) => $d['textbook_title']['en'] = 'Test mathematics', 'english_incomplete', 'chapter_id'],
]);

it('reports each English gap once any English text exists', function () {
    $draft = draftVia($this, $this->author);
    $document = sampleDocument($draft['version']);
    $document['concepts'][1]['name']['en'] = 'Multiplication';
    $document['concepts'][1]['description']['en'] = 'Multiplication as repeated addition.';
    $saved = saveVia($this, $draft['id'], $document)->assertOk()->json('data');
    $english = array_values(array_filter($saved['problems'], fn (array $problem) => $problem['code'] === 'english_incomplete'));

    expect($english)->toBe([
        ['code' => 'english_incomplete'],
        ['code' => 'english_incomplete', 'chapter_id' => $saved['chapters'][0]['id']],
        ['code' => 'english_incomplete', 'topic_id' => $saved['chapters'][0]['topics'][0]['id']],
        ['code' => 'english_incomplete', 'topic_id' => $saved['chapters'][0]['topics'][1]['id']],
        ...array_map(fn (array $concept) => ['code' => 'english_incomplete', 'learning_concept_id' => $concept['learning_concept_id']], array_values(array_filter($saved['concepts'], fn (array $concept) => $concept['key'] !== 'test_multiplication'))),
    ]);
});

it('stores the frozen hash at submit and freezes the version', function () {
    $inReview = inReviewVia($this, $this->author);
    $version = CurriculumVersion::query()->findOrFail($inReview['id']);

    expect($inReview)
        ->status->toBe('in_review')
        ->document_sha256->toBe(CurriculumDocumentHash::forVersion($version))
        ->submitted_at->not->toBeNull()
        ->problems->toBe([])
        ->allowed_actions->toBe(['save' => false, 'submit' => false, 'request_changes' => false, 'publish' => false, 'discard' => false])
        ->and($inReview['history']['entries'][0])->toMatchArray(['event' => 'submitted', 'from_status' => 'draft', 'to_status' => 'in_review']);

    $this->postJson(versionPath($inReview['id'], 'submit'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition')
        ->assertJsonPath('status', 'in_review');
});

it('lets only another reviewer request changes, with a message of at least ten characters', function () {
    $inReview = inReviewVia($this, $this->author);

    $this->postJson(versionPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'অনুগ্রহ করে ঠিক করুন।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');

    $dual = contentDual();
    $ownDraft = draftVia($this, $dual, 'bangla');
    $ownSaved = saveVia($this, $ownDraft['id'], sampleDocument($ownDraft['version']))->assertOk()->json('data');
    $ownInReview = $this->postJson(versionPath($ownDraft['id'], 'submit'), ['version' => $ownSaved['version']])->assertOk()->json('data');

    $this->postJson(versionPath($ownDraft['id'], 'request-changes'), ['version' => $ownInReview['version'], 'message' => 'নিজের সংস্করণে পরিবর্তন।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'curriculum_version.self_review_forbidden');
    $this->postJson(versionPath($ownDraft['id'], 'publish'), ['version' => $ownInReview['version']])
        ->assertForbidden()
        ->assertJsonPath('code', 'curriculum_version.self_review_forbidden');

    expect(AuditLog::query()->where('event', 'curriculum_version.refused')->pluck('properties')->all())->toEqual([
        ['curriculum_version_id' => $ownDraft['id'], 'reason_code' => 'self_review_forbidden'],
        ['curriculum_version_id' => $ownDraft['id'], 'reason_code' => 'self_review_forbidden'],
    ]);

    actAs($this, $this->reviewer);
    $this->postJson(versionPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'ছোট'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);

    $draft = $this->postJson(versionPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'অধ্যায় ৪-এর পৃষ্ঠাগুলো মিলিয়ে দেখুন।'])
        ->assertOk()
        ->json('data');

    expect($draft)
        ->status->toBe('draft')
        ->document_sha256->toBeNull()
        ->submitted_at->toBeNull()
        ->version->toBe($inReview['version'] + 1)
        ->and($draft['history']['entries'][0])->toMatchArray(['event' => 'changes_requested', 'message' => 'অধ্যায় ৪-এর পৃষ্ঠাগুলো মিলিয়ে দেখুন।']);
});

it('publishes after superseding the current version, and increments version on every transition', function () {
    $first = publishedVia($this, $this->author, $this->reviewer);

    expect($first)
        ->status->toBe('published')
        ->published_by->toBe(['id' => $this->reviewer->id, 'display_name' => $this->reviewer->display_name])
        ->published_at->not->toBeNull();

    $second = inReviewVia($this, $this->author, null);
    $secondDraftVersion = CurriculumVersion::query()->findOrFail($second['id']);
    expect($secondDraftVersion->version)->toBe(3);

    actAs($this, $this->reviewer);
    $published = $this->postJson(versionPath($second['id'], 'publish'), ['version' => $second['version']])->assertOk()->json('data');
    $old = CurriculumVersion::query()->findOrFail($first['id']);

    expect($published['status'])->toBe('published')
        ->and($published['version'])->toBe($second['version'] + 1)
        ->and($old->status->value)->toBe('superseded')
        ->and($old->superseded_at)->not->toBeNull()
        ->and($old->version)->toBe($first['version'] + 1)
        ->and(DB::table('curriculum_version_events')->where('curriculum_version_id', $first['id'])->where('event', 'superseded')->value('actor_user_id'))->toBe($this->reviewer->id)
        ->and(CurriculumVersion::query()->where('curriculum_id', $first['curriculum']['id'])->where('status', 'published')->pluck('id')->all())->toBe([$second['id']]);
});

it('refuses a publish sent with the version read before a request for changes', function () {
    $inReview = inReviewVia($this, $this->author);
    actAs($this, $this->reviewer);
    $draft = $this->postJson(versionPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => 'অনুগ্রহ করে আবার দেখুন।'])->assertOk()->json('data');

    actAs($this, $this->author);
    $resubmitted = $this->postJson(versionPath($inReview['id'], 'submit'), ['version' => $draft['version']])->assertOk()->json('data');

    expect($resubmitted['status'])->toBe('in_review')
        ->and($resubmitted['version'])->toBe($inReview['version'] + 2)
        ->and($resubmitted['document_sha256'])->toBe($inReview['document_sha256']);

    actAs($this, $this->reviewer);
    $this->postJson(versionPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.resource_conflict'), 'code' => 'resource.conflict', 'version' => $resubmitted['version']]);
});

it('refuses to publish a document changed after submission', function () {
    $inReview = inReviewVia($this, $this->author);
    DB::table('curriculum_chapter_translations')->where('curriculum_chapter_id', $inReview['chapters'][0]['id'])->where('locale', 'bn')->update(['title' => 'গোপনে বদলানো']);

    actAs($this, $this->reviewer);
    $this->postJson(versionPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertExactJson(['message' => __('api.errors.curriculum_version_document_changed'), 'code' => 'curriculum_version.document_changed']);

    expect(CurriculumVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review');
});

it('refuses to publish a document made incomplete even when its hash was recomputed', function () {
    $inReview = inReviewVia($this, $this->author);
    DB::table('curriculum_topic_translations')->where('curriculum_topic_id', $inReview['chapters'][0]['topics'][1]['id'])->delete();
    $version = CurriculumVersion::query()->findOrFail($inReview['id']);
    DB::table('curriculum_versions')->where('id', $version->id)->update(['document_sha256' => CurriculumDocumentHash::forVersion($version)]);

    actAs($this, $this->reviewer);
    $this->postJson(versionPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertUnprocessable()
        ->assertExactJson([
            'message' => __('api.errors.curriculum_version_incomplete'),
            'code' => 'curriculum_version.incomplete',
            'problems' => [['code' => 'topic_title_missing', 'topic_id' => $inReview['chapters'][0]['topics'][1]['id']]],
            'problem_count' => 1,
        ]);

    $after = CurriculumVersion::query()->findOrFail($inReview['id']);
    expect($after->status->value)->toBe('in_review')
        ->and($after->version)->toBe($inReview['version'])
        ->and(DB::table('curriculum_version_events')->where('event', 'published')->exists())->toBeFalse();
});

it('applies the discard rules cell by cell', function () {
    // Owner path: the author discards their own draft without a reason.
    $draft = draftVia($this, $this->author);
    $discarded = $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $draft['version']])->assertOk()->json('data');
    expect($discarded)->status->toBe('discarded')->version->toBe($draft['version'] + 1)
        ->and($discarded['history']['entries'][0])->toMatchArray(['event' => 'discarded', 'message' => null]);

    // An author-only account on another author's draft.
    $draft = draftVia($this, $this->author);
    actAs($this, curriculumAuthor('second.author@example.com'));
    $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $draft['version'], 'reason' => 'অন্যের খসড়া বাতিল করা।'])
        ->assertForbidden()
        ->assertJsonPath('code', 'curriculum_version.author_only');

    // An author-only account on its own version in review.
    actAs($this, $this->author);
    $saved = saveVia($this, $draft['id'], sampleDocument($draft['version']))->assertOk()->json('data');
    $inReview = $this->postJson(versionPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');
    $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $inReview['version']])
        ->assertStatus(409)
        ->assertJsonPath('code', 'curriculum_version.invalid_transition')
        ->assertJsonPath('status', 'in_review');

    // A reviewer: a reason is required, then the discard is applied.
    actAs($this, $this->reviewer);
    $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $inReview['version']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);
    $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $inReview['version'] - 1, 'reason' => 'এই সংস্করণটি আর দরকার নেই।'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');
    $gone = $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $inReview['version'], 'reason' => 'এই সংস্করণটি আর দরকার নেই।'])->assertOk()->json('data');

    expect($gone)->status->toBe('discarded')
        ->and($gone['history']['entries'][0])->toMatchArray(['event' => 'discarded', 'from_status' => 'in_review', 'message' => 'এই সংস্করণটি আর দরকার নেই।'])
        ->and(DB::table('curriculum_versions')->where('id', $draft['id'])->value('discarded_by_user_id'))->toBe($this->reviewer->id);

    // A reviewer on a draft needs a reason too.
    $another = draftVia($this, $this->author);
    actAs($this, $this->reviewer);
    $this->postJson(versionPath($another['id'], 'discard'), ['version' => $another['version']])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    $this->postJson(versionPath($another['id'], 'discard'), ['version' => $another['version'], 'reason' => 'খসড়াটি আর লাগবে না।'])->assertOk();

    // A Global Admin holds neither permission.
    actAs($this, globalAdmin());
    $this->postJson(versionPath($another['id'], 'discard'), ['version' => $another['version'] + 1])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
});

it('refuses every write on published, superseded and discarded versions', function () {
    $first = publishedVia($this, $this->author, $this->reviewer);
    $second = publishedVia($this, $this->author, $this->reviewer);
    $discarded = draftVia($this, $this->author);
    $this->postJson(versionPath($discarded['id'], 'discard'), ['version' => $discarded['version']])->assertOk();

    $cases = [
        [$first['id'], 'superseded'],
        [$second['id'], 'published'],
        [$discarded['id'], 'discarded'],
    ];

    foreach ($cases as [$id, $status]) {
        $version = CurriculumVersion::query()->findOrFail($id);

        actAs($this, $this->author);
        saveVia($this, $id, sampleDocument($version->version))->assertStatus(409)->assertJsonPath('status', $status);
        $this->postJson(versionPath($id, 'submit'), ['version' => $version->version])->assertStatus(409)->assertJsonPath('status', $status);
        $this->postJson(versionPath($id, 'discard'), ['version' => $version->version])->assertStatus(409)->assertJsonPath('status', $status);

        actAs($this, $this->reviewer);
        $this->postJson(versionPath($id, 'request-changes'), ['version' => $version->version, 'message' => 'অনুগ্রহ করে আবার দেখুন।'])->assertStatus(409)->assertJsonPath('status', $status);
        $this->postJson(versionPath($id, 'publish'), ['version' => $version->version])->assertStatus(409)->assertJsonPath('status', $status);
        $this->postJson(versionPath($id, 'discard'), ['version' => $version->version, 'reason' => 'অনুগ্রহ করে বাতিল করুন।'])->assertStatus(409)->assertJsonPath('status', $status);
    }
});

it('counts the placed lessons a new draft would drop', function () {
    $published = publishedVia($this, $this->author, $this->reviewer);
    $pin = CurriculumVersion::query()->findOrFail($published['id']);
    $topic = CurriculumTopic::query()->findOrFail($published['chapters'][0]['topics'][1]['id']);
    $content = contentFor($pin->curriculum, $this->author);
    contentVersionFor($content, $pin, $this->author, $topic, ['status' => ContentVersionStatus::Published], $this->reviewer);

    $next = draftVia($this, $this->author);
    expect($next['placement_impact'])->toBe(['lessons_losing_placement' => 0]);

    $document = documentFrom($next);
    $document['concepts'] = array_values(array_filter($document['concepts'], fn (array $c) => $c['key'] !== 'test_division'));
    $document['chapters'][0]['topics'] = [$document['chapters'][0]['topics'][0]];
    $document['prerequisites'] = [['concept' => 'test_multiplication', 'requires' => 'test_times_tables']];
    $saved = saveVia($this, $next['id'], $document)->assertOk()->json('data');

    expect($saved['placement_impact'])->toBe(['lessons_losing_placement' => 1])
        ->and($published['placement_impact'])->toBeNull();
});

it('writes only allow-listed identifiers to the audit log', function () {
    $first = publishedVia($this, $this->author, $this->reviewer);
    publishedVia($this, $this->author, $this->reviewer);
    $draft = draftVia($this, $this->author);
    actAs($this, $this->reviewer);
    $this->postJson(versionPath($draft['id'], 'discard'), ['version' => $draft['version'], 'reason' => 'এই খসড়াটি আর লাগবে না।'])->assertOk();

    $events = AuditLog::query()->where('event', 'like', 'curriculum%')->orWhere('event', 'like', 'learning_concept%')->get();

    expect($events->pluck('event')->unique()->sort()->values()->all())->toBe([
        'curriculum.created', 'curriculum_version.created', 'curriculum_version.discarded', 'curriculum_version.published',
        'curriculum_version.saved', 'curriculum_version.submitted', 'curriculum_version.superseded', 'learning_concept.created',
    ]);

    foreach ($events as $event) {
        expect(array_diff(array_keys($event->properties ?? []), AuditRecorder::ALLOWED_PROPERTIES))->toBe([])
            ->and(json_encode($event->properties, JSON_UNESCAPED_UNICODE))->not->toContain('পরীক্ষামূলক')->not->toContain('লাগবে');
    }

    $published = AuditLog::query()->where('event', 'curriculum_version.published')->where('subject_id', $first['id'])->sole();
    expect($published->properties)->toEqual([
        'curriculum_id' => $first['curriculum']['id'], 'curriculum_version_id' => $first['id'], 'version' => $first['version'],
        'from_status' => 'in_review', 'to_status' => 'published', 'sha256' => $first['document_sha256'],
    ]);
});
