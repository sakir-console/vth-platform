<?php

/*
| The institute lesson library (Phase 3, spec §4.2, §4.5, §5.9, §5.10, §6.2
| routes 32–38, §6.3 textbook_page, §7 library.ts): the Institute Admin's
| class subjects and an instructor's own classes, the current published
| curriculum tree with its placed lessons, the textbook-page filter, lesson
| delivery with the library media URLs, media resolution through the
| placement, the instructor scope, paused features and refusals.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\Institute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    Storage::fake('content_media');

    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = lessonOutline($this->author, $this->reviewer);

    [$this->institute, $this->admin] = readyInstitute();
    $this->session = academicSessionFor($this->institute, $this->admin, ['status' => AcademicSessionStatus::Active]);
    $this->class = sessionClassFor($this->session, $this->admin);
    $this->section = sectionFor($this->class, $this->admin);
    $this->maths = classSubjectFor($this->class, $this->admin, 'mathematics');
    [$this->teacher, $this->teacherMembership] = instructorMember($this->institute);
    $this->assignment = assignmentFor($this->section, $this->maths, $this->teacherMembership, $this->admin, ['status' => InstructorAssignmentStatus::Active]);
});

if (! function_exists('libraryPath')) {
    function libraryPath(Institute $institute, string $suffix = ''): string
    {
        return institutePath($institute, '/content-library'.$suffix);
    }

    function libraryLessonPath(Institute $institute, ClassSubject $classSubject, string $contentId, string $suffix = ''): string
    {
        return libraryPath($institute, "/class-subjects/{$classSubject->id}/lessons/{$contentId}{$suffix}");
    }

    function assignedPath(Institute $institute, InstructorAssignment|string $assignment, string $suffix = ''): string
    {
        $id = $assignment instanceof InstructorAssignment ? $assignment->id : $assignment;

        return institutePath($institute, "/my-classes/{$id}{$suffix}");
    }

    /**
     * A stored medium with its file on the (fake) content-media disk.
     */
    function storedLibraryMedia(mixed $by, MediaKind $kind = MediaKind::Image): MediaAsset
    {
        $asset = mediaAssetFor($by, $kind);
        Storage::disk('content_media')->put($asset->storage_path, $kind === MediaKind::Image ? 'webp-bytes' : 'mp3-bytes');

        return $asset;
    }

    /**
     * A complete lesson document in both languages with an image and an
     * audio block in the primary variant.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    function libraryLessonDocument(array $draft, string $image, string $audio, array $overrides = []): array
    {
        return lessonDocument($draft, [
            'title' => ['bn' => 'গুণের পাঠ', 'en' => 'Multiplication'],
            'summary' => ['bn' => 'সংক্ষেপ', 'en' => 'Summary'],
            'estimated_minutes' => 8,
            'variants' => [
                'primary' => [
                    blockInput('heading', ['text' => 'গুণ কী'], ['text' => 'What is multiplication']),
                    blockInput('paragraph', ['spans' => [['text' => 'গুণ মানে বারবার যোগ', 'strong' => false]]], ['spans' => [['text' => 'Repeated addition', 'strong' => false]]]),
                    blockInput('image', ['alt' => 'চারটি আপেল', 'caption' => 'আপেল'], ['alt' => 'Four apples', 'caption' => null], ['decorative' => false], $image),
                    blockInput('audio', ['transcript' => 'গুণের গল্প', 'audio_media_id' => $audio], ['transcript' => 'A story', 'audio_media_id' => $audio]),
                ],
                'simpler_words' => [blockInput('paragraph', ['spans' => [['text' => 'সহজ কথায় গুণ', 'strong' => false]]], ['spans' => [['text' => 'Simply put', 'strong' => false]]])],
                'drawing' => [],
                'real_life' => [],
                'small_steps' => [],
            ],
            ...$overrides,
        ]);
    }

    /**
     * @return list<string>
     */
    function libraryRefKeys(): array
    {
        return ['id', 'session' => ['id', 'name', 'status'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']];
    }

    /**
     * @return list<string>
     */
    function librarySummaryKeys(): array
    {
        return ['content_id', 'kind', 'title', 'page_start', 'page_end', 'exercise', 'variants', 'estimated_minutes'];
    }

    /**
     * @return list<string>
     */
    function libraryDeliveryKeys(): array
    {
        return [
            'content_id', 'version_id', 'version_number', 'document_sha256', 'kind', 'anchor', 'locale', 'available_locales',
            'title', 'summary', 'estimated_minutes', 'published_at', 'textbook', 'concepts', 'variants',
        ];
    }
}

/**
 * Publishes a bilingual topic lesson (by default the first topic, with its
 * exercise on page 5 and pages 4–6) with an image and an audio block, as
 * the author and reviewer.
 *
 * @param  array<string, mixed>  $create
 * @param  array<string, mixed>  $document
 * @return array{lesson: array<string, mixed>, image: MediaAsset, audio: MediaAsset}
 */
function publishLibraryLesson(mixed $test, array $outline, array $create = [], array $document = []): array
{
    $image = storedLibraryMedia($test->author);
    $audio = storedLibraryMedia($test->author, MediaKind::Audio);
    $create = ['curriculum_exercise_id' => $outline['exercise']->id, ...$create];
    $detail = [
        'version' => 1,
        'topic' => ['id' => $create['curriculum_topic_id'] ?? $outline['topics'][0]->id],
        'exercise' => ['id' => $create['curriculum_exercise_id']],
        'concepts' => [['learning_concept_id' => $outline['concepts']['first']->id]],
    ];
    $lesson = publishedLessonVia($test, $test->author, $test->reviewer, $outline, libraryLessonDocument($detail, $image->id, $audio->id, ['page_start' => 4, 'page_end' => 6, ...$document]), $create);

    return ['lesson' => $lesson, 'image' => $image, 'audio' => $audio];
}

// ---------------------------------------------------------------------------
// Class subjects (route 32)
// ---------------------------------------------------------------------------

it('lists the class subjects of draft and active sessions only, with the current curriculum or null', function () {
    $bangla = classSubjectFor($this->class, $this->admin, 'bangla');
    classSubjectFor($this->class, $this->admin, 'english', ['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $this->admin->id]);
    $draftSession = academicSessionFor($this->institute, $this->admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
    $draftMaths = classSubjectFor(sessionClassFor($draftSession, $this->admin), $this->admin, 'mathematics');
    $closedSession = academicSessionFor($this->institute, $this->admin, ['name' => '২০২৬', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => AcademicSessionStatus::Closed]);
    classSubjectFor(sessionClassFor($closedSession, $this->admin), $this->admin, 'mathematics');

    $published = publishLibraryLesson($this, $this->outline)['lesson'];

    actAs($this, $this->admin);
    $rows = $this->getJson(libraryPath($this->institute))
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['*' => [
            'class_subject' => libraryRefKeys(),
            'curriculum',
        ]]])
        ->json('data');

    expect(array_column(array_column($rows, 'class_subject'), 'id'))->toBe([$bangla->id, $this->maths->id, $draftMaths->id])
        ->and($rows[0]['class_subject']['session'])->toBe(['id' => $this->session->id, 'name' => '২০২৭', 'status' => 'active'])
        ->and($rows[0]['class_subject']['subject']['key'])->toBe('bangla')
        ->and($rows[0]['class_subject']['level']['key'])->toBe('nctb_class_3')
        ->and($rows[0]['curriculum'])->toBeNull()
        ->and($rows[1]['curriculum'])->toBe([
            'curriculum_id' => $this->outline['curriculum']->id,
            'version_id' => $this->outline['version']->id,
            'textbook_title' => 'পরীক্ষামূলক গণিত',
            'textbook_edition' => '২০২৭',
            'published_at' => $this->outline['version']->published_at->toIso8601String(),
            'lesson_count' => 1,
        ])
        ->and($rows[2]['class_subject']['session']['status'])->toBe('draft')
        ->and($rows[2]['curriculum']['lesson_count'])->toBe(1)
        ->and($published['status'])->toBe('published');
});

it('counts only placed contents, never drafts or withdrawn lessons, and never shows them', function () {
    $placed = publishLibraryLesson($this, $this->outline)['lesson'];
    $draftOnly = lessonDraftVia($this, $this->author, $this->outline, ['curriculum_topic_id' => $this->outline['topics'][1]->id, 'title' => ['bn' => 'খসড়া পাঠ', 'en' => null]]);
    $withdrawn = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($withdrawn['id'], 'withdraw'), ['version' => $withdrawn['version'], 'reason' => 'পাঠটি আবার দেখা দরকার।'])->assertOk();

    // A new draft of the placed lesson changes nothing the library shows.
    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$placed['content_id']}/versions", [])->assertCreated()->json('data');
    saveLessonVia($this, $next['id'], [...lessonDocumentFrom($next), 'title' => ['bn' => 'নতুন খসড়া', 'en' => 'New draft']])->assertOk();

    actAs($this, $this->admin);
    $this->getJson(libraryPath($this->institute))->assertOk()->assertJsonPath('data.0.curriculum.lesson_count', 1);

    $tree = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertOk()->json('data.curriculum');
    $lessons = collect($tree['chapters'])->flatMap(fn (array $chapter) => collect($chapter['topics'])->flatMap(fn (array $topic) => $topic['lessons']))->all();

    expect(array_column($lessons, 'content_id'))->toBe([$placed['content_id']])
        ->and($lessons[0]['title'])->toBe('গুণের পাঠ')
        ->and($tree['concept_lessons'])->toBe([]);

    $this->getJson(libraryLessonPath($this->institute, $this->maths, $draftOnly['content_id']))->assertNotFound();
    $this->getJson(libraryLessonPath($this->institute, $this->maths, $withdrawn['content_id']))->assertNotFound();
    $this->getJson(libraryLessonPath($this->institute, $this->maths, $placed['content_id']))->assertOk()
        ->assertJsonPath('data.version_id', $placed['id'])
        ->assertJsonPath('data.title', 'গুণের পাঠ');

    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$draftOnly['content_id']}"))->assertNotFound();
    $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$withdrawn['content_id']}"))->assertNotFound();
});

