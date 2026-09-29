<?php

/*
| The Phase 3 audit trail (spec §8, §10.1 B7): a full flow through staff
| management, curriculum and lesson authoring and review, media upload and
| cleanup. Refusals (a self-review attempt, an author-only refusal, a
| refused role change and a refused staff email) are audited after their
| transaction rolls back, and every Phase 3 audit row carries allow-listed
| identifiers only: never a title, block text, label, message, reason,
| email or filename.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditRecorder;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('content_media');
});

const AUDIT_SECRETS = [
    // emails
    'writer@example.com', 'audit.author@example.com', 'audit.other@example.com', 'audit.dual@example.com', 'audit.reviewer@example.com', 'audit.admin@example.com',
    // titles, block text, labels, messages, reasons and the filename
    'পরীক্ষামূলক গণিত', 'অডিটের পাঠ', 'Audit lesson', 'গুণ মানে', 'Repeated addition', 'অডিটের ছবি', 'পরীক্ষামূলক অধ্যায়',
    'অনুগ্রহ করে উদাহরণ যোগ করুন', 'পাঠটি সাময়িকভাবে সরানো হলো', 'এই খসড়াটি আর লাগবে না', 'audit-picture.png',
];

it('audits a full Phase 3 flow with identifiers only, and every refusal after its rollback', function () {
    $admin = globalAdmin('audit.admin@example.com');
    $author = contentStaffUser([RoleKey::ContentAuthor], 'audit.author@example.com');
    $other = contentStaffUser([RoleKey::ContentAuthor], 'audit.other@example.com');
    $dual = contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], 'audit.dual@example.com');
    $reviewer = contentStaffUser([RoleKey::ContentReviewer], 'audit.reviewer@example.com');
    $staffPassword = UserFactory::PASSWORD;

    // Staff: an account created, a refused email, a refused role change.
    actAs($this, $admin);
    $created = $this->postJson('/api/v1/admin/content-staff', [
        'current_password' => $staffPassword, 'display_name' => 'পরীক্ষামূলক লেখক', 'email' => 'writer@example.com', 'roles' => ['content_author'], 'locale' => 'bn',
    ])->assertCreated()->json('data.member');
    $this->postJson('/api/v1/admin/content-staff', [
        'current_password' => $staffPassword, 'display_name' => 'আরেক লেখক', 'email' => 'writer@example.com', 'roles' => ['content_author'], 'locale' => 'bn',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    $this->patchJson("/api/v1/admin/content-staff/{$admin->id}", [
        'current_password' => $staffPassword, 'revision' => ContentStaffRevision::EMPTY, 'changes' => ['content_author' => true],
    ])->assertUnprocessable()->assertJsonPath('code', 'platform_role.target_ineligible');

    expect(PlatformRoleAssignment::query()->where('user_id', $admin->id)->count())->toBe(1);

    // Curriculum: written by the author + reviewer, who may not publish it.
    $curriculum = inReviewVia($this, $dual, sampleDocument(1, ['textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত', 'en' => null]]));
    actAs($this, $dual);
    $this->postJson("/api/v1/admin/curriculum-versions/{$curriculum['id']}/publish", ['version' => $curriculum['version']])
        ->assertForbidden()->assertJsonPath('code', 'curriculum_version.self_review_forbidden');

    expect(CurriculumVersion::query()->findOrFail($curriculum['id'])->status->value)->toBe('in_review');

    actAs($this, $reviewer);
    $this->postJson("/api/v1/admin/curriculum-versions/{$curriculum['id']}/publish", ['version' => $curriculum['version']])->assertOk();

    // Media: an upload with a label and a filename.
    actAs($this, $author);
    $image = $this->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('audit-picture.png', pngBytes()), 'label' => 'অডিটের ছবি'], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');

    // Lesson: created by the author; another author may not change it.
    $topic = DB::table('curriculum_topics')->where('curriculum_version_id', $curriculum['id'])->orderBy('position')->value('id');
    $draft = $this->postJson('/api/v1/admin/contents', [
        'curriculum_id' => $curriculum['curriculum']['id'], 'kind' => 'lesson', 'anchor' => 'topic', 'curriculum_topic_id' => $topic,
        'learning_concept_ids' => [DB::table('learning_concepts')->where('key', 'test_multiplication')->value('id')],
        'title' => ['bn' => 'অডিটের পাঠ', 'en' => 'Audit lesson'],
    ])->assertCreated()->json('data');
    $document = lessonDocument($draft, [
        'title' => ['bn' => 'অডিটের পাঠ', 'en' => null],
        'variants' => [
            'primary' => [
                blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]]),
                blockInput('image', ['alt' => 'অডিটের ছবি', 'caption' => null], null, ['decorative' => false], $image['id']),
            ],
            'simpler_words' => [], 'drawing' => [], 'real_life' => [], 'small_steps' => [],
        ],
    ]);

    actAs($this, $other);
    saveLessonVia($this, $draft['id'], $document)->assertForbidden()->assertJsonPath('code', 'content_version.author_only');

    expect(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($draft['version']);

    actAs($this, $author);
    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');
    $submitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $saved['version']])->assertOk()->json('data');

    actAs($this, $reviewer);
    $changes = $this->postJson(lessonPath($draft['id'], 'request-changes'), ['version' => $submitted['version'], 'message' => 'অনুগ্রহ করে উদাহরণ যোগ করুন।'])->assertOk()->json('data');

    actAs($this, $author);
    $resubmitted = $this->postJson(lessonPath($draft['id'], 'submit'), ['version' => $changes['version']])->assertOk()->json('data');

    actAs($this, $reviewer);
    $published = $this->postJson(lessonPath($draft['id'], 'publish'), ['version' => $resubmitted['version']])->assertOk()->json('data');

    // A second version supersedes the first, and is then withdrawn.
    actAs($this, $author);
    $next = $this->postJson("/api/v1/admin/contents/{$draft['content_id']}/versions", [])->assertCreated()->json('data');
    $nextSaved = saveLessonVia($this, $next['id'], lessonDocumentFrom($next))->assertOk()->json('data');
    $nextSubmitted = $this->postJson(lessonPath($next['id'], 'submit'), ['version' => $nextSaved['version']])->assertOk()->json('data');
    actAs($this, $reviewer);
    $nextPublished = $this->postJson(lessonPath($next['id'], 'publish'), ['version' => $nextSubmitted['version']])->assertOk()->json('data');
    $this->postJson(lessonPath($next['id'], 'withdraw'), ['version' => $nextPublished['version'], 'reason' => 'পাঠটি সাময়িকভাবে সরানো হলো।'])->assertOk();

    // A third draft is discarded by the reviewer with a reason.
    actAs($this, $author);
    $third = $this->postJson("/api/v1/admin/contents/{$draft['content_id']}/versions", [])->assertCreated()->json('data');
    actAs($this, $reviewer);
    $this->postJson(lessonPath($third['id'], 'discard'), ['version' => $third['version'], 'reason' => 'এই খসড়াটি আর লাগবে না।'])->assertOk();

    // A new curriculum draft is discarded with a reason.
    actAs($this, $dual);
    $curriculumDraft = $this->postJson("/api/v1/admin/curricula/{$curriculum['curriculum']['id']}/versions", [
        'textbook_edition' => '২০২৮', 'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত'],
    ])->assertCreated()->json('data');
    actAs($this, $reviewer);
    $this->postJson("/api/v1/admin/curriculum-versions/{$curriculumDraft['id']}/discard", ['version' => $curriculumDraft['version'], 'reason' => 'এই খসড়াটি আর লাগবে না।'])->assertOk();

    // The author loses the last role: access revoked.
    actAs($this, $admin);
    $this->patchJson("/api/v1/admin/content-staff/{$other->id}", [
        'current_password' => $staffPassword,
        'revision' => ContentStaffRevision::of(ContentStaffRevision::assignments([$other->id])->get()),
        'changes' => ['content_author' => false],
    ])->assertOk();

    // The cleanup removes a stale reservation.
    $stale = mediaAssetFor($author, MediaKind::Audio, ['status' => MediaStatus::Uploading]);
    DB::table('media_assets')->where('id', $stale->id)->update(['created_at' => now()->subMinutes(61)]);
    $this->artisan('vth:content-media:clean')->assertSuccessful();

    // ------------------------------------------------------------ the trail
    $phase3 = AuditLog::query()
        ->where(fn ($query) => $query
            ->where('event', 'like', 'content%')
            ->orWhere('event', 'like', 'curriculum%')
            ->orWhere('event', 'like', 'learning_concept.%')
            ->orWhere('event', 'like', 'media_asset.%')
            ->orWhere('event', 'like', 'platform_role.%'))
        ->orderBy('occurred_at')
        ->orderBy('id')
        ->get();

    expect($phase3->pluck('event')->unique()->sort()->values()->all())->toBe([
        'content.created',
        'content_staff.access_revoked',
        'content_staff.account_created',
        'content_staff.account_refused',
        'content_version.changes_requested',
        'content_version.created',
        'content_version.discarded',
        'content_version.published',
        'content_version.refused',
        'content_version.saved',
        'content_version.submitted',
        'content_version.superseded',
        'content_version.withdrawn',
        'curriculum.created',
        'curriculum_version.created',
        'curriculum_version.discarded',
        'curriculum_version.published',
        'curriculum_version.refused',
        'curriculum_version.saved',
        'curriculum_version.submitted',
        'learning_concept.created',
        'media_asset.cleaned',
        'media_asset.uploaded',
        'platform_role.change_refused',
        'platform_role.granted',
        'platform_role.revoked',
    ]);

    foreach ($phase3 as $event) {
        expect(array_diff(array_keys($event->properties ?? []), AuditRecorder::ALLOWED_PROPERTIES))->toBe([], $event->event);
    }

    $trail = $phase3->map(fn (AuditLog $event): array => $event->only(['event', 'subject_type', 'subject_id', 'properties']))->toJson(JSON_UNESCAPED_UNICODE);

    foreach (AUDIT_SECRETS as $secret) {
        expect($trail)->not->toContain($secret);
    }

    // The refusals, written outside their rolled-back transactions.
    $selfReview = AuditLog::query()->where('event', 'curriculum_version.refused')->sole();
    $authorOnly = AuditLog::query()->where('event', 'content_version.refused')->sole();
    $roleChange = AuditLog::query()->where('event', 'platform_role.change_refused')->sole();
    $email = AuditLog::query()->where('event', 'content_staff.account_refused')->sole();

    expect([$selfReview->actor_user_id, $selfReview->subject_type, $selfReview->subject_id, $selfReview->properties])
        ->toEqual([$dual->id, 'curriculum_version', $curriculum['id'], ['curriculum_version_id' => $curriculum['id'], 'reason_code' => 'self_review_forbidden']])
        ->and([$authorOnly->actor_user_id, $authorOnly->subject_type, $authorOnly->subject_id, $authorOnly->properties])
        ->toEqual([$other->id, 'content_version', $draft['id'], ['content_version_id' => $draft['id'], 'reason_code' => 'author_only']])
        ->and([$roleChange->actor_user_id, $roleChange->subject_type, $roleChange->subject_id, $roleChange->properties ?? []])
        ->toBe([$admin->id, 'user', $admin->id, []])
        ->and([$email->subject_type, $email->subject_id, $email->properties])
        ->toBe(['user', null, ['identity_types' => ['email']]]);

    // Identifiers the owning slices record.
    $publishedEvent = AuditLog::query()->where('event', 'content_version.published')->where('subject_id', $published['id'])->sole();
    $savedEvent = AuditLog::query()->where('event', 'content_version.saved')->where('subject_id', $draft['id'])->sole();
    $upload = AuditLog::query()->where('event', 'media_asset.uploaded')->sole();
    $cleaned = AuditLog::query()->where('event', 'media_asset.cleaned')->sole();
    $superseded = AuditLog::query()->where('event', 'content_version.superseded')->sole();

    expect($publishedEvent->properties)->toEqual([
        'content_id' => $draft['content_id'], 'content_version_id' => $published['id'], 'version' => $published['version'],
        'from_status' => 'in_review', 'to_status' => 'published', 'sha256' => $published['document_sha256'],
    ])
        ->and(array_keys($savedEvent->properties))->toEqualCanonicalizing(['content_id', 'content_version_id', 'curriculum_version_id', 'topic_id', 'version', 'block_count', 'locales', 'question_count', 'slide_count'])
        ->and($savedEvent->properties['block_count'])->toBe(2)
        ->and([$savedEvent->properties['question_count'], $savedEvent->properties['slide_count']])->toBe([0, 0])
        ->and($upload->properties)->toEqual([
            'media_id' => $image['id'], 'kind' => 'image', 'mime_type' => 'image/webp', 'size_bytes' => $image['size_bytes'],
            'sha256' => DB::table('media_assets')->where('id', $image['id'])->value('sha256'),
        ])
        ->and([$cleaned->actor_type, $cleaned->actor_user_id, $cleaned->properties])->toEqual(['system', null, ['media_id' => $stale->id, 'kind' => 'audio']])
        ->and($superseded->subject_id)->toBe($published['id'])
        ->and(AuditLog::query()->where('event', 'platform_role.granted')->where('subject_id', $created['user_id'])->sole()->properties)
        ->toEqual(['role' => 'content_author', 'assignment_id' => PlatformRoleAssignment::query()->where('user_id', $created['user_id'])->value('id')])
        ->and(AuditLog::query()->where('event', 'content_staff.access_revoked')->sole()->subject_id)->toBe($other->id);
});
