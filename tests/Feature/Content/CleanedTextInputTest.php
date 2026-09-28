<?php

/*
| Plain-text fields are cleaned (PlainText) before they are validated, so a
| length rule counts what is stored (Phase 3, spec §5.2, §5.7, §5.11): a
| reason, message, label, edition or title made only of control or bidi
| characters is refused with 422 on its field, never stored empty and never
| refused by a database CHECK (500). Concept ids that differ only in letter
| case are one id.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Content\Models\ContentVersionEvent;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const BIDI_ONLY = "\u{202E}\u{202E}\u{202E}\u{202E}\u{202E}\u{2066}\u{2067}\u{2068}\u{2069}\u{202A}";

beforeEach(function () {
    Storage::fake('content_media');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
});

it('refuses a withdrawal reason made only of bidi controls and stores a cleaned one', function () {
    $outline = lessonOutline($this->author, $this->reviewer);
    $published = publishedLessonVia($this, $this->author, $this->reviewer, $outline);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => BIDI_ONLY])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['reason']);
    $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => "ভুল\u{202E}\x01\x02\x03\x04\x05\x06\x07"])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    $withdrawn = $this->postJson(lessonPath($published['id'], 'withdraw'), ['version' => $published['version'], 'reason' => "\u{202E}ভুল তথ্য পাওয়া গেছে।\x01"])
        ->assertOk()
        ->json('data');

    expect($withdrawn['history']['entries'][0]['message'])->toBe('ভুল তথ্য পাওয়া গেছে।')
        ->and(ContentVersionEvent::query()->where('event', 'withdrawn')->sole()->message)->toBe('ভুল তথ্য পাওয়া গেছে।');
});

it('refuses a lesson review message and a discard reason that are too short once cleaned', function () {
    $outline = lessonOutline($this->author, $this->reviewer);
    $inReview = lessonInReviewVia($this, $this->author, $outline);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'request-changes'), ['version' => $inReview['version'], 'message' => BIDI_ONLY])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);
    $this->postJson(lessonPath($inReview['id'], 'discard'), ['version' => $inReview['version'], 'reason' => 'a'.substr(BIDI_ONLY, 0, 27)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    expect(ContentVersionEvent::query()->whereIn('event', ['changes_requested', 'discarded'])->exists())->toBeFalse();
});

it('refuses a curriculum review message and discard reason made only of bidi controls', function () {
    $inReview = inReviewVia($this, $this->author);

    actAs($this, $this->reviewer);
    $this->postJson("/api/v1/admin/curriculum-versions/{$inReview['id']}/request-changes", ['version' => $inReview['version'], 'message' => BIDI_ONLY])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);
    $this->postJson("/api/v1/admin/curriculum-versions/{$inReview['id']}/discard", ['version' => $inReview['version'], 'reason' => BIDI_ONLY])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);

    expect(DB::table('curriculum_version_events')->whereIn('event', ['changes_requested', 'discarded'])->exists())->toBeFalse();
});

it('refuses a textbook edition made only of control characters with 422, not a database error', function () {
    actAs($this, $this->author);
    $curriculumId = $this->postJson('/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId('mathematics')])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/admin/curricula/{$curriculumId}/versions", ['textbook_edition' => "\x01", 'textbook_title' => ['bn' => "\u{202E}"]])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['textbook_edition', 'textbook_title.bn']);

    expect(DB::table('curriculum_versions')->count())->toBe(0);
});

it('refuses a media label made only of control characters with 422, not a database error', function () {
    actAs($this, $this->author);

    foreach (["\u{202E}", "\x01\x02", " \u{2066} "] as $label) {
        $this->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('label.png', pngBytes()), 'label' => $label], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonValidationErrors(['label']);
    }

    expect(MediaAsset::query()->count())->toBe(0)
        ->and(Storage::disk('content_media')->allFiles())->toBe([]);
});

it('refuses a lesson title made only of control characters, and one concept id sent in two letter cases', function () {
    $outline = lessonOutline($this->author, $this->reviewer);
    $concept = $outline['concepts']['first']->id;

    createLessonVia($this, $this->author, $outline, ['title' => ['bn' => "\u{202E}\x01", 'en' => null]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.bn']);

    createLessonVia($this, $this->author, $outline, ['anchor' => 'concept', 'curriculum_topic_id' => null, 'learning_concept_ids' => [strtolower($concept), strtoupper($concept)]])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['learning_concept_ids.1']);

    expect(DB::table('contents')->count())->toBe(0);
});