// ---------------------------------------------------------------------------
// Curriculum tree (routes 33 and 36)
// ---------------------------------------------------------------------------

it('shows the current curriculum tree with placed lessons and concept groups', function () {
    $first = publishLibraryLesson($this, $this->outline)['lesson'];
    $second = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, [
        'curriculum_topic_id' => $this->outline['topics'][1]->id, 'learning_concept_ids' => [$this->outline['concepts']['second']->id],
    ]);
    $concept = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, [
        'anchor' => 'concept', 'curriculum_topic_id' => null, 'curriculum_exercise_id' => null,
        'learning_concept_ids' => [$this->outline['concepts']['second']->id], 'title' => ['bn' => 'ধারণার পাঠ', 'en' => null],
    ]);

    actAs($this, $this->admin);
    $data = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'class_subject' => libraryRefKeys(),
            'assignment',
            'textbook_page',
            'curriculum' => [
                'curriculum_id', 'version_id', 'version_number', 'textbook_title', 'textbook_edition', 'section_term', 'published_at', 'locale',
                'chapters' => ['*' => ['id', 'lineage_id', 'number', 'title', 'page_start', 'page_end', 'topics' => ['*' => [
                    'id', 'lineage_id', 'position', 'title', 'page_start', 'page_end',
                    'exercises' => ['*' => ['id', 'lineage_id', 'page_number', 'label']],
                    'concepts' => ['*' => ['learning_concept_id', 'key', 'name', 'relation']],
                    'lessons' => ['*' => librarySummaryKeys()],
                ]]]],
                'concept_lessons' => ['*' => ['learning_concept_id', 'key', 'name', 'role', 'level_number', 'lessons' => ['*' => librarySummaryKeys()]]],
            ],
        ]])
        ->json('data');

    $topics = $data['curriculum']['chapters'][0]['topics'];

    expect($data['assignment'])->toBeNull()
        ->and($data['textbook_page'])->toBeNull()
        ->and($data['curriculum'])->toMatchArray([
            'curriculum_id' => $this->outline['curriculum']->id,
            'version_id' => $this->outline['version']->id,
            'version_number' => 1,
            'textbook_title' => 'পরীক্ষামূলক গণিত',
            'section_term' => 'chapter',
            'locale' => 'bn',
        ])
        ->and($data['curriculum']['chapters'][0])->toMatchArray(['number' => 1, 'title' => 'পরীক্ষামূলক অধ্যায়', 'page_start' => 1, 'page_end' => 30])
        ->and($topics[0])->toMatchArray([
            'id' => $this->outline['topics'][0]->id,
            'position' => 1,
            'title' => 'পরীক্ষামূলক বিষয়',
            'page_start' => 2,
            'page_end' => 10,
            'exercises' => [['id' => $this->outline['exercise']->id, 'lineage_id' => $this->outline['exercise']->lineage_id, 'page_number' => 5, 'label' => '3']],
            'concepts' => [['learning_concept_id' => $this->outline['concepts']['first']->id, 'key' => 'test_mathematics_first_idea', 'name' => 'পরীক্ষামূলক ধারণা', 'relation' => 'introduces']],
        ])
        ->and($topics[0]['lessons'])->toBe([[
            'content_id' => $first['content_id'],
            'kind' => 'lesson',
            'title' => 'গুণের পাঠ',
            'page_start' => 4,
            'page_end' => 6,
            'exercise' => ['id' => $this->outline['exercise']->id, 'page_number' => 5, 'label' => '3'],
            'variants' => ['primary', 'simpler_words'],
            'estimated_minutes' => 8,
        ]])
        ->and(array_column($topics[1]['lessons'], 'content_id'))->toBe([$second['content_id']])
        ->and($topics[1]['lessons'][0]['exercise'])->toBeNull()
        ->and($data['curriculum']['concept_lessons'])->toBe([[
            'learning_concept_id' => $this->outline['concepts']['second']->id,
            'key' => 'test_mathematics_second_idea',
            'name' => 'পরীক্ষামূলক ধারণা',
            'role' => 'taught',
            'level_number' => null,
            'lessons' => [[
                'content_id' => $concept['content_id'], 'kind' => 'lesson', 'title' => 'পরীক্ষামূলক পাঠ', 'page_start' => null, 'page_end' => null,
                'exercise' => null, 'variants' => ['primary'], 'estimated_minutes' => null,
            ]],
        ]]);

    // The instructor sees the same tree for their own class, with the assignment.
    actAs($this, $this->teacher);
    $mine = $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertOk()->json('data');

    expect($mine['assignment'])->toBe(['id' => $this->assignment->id, 'section' => ['id' => $this->section->id, 'name' => 'ক']])
        ->and($mine['class_subject']['id'])->toBe($this->maths->id)
        ->and($mine['curriculum'])->toBe($data['curriculum']);
});

it('orders lessons by exercise page and position, then publication time', function () {
    $later = exerciseFor($this->outline['topics'][0], 8, '4', 2);
    $topicLesson = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline);
    $onPageEight = publishLibraryLesson($this, $this->outline, ['curriculum_exercise_id' => $later->id], ['page_start' => 7, 'page_end' => 9])['lesson'];
    $onPageFive = publishLibraryLesson($this, $this->outline)['lesson'];

    actAs($this, $this->admin);
    $lessons = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertOk()->json('data.curriculum.chapters.0.topics.0.lessons');

    expect(array_column($lessons, 'content_id'))->toBe([$topicLesson['content_id'], $onPageFive['content_id'], $onPageEight['content_id']]);
});

it('filters the tree by a textbook page given in Bengali or Latin digits', function () {
    $onExercise = publishLibraryLesson($this, $this->outline)['lesson'];
    $wholeTopic = publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, ['curriculum_topic_id' => $this->outline['topics'][1]->id]);
    publishedLessonVia($this, $this->author, $this->reviewer, $this->outline, null, [
        'anchor' => 'concept', 'curriculum_topic_id' => null, 'learning_concept_ids' => [$this->outline['concepts']['second']->id],
    ]);

    actAs($this, $this->admin);
    $page28 = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=২৮"))->assertOk()->json('data');
    $topics = $page28['curriculum']['chapters'][0]['topics'];

    expect($page28['textbook_page'])->toBe(28)
        ->and(array_column($topics, 'id'))->toBe([$this->outline['topics'][1]->id])
        ->and($topics[0]['exercises'])->toBe([])
        ->and(array_column($topics[0]['lessons'], 'content_id'))->toBe([$wholeTopic['content_id']])
        ->and($page28['curriculum']['concept_lessons'])->toBe([]);

    // Page 5: the first topic with its exercise and the lesson on it; the
    // whole-topic lesson of topic 1 is not on this page.
    $page5 = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=5"))->assertOk()->json('data.curriculum.chapters');

    expect(array_column($page5[0]['topics'], 'id'))->toBe([$this->outline['topics'][0]->id])
        ->and(array_column($page5[0]['topics'][0]['exercises'], 'page_number'))->toBe([5])
        ->and(array_column($page5[0]['topics'][0]['lessons'], 'content_id'))->toBe([$onExercise['content_id']]);

    // Page 6 is inside the first topic and the exercise lesson's own range
    // (4–6); page 3 is inside the topic only.
    $page6 = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=৬"))->assertOk()->json('data.curriculum.chapters.0.topics');

    expect(array_column($page6, 'id'))->toBe([$this->outline['topics'][0]->id])
        ->and($page6[0]['exercises'])->toBe([])
        ->and(array_column($page6[0]['lessons'], 'content_id'))->toBe([$onExercise['content_id']]);

    $page3 = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=3"))->assertOk()->json('data.curriculum.chapters.0.topics');

    expect(array_column($page3, 'id'))->toBe([$this->outline['topics'][0]->id])
        ->and($page3[0]['exercises'])->toBe([])
        ->and($page3[0]['lessons'])->toBe([]);

    // Past the last topic: no chapters.
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=900"))->assertOk()->assertJsonPath('data.curriculum.chapters', []);

    foreach (['0', '1000', 'abc', '২.৫', '-3'] as $invalid) {
        $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=".urlencode($invalid)))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonValidationErrors(['textbook_page']);
    }

    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum?textbook_page=২৮'))->assertOk()->assertJsonPath('data.textbook_page', 28);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum?textbook_page=0'))->assertUnprocessable()->assertJsonValidationErrors(['textbook_page']);
});

it('answers curriculum null while the class subject has no published curriculum', function () {
    $bangla = classSubjectFor($this->class, $this->admin, 'bangla');
    $curriculum = curriculumFor($this->author, 'bangla');
    curriculumVersionFor($curriculum, $this->author);

    actAs($this, $this->admin);
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$bangla->id}"))
        ->assertOk()
        ->assertJsonPath('data.class_subject.id', $bangla->id)
        ->assertJsonPath('data.curriculum', null);

    $this->getJson(libraryPath($this->institute, '/class-subjects/'.newUlid()))->assertNotFound();
});

// ---------------------------------------------------------------------------
// Lessons (routes 34 and 37)
// ---------------------------------------------------------------------------

it('delivers a placed lesson with the library textbook, its locale and library media URLs', function () {
    ['lesson' => $lesson, 'image' => $image, 'audio' => $audio] = publishLibraryLesson($this, $this->outline);
    $content = $lesson['content_id'];
    $adminMedia = fn (MediaAsset $asset) => "/api/v1/institutes/{$this->institute->id}/content-library/class-subjects/{$this->maths->id}/lessons/{$content}/media/{$asset->id}";
    $teacherMedia = fn (MediaAsset $asset) => "/api/v1/institutes/{$this->institute->id}/my-classes/{$this->assignment->id}/lessons/{$content}/media/{$asset->id}";

    actAs($this, $this->admin);
    $bangla = $this->getJson(libraryLessonPath($this->institute, $this->maths, $content))
        ->assertOk()
        ->assertExactJsonStructure(['data' => libraryDeliveryKeys()])
        ->json('data');

    expect($bangla)->toMatchArray([
        'content_id' => $content,
        'version_id' => $lesson['id'],
        'version_number' => 1,
        'document_sha256' => $lesson['document_sha256'],
        'kind' => 'lesson',
        'anchor' => 'topic',
        'locale' => 'bn',
        'available_locales' => ['bn', 'en'],
        'title' => 'গুণের পাঠ',
        'published_at' => $lesson['published_at'],
    ])
        ->and($bangla['textbook'])->toBe([
            'curriculum_version_id' => $this->outline['version']->id,
            'textbook_title' => 'পরীক্ষামূলক গণিত',
            'textbook_edition' => '২০২৭',
            'section_term' => 'chapter',
            'chapter' => ['number' => 1, 'title' => 'পরীক্ষামূলক অধ্যায়'],
            'topic' => ['id' => $this->outline['topics'][0]->id, 'lineage_id' => $this->outline['topics'][0]->lineage_id, 'title' => 'পরীক্ষামূলক বিষয়', 'page_start' => 2, 'page_end' => 10],
            'exercise' => ['id' => $this->outline['exercise']->id, 'page_number' => 5, 'label' => '3'],
            'page_start' => 4,
            'page_end' => 6,
        ])
        ->and(array_column($bangla['variants'], 'variant'))->toBe(['primary', 'simpler_words'])
        ->and($bangla['variants'][0]['blocks'][2]['media']['url'])->toBe($adminMedia($image))
        ->and($bangla['variants'][0]['blocks'][3]['media']['url'])->toBe($adminMedia($audio));

    // English is requested by the account: the lesson is complete in
    // English, the curriculum is not, so each resolves on its own.
    $this->admin->forceFill(['locale' => 'en'])->save();
    actAs($this, $this->admin->refresh());
    $english = $this->getJson(libraryLessonPath($this->institute, $this->maths, $content))->assertOk()->json('data');

    expect($english['locale'])->toBe('en')
        ->and($english['title'])->toBe('Multiplication')
        ->and($english['variants'][0]['blocks'][0]['text'])->toBe('What is multiplication')
        ->and($english['textbook']['textbook_title'])->toBe('পরীক্ষামূলক গণিত')
        ->and($english['textbook']['chapter']['title'])->toBe('পরীক্ষামূলক অধ্যায়');

    $tree = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertOk()->json('data.curriculum');

    expect($tree['locale'])->toBe('bn')
        ->and($tree['chapters'][0]['topics'][0]['lessons'][0]['title'])->toBe('Multiplication');

    // The instructor's lesson has the route 38 media URLs.
    actAs($this, $this->teacher);
    $mine = $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$content}"))
        ->assertOk()
        ->assertExactJsonStructure(['data' => libraryDeliveryKeys()])
        ->json('data');

    expect($mine['variants'][0]['blocks'][2]['media']['url'])->toBe($teacherMedia($image))
        ->and($mine['variants'][0]['blocks'][3]['media']['url'])->toBe($teacherMedia($audio))
        ->and($mine['textbook'])->toBe($bangla['textbook']);

    // Both URLs stream the file.
    $this->get($teacherMedia($image))->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
    actAs($this, $this->admin);
    $this->get($adminMedia($audio))->assertOk()->assertHeader('Content-Type', 'audio/mpeg');

    $this->getJson(libraryLessonPath($this->institute, $this->maths, newUlid()))->assertNotFound();
});

it('places an outdated lesson through its topic lineage with the current textbook data, and hides it once the lineage is gone', function () {
    $lesson = publishLibraryLesson($this, $this->outline)['lesson'];
    $next = republishOutline($this->outline['curriculum'], $this->author, $this->reviewer);
    $topic = $next['topics'][$this->outline['topics'][0]->lineage_id];
    $exerciseId = (string) DB::table('curriculum_exercises')->where('curriculum_topic_id', $topic->id)->value('id');

    actAs($this, $this->admin);
    $delivered = $this->getJson(libraryLessonPath($this->institute, $this->maths, $lesson['content_id']))->assertOk()->json('data');

    expect($delivered['version_id'])->toBe($lesson['id'])
        ->and($delivered['textbook']['curriculum_version_id'])->toBe($next['version']->id)
        ->and($delivered['textbook']['topic']['id'])->toBe($topic->id)
        ->and($delivered['textbook']['topic']['lineage_id'])->toBe($this->outline['topics'][0]->lineage_id)
        ->and($delivered['textbook']['exercise'])->toBe(['id' => $exerciseId, 'page_number' => 5, 'label' => '3'])
        ->and($delivered['textbook']['page_start'])->toBeNull()
        ->and($delivered['textbook']['page_end'])->toBeNull();

    $summary = $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertOk()->json('data.curriculum.chapters.0.topics.0');

    expect($summary['id'])->toBe($topic->id)
        ->and($summary['lessons'][0])->toMatchArray(['content_id' => $lesson['content_id'], 'page_start' => null, 'page_end' => null, 'exercise' => ['id' => $exerciseId, 'page_number' => 5, 'label' => '3']]);

    republishOutline($this->outline['curriculum'], $this->author, $this->reviewer, [$this->outline['topics'][0]->lineage_id]);

    $this->getJson(libraryLessonPath($this->institute, $this->maths, $lesson['content_id']))->assertNotFound();
    $this->getJson(libraryPath($this->institute))->assertOk()->assertJsonPath('data.0.curriculum.lesson_count', 0);

    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$lesson['content_id']}"))->assertNotFound();
});

// ---------------------------------------------------------------------------
// Media (routes 35 and 38)
// ---------------------------------------------------------------------------

it('streams only media that the placed published version references', function () {
    ['lesson' => $lesson, 'image' => $image, 'audio' => $audio] = publishLibraryLesson($this, $this->outline);
    $content = $lesson['content_id'];

    // A new draft of the same lesson references another image.
    $draftImage = storedLibraryMedia($this->author);
    actAs($this, $this->author);
    $next = $this->postJson("/api/v1/admin/contents/{$content}/versions", [])->assertCreated()->json('data');
    $document = lessonDocumentFrom($next);
    $document['variants']['drawing'] = [blockInput('image', ['alt' => 'নতুন ছবি', 'caption' => null], null, ['decorative' => false], $draftImage->id)];
    saveLessonVia($this, $next['id'], $document)->assertOk();

    $unrelated = storedLibraryMedia($this->author);
    $uploading = mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading]);

    actAs($this, $this->admin);
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$image->id}"))->assertOk();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$audio->id}"))->assertOk();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$draftImage->id}"))->assertNotFound();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$unrelated->id}"))->assertNotFound();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$uploading->id}"))->assertNotFound();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, '/media/'.newUlid()))->assertNotFound();

    // A referenced asset that is not stored any more is unreachable.
    $image->forceFill(['status' => MediaStatus::Uploading])->save();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$image->id}"))->assertNotFound();

    actAs($this, $this->teacher);
    $this->get(assignedPath($this->institute, $this->assignment, "/lessons/{$content}/media/{$audio->id}"))->assertOk();
    $this->get(assignedPath($this->institute, $this->assignment, "/lessons/{$content}/media/{$draftImage->id}"))->assertNotFound();
    $this->get(assignedPath($this->institute, $this->assignment, "/lessons/{$content}/media/{$image->id}"))->assertNotFound();
});

it('never reaches the media of another curriculum or of another class subject', function () {
    $bangla = classSubjectFor($this->class, $this->admin, 'bangla');
    $banglaOutline = lessonOutline($this->author, $this->reviewer, 'bangla');
    ['lesson' => $banglaLesson, 'image' => $banglaImage] = publishLibraryLesson($this, $banglaOutline);
    $content = $banglaLesson['content_id'];

    actAs($this, $this->admin);
    // Through the Bangla class subject, the Bangla lesson and its media are reachable.
    $this->getJson(libraryLessonPath($this->institute, $bangla, $content))->assertOk();
    $this->get(libraryLessonPath($this->institute, $bangla, $content, "/media/{$banglaImage->id}"))->assertOk();
    // Through the in-scope Mathematics class subject, neither is.
    $this->getJson(libraryLessonPath($this->institute, $this->maths, $content))->assertNotFound();
    $this->get(libraryLessonPath($this->institute, $this->maths, $content, "/media/{$banglaImage->id}"))->assertNotFound();

    // The instructor teaches Mathematics only.
    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$content}"))->assertNotFound();
    $this->get(assignedPath($this->institute, $this->assignment, "/lessons/{$content}/media/{$banglaImage->id}"))->assertNotFound();
});

// ---------------------------------------------------------------------------
// Instructor scope
// ---------------------------------------------------------------------------

it('serves an instructor only their own active assignment in an active session', function () {
    $lesson = publishLibraryLesson($this, $this->outline)['lesson'];
    [$other, $otherMembership] = instructorMember($this->institute, '01966666666');
    $sectionB = sectionFor($this->class, $this->admin, 'খ');
    $theirs = assignmentFor($sectionB, $this->maths, $otherMembership, $this->admin, ['status' => InstructorAssignmentStatus::Active]);
    $planned = assignmentFor(sectionFor($this->class, $this->admin, 'ঘ'), $this->maths, $this->teacherMembership, $this->admin);
    $ended = assignmentFor(sectionFor($this->class, $this->admin, 'গ'), $this->maths, $this->teacherMembership, $this->admin, ['status' => InstructorAssignmentStatus::Ended]);

    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertOk();
    $this->getJson(assignedPath($this->institute, $this->assignment, "/lessons/{$lesson['content_id']}"))->assertOk();

    foreach ([$theirs, $planned, $ended, newUlid()] as $assignment) {
        $this->getJson(assignedPath($this->institute, $assignment, '/curriculum'))->assertNotFound();
        $this->getJson(assignedPath($this->institute, $assignment, "/lessons/{$lesson['content_id']}"))->assertNotFound();
    }

    // The Institute Admin library is not the instructor's, and the reverse.
    $this->getJson(libraryPath($this->institute))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    actAs($this, $this->admin);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    // An archived class subject closes the assignment's library.
    $this->maths->forceFill(['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $this->admin->id])->save();
    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertNotFound();
    actAs($this, $this->admin);
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertNotFound();
    $this->maths->forceFill(['status' => AcademicRecordStatus::Active, 'archived_at' => null, 'archived_by_user_id' => null])->save();

    // So does a closed session, for the instructor and the Institute Admin.
    $this->session->forceFill(['status' => AcademicSessionStatus::Closed, 'closed_at' => now()])->save();
    actAs($this, $this->teacher);
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertNotFound();
    actAs($this, $this->admin);
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertNotFound();
    $this->getJson(libraryPath($this->institute))->assertOk()->assertJsonPath('data', []);

    expect($other->id)->not->toBe($this->teacher->id);
});

// ---------------------------------------------------------------------------
// Features and access
// ---------------------------------------------------------------------------

it('names the paused feature: academics first, otherwise content_library', function () {
    $lesson = publishLibraryLesson($this, $this->outline);
    $content = $lesson['lesson']['content_id'];
    $features = globalAdmin('features@example.com');
    $adminPaths = [
        libraryPath($this->institute),
        libraryPath($this->institute, "/class-subjects/{$this->maths->id}"),
        libraryPath($this->institute, '/class-subjects/'.newUlid()),
        libraryLessonPath($this->institute, $this->maths, $content),
        libraryLessonPath($this->institute, $this->maths, $content, "/media/{$lesson['image']->id}"),
    ];
    $teacherPaths = [
        assignedPath($this->institute, $this->assignment, '/curriculum'),
        assignedPath($this->institute, newUlid(), '/curriculum'),
        assignedPath($this->institute, $this->assignment, "/lessons/{$content}"),
        assignedPath($this->institute, $this->assignment, "/lessons/{$content}/media/{$lesson['image']->id}"),
    ];
    $expect = function (string $feature) use ($adminPaths, $teacherPaths): void {
        foreach ([[$this->admin, $adminPaths], [$this->teacher, $teacherPaths]] as [$user, $paths]) {
            actAs($this, $user);

            foreach ($paths as $path) {
                $this->getJson($path)->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled')->assertJsonPath('feature', $feature);
            }
        }
    };

    setFeature($this->institute, FeatureKey::ContentLibrary, false, $features);
    $expect('content_library');

    // An invalid page is refused only after authorization.
    actAs($this, $this->admin);
    $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}?textbook_page=0"))->assertForbidden()->assertJsonPath('feature', 'content_library');

    setFeature($this->institute, FeatureKey::Academics, false, $features);
    $expect('academics');

    setFeature($this->institute, FeatureKey::ContentLibrary, true, $features);
    $expect('academics');

    setFeature($this->institute, FeatureKey::Academics, true, $features);
    actAs($this, $this->admin);
    $this->getJson($adminPaths[0])->assertOk();
    actAs($this, $this->teacher);
    $this->getJson($teacherPaths[0])->assertOk();
});

it('refuses other institutes, students, guardians and tokens without institute:read', function () {
    $lesson = publishLibraryLesson($this, $this->outline)['lesson'];
    [$other, $otherAdmin] = readyInstitute('01822222222', '054321', 'অন্য বিদ্যালয়', 'Other School');

    actAs($this, $otherAdmin);
    $this->getJson(libraryPath($this->institute))->assertNotFound();
    $this->getJson(libraryLessonPath($this->institute, $this->maths, $lesson['content_id']))->assertNotFound();
    $this->getJson(libraryPath($other, "/class-subjects/{$this->maths->id}"))->assertNotFound();
    $this->getJson(libraryLessonPath($other, $this->maths, $lesson['content_id']))->assertNotFound();

    $student = studentMemberOf($this->institute, 'stestrafi');
    actAs($this, $student);
    $this->getJson(libraryPath($this->institute))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    $guardian = guardianUser();
    actAs($this, $guardian);
    $this->getJson(libraryPath($this->institute))->assertNotFound();
    $this->getJson(assignedPath($this->institute, $this->assignment, '/curriculum'))->assertNotFound();

    // Content staff and Global Admins are not institute members.
    foreach ([$this->author, globalAdmin()] as $staff) {
        actAs($this, $staff);
        $this->getJson(libraryPath($this->institute))->assertNotFound();
        $this->getJson(libraryLessonPath($this->institute, $this->maths, $lesson['content_id']))->assertNotFound();
    }

    $this->app['auth']->forgetGuards();
    $this->getJson(libraryPath($this->institute))->assertUnauthorized();

    $token = issueTokenFor($this, '01811111111', ['institute-applications:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(libraryPath($this->institute))->assertForbidden();

    $readable = issueTokenFor($this, '01811111111', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($readable)->getJson(libraryPath($this->institute))->assertOk();
});

it('reads the placed lessons of a curriculum in a number of queries that does not grow with them', function () {
    $queries = function (int $lessons): int {
        foreach (range(1, $lessons) as $i) {
            $topicLesson = contentVersionFor(contentFor($this->outline['curriculum'], $this->author), $this->outline['version'], $this->author, $this->outline['topics'][0], ['status' => 'published'], $this->reviewer);
            blockFor($topicLesson, BlockType::Heading);
            $conceptLesson = contentVersionFor(contentFor($this->outline['curriculum'], $this->author, ContentAnchor::Concept), $this->outline['version'], $this->author, null, ['status' => 'published'], $this->reviewer);
            contentConceptFor($conceptLesson, $this->outline['concepts']['first']);
            contentConceptFor($conceptLesson, $this->outline['concepts']['second']);
        }

        actAs($this, $this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(libraryPath($this->institute, "/class-subjects/{$this->maths->id}"))->assertOk();
        $this->getJson(libraryPath($this->institute))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    expect($queries(1))->toBe($queries(4));
});
