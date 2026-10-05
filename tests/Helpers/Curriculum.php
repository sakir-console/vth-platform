<?php

/*
| Shared helpers for database-backed curriculum tests (Phase 3). Fixtures are
| written directly, not through the Actions, so schema and placement tests do
| not depend on the API. All text is synthetic. Each test file opts in to a
| database trait itself; the database guard refuses those traits outside
| vth_platform_test. Tests using CommittedTestData rely on the Class 3
| catalog rows the migrations insert and never add catalog rows.
*/

require_once __DIR__.'/Academic.php';
require_once __DIR__.'/ContentStaff.php';

use App\Modules\Curriculum\Enums\ConceptRole;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Enums\SectionTerm;
use App\Modules\Curriculum\Enums\TopicConceptRelation;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumChapter;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\CurriculumVersionConcept;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

if (! function_exists('curriculumAuthor')) {
    function newUlid(): string
    {
        return strtolower((string) Str::ulid());
    }

    function curriculumAuthor(string $email = 'author@example.com'): User
    {
        return contentStaffUser([RoleKey::ContentAuthor], $email);
    }

    function curriculumReviewer(string $email = 'reviewer@example.com'): User
    {
        return contentStaffUser([RoleKey::ContentReviewer], $email);
    }

    function contentDual(string $email = 'dual@example.com'): User
    {
        return contentStaffUser([RoleKey::ContentAuthor, RoleKey::ContentReviewer], $email);
    }

    /**
     * The curriculum of a Class 3 offering (Mathematics by default).
     */
    function curriculumFor(User $by, string $subject = 'mathematics', string $level = 'nctb_class_3'): Curriculum
    {
        $curriculum = new Curriculum;
        $curriculum->forceFill([
            'academic_level_id' => academicLevelId($level),
            'subject_id' => subjectId($subject),
            'created_by_user_id' => $by->id,
        ])->save();

        return $curriculum->refresh();
    }

    /**
     * A curriculum version with a Bangla textbook title. Status timestamps
     * follow the status unless given; a published or superseded version
     * needs a reviewer other than the author.
     *
     * @param  array<string, mixed>  $state
     */
    function curriculumVersionFor(Curriculum $curriculum, User $author, array $state = [], ?User $reviewer = null): CurriculumVersion
    {
        $status = $state['status'] ?? CurriculumVersionStatus::Draft;
        $status = $status instanceof CurriculumVersionStatus ? $status : CurriculumVersionStatus::from($status);
        $reviewed = in_array($status, [CurriculumVersionStatus::InReview, CurriculumVersionStatus::Published, CurriculumVersionStatus::Superseded], true);
        $published = in_array($status, [CurriculumVersionStatus::Published, CurriculumVersionStatus::Superseded], true);

        $version = new CurriculumVersion;
        $version->forceFill([
            'curriculum_id' => $curriculum->id,
            'subject_id' => $curriculum->subject_id,
            'version_number' => ((int) CurriculumVersion::query()->where('curriculum_id', $curriculum->id)->max('version_number')) + 1,
            'status' => $status,
            'textbook_edition' => '২০২৭',
            'section_term' => SectionTerm::Chapter,
            'author_user_id' => $author->id,
            'submitted_at' => $reviewed ? now() : null,
            'document_sha256' => $reviewed ? str_repeat('a', 64) : null,
            'published_at' => $published ? now() : null,
            'published_by_user_id' => $published ? ($reviewer ?? throw new InvalidArgumentException('A published version needs a reviewer.'))->id : null,
            'superseded_at' => $status === CurriculumVersionStatus::Superseded ? now() : null,
            'discarded_at' => $status === CurriculumVersionStatus::Discarded ? now() : null,
            'discarded_by_user_id' => $status === CurriculumVersionStatus::Discarded ? $author->id : null,
            ...array_diff_key($state, ['status' => true]),
        ])->save();

        DB::table('curriculum_version_translations')->insert([
            'curriculum_version_id' => $version->id, 'locale' => 'bn', 'textbook_title' => 'পরীক্ষামূলক গণিত', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $version->refresh();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function chapterFor(CurriculumVersion $version, int $number = 1, array $state = [], ?string $title = 'পরীক্ষামূলক অধ্যায়'): CurriculumChapter
    {
        $chapter = new CurriculumChapter;
        $chapter->forceFill([
            'curriculum_version_id' => $version->id,
            'lineage_id' => newUlid(),
            'number' => $number,
            'page_start' => 1,
            'page_end' => 50,
            ...$state,
        ])->save();

        if ($title !== null) {
            DB::table('curriculum_chapter_translations')->insert(['curriculum_chapter_id' => $chapter->id, 'locale' => 'bn', 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $chapter;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function topicFor(CurriculumChapter $chapter, int $position = 1, array $state = [], ?string $title = 'পরীক্ষামূলক বিষয়'): CurriculumTopic
    {
        $topic = new CurriculumTopic;
        $topic->forceFill([
            'curriculum_version_id' => $chapter->curriculum_version_id,
            'curriculum_chapter_id' => $chapter->id,
            'lineage_id' => newUlid(),
            'position' => $position,
            'page_start' => 2,
            'page_end' => 10,
            ...$state,
        ])->save();

        if ($title !== null) {
            DB::table('curriculum_topic_translations')->insert(['curriculum_topic_id' => $topic->id, 'locale' => 'bn', 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $topic;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function exerciseFor(CurriculumTopic $topic, int $pageNumber = 5, string $label = '3', int $position = 1, array $state = []): CurriculumExercise
    {
        $exercise = new CurriculumExercise;
        $exercise->forceFill([
            'curriculum_version_id' => $topic->curriculum_version_id,
            'curriculum_topic_id' => $topic->id,
            'lineage_id' => newUlid(),
            'page_number' => $pageNumber,
            'label' => $label,
            'position' => $position,
            ...$state,
        ])->save();

        return $exercise;
    }

    /**
     * The registry concept of the subject with this key, created if missing.
     */
    function learningConceptFor(string $key, User $by, string $subject = 'mathematics'): LearningConcept
    {
        $existing = LearningConcept::query()->where('subject_id', subjectId($subject))->where('key', $key)->first();

        if ($existing instanceof LearningConcept) {
            return $existing;
        }

        $concept = new LearningConcept;
        $concept->forceFill(['subject_id' => subjectId($subject), 'key' => $key, 'created_by_user_id' => $by->id])->save();

        return $concept;
    }

    /**
     * A registry concept used by the version, with a Bangla name.
     */
    function versionConceptFor(CurriculumVersion $version, LearningConcept $concept, ConceptRole $role = ConceptRole::Taught, ?int $levelNumber = null, ?int $position = null, ?string $name = 'পরীক্ষামূলক ধারণা'): CurriculumVersionConcept
    {
        $row = new CurriculumVersionConcept;
        $row->forceFill([
            'curriculum_version_id' => $version->id,
            'subject_id' => $version->subject_id,
            'learning_concept_id' => $concept->id,
            'role' => $role,
            'level_number' => $levelNumber,
            'position' => $position ?? ((int) CurriculumVersionConcept::query()->where('curriculum_version_id', $version->id)->max('position')) + 1,
        ])->save();

        if ($name !== null) {
            DB::table('curriculum_version_concept_translations')->insert(['curriculum_version_concept_id' => $row->id, 'locale' => 'bn', 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $row;
    }

    function topicConceptFor(CurriculumTopic $topic, LearningConcept $concept, TopicConceptRelation $relation = TopicConceptRelation::Introduces): void
    {
        DB::table('curriculum_topic_concepts')->insert([
            'curriculum_version_id' => $topic->curriculum_version_id,
            'curriculum_topic_id' => $topic->id,
            'learning_concept_id' => $concept->id,
            'relation' => $relation->value,
        ]);
    }

    function prerequisiteFor(CurriculumVersion $version, LearningConcept $concept, LearningConcept $requires): void
    {
        DB::table('curriculum_concept_prerequisites')->insert([
            'curriculum_version_id' => $version->id,
            'learning_concept_id' => $concept->id,
            'prerequisite_concept_id' => $requires->id,
        ]);
    }

    /**
     * A complete published outline: chapter 1 with two topics (the first with
     * an exercise on page 5), a taught concept introduced by each topic and a
     * foundation concept.
     *
     * @return array{version: CurriculumVersion, chapter: CurriculumChapter, topics: list<CurriculumTopic>, exercise: CurriculumExercise, concepts: array<string, LearningConcept>}
     */
    function publishedOutline(Curriculum $curriculum, User $author, User $reviewer, string $prefix = 'test'): array
    {
        $version = curriculumVersionFor($curriculum, $author, ['status' => CurriculumVersionStatus::Published, 'page_count' => 120], $reviewer);
        $chapter = chapterFor($version, 1, ['page_start' => 1, 'page_end' => 30]);
        $first = topicFor($chapter, 1, ['page_start' => 2, 'page_end' => 10]);
        $second = topicFor($chapter, 2, ['page_start' => 11, 'page_end' => 30]);
        $exercise = exerciseFor($first, 5, '3');

        $subject = (string) DB::table('subjects')->where('id', $curriculum->subject_id)->value('key');
        $concepts = [
            'first' => learningConceptFor("{$prefix}_first_idea", $author, $subject),
            'second' => learningConceptFor("{$prefix}_second_idea", $author, $subject),
            'foundation' => learningConceptFor("{$prefix}_counting", $author, $subject),
        ];

        versionConceptFor($version, $concepts['first']);
        versionConceptFor($version, $concepts['second']);
        versionConceptFor($version, $concepts['foundation'], ConceptRole::Foundation, 2);
        topicConceptFor($first, $concepts['first']);
        topicConceptFor($second, $concepts['second']);
        prerequisiteFor($version, $concepts['second'], $concepts['first']);

        return ['version' => $version, 'chapter' => $chapter, 'topics' => [$first, $second], 'exercise' => $exercise, 'concepts' => $concepts];
    }

    /**
     * Copies the outline of one version into another with new ids and the
     * same lineage, as a new draft does. Returns the new topics keyed by
     * lineage.
     *
     * @param  list<string>  $skipTopicLineages  topics (with their exercises and links) left out
     * @param  list<string>  $skipConceptIds  concepts (with their links and edges) left out
     * @return array<string, CurriculumTopic>
     */
    function copyOutline(CurriculumVersion $from, CurriculumVersion $to, array $skipTopicLineages = [], array $skipConceptIds = []): array
    {
        $topics = [];
        $topicIds = [];

        foreach (CurriculumChapter::query()->where('curriculum_version_id', $from->id)->orderBy('number')->get() as $chapter) {
            $copy = chapterFor($to, $chapter->number, ['lineage_id' => $chapter->lineage_id, 'page_start' => $chapter->page_start, 'page_end' => $chapter->page_end]);

            foreach (CurriculumTopic::query()->where('curriculum_chapter_id', $chapter->id)->orderBy('position')->get() as $topic) {
                if (in_array($topic->lineage_id, $skipTopicLineages, true)) {
                    continue;
                }

                $newTopic = topicFor($copy, $topic->position, ['lineage_id' => $topic->lineage_id, 'page_start' => $topic->page_start, 'page_end' => $topic->page_end]);
                $topics[$topic->lineage_id] = $newTopic;
                $topicIds[$topic->id] = $newTopic;

                foreach (CurriculumExercise::query()->where('curriculum_topic_id', $topic->id)->orderBy('position')->get() as $exercise) {
                    exerciseFor($newTopic, $exercise->page_number, $exercise->label, $exercise->position, ['lineage_id' => $exercise->lineage_id]);
                }
            }
        }

        foreach (CurriculumVersionConcept::query()->where('curriculum_version_id', $from->id)->orderBy('position')->get() as $concept) {
            if (! in_array($concept->learning_concept_id, $skipConceptIds, true)) {
                versionConceptFor($to, LearningConcept::query()->findOrFail($concept->learning_concept_id), $concept->role, $concept->level_number, $concept->position);
            }
        }

        foreach (DB::table('curriculum_topic_concepts')->where('curriculum_version_id', $from->id)->get() as $link) {
            if (isset($topicIds[$link->curriculum_topic_id]) && ! in_array($link->learning_concept_id, $skipConceptIds, true)) {
                topicConceptFor($topicIds[$link->curriculum_topic_id], LearningConcept::query()->findOrFail($link->learning_concept_id), TopicConceptRelation::from($link->relation));
            }
        }

        return $topics;
    }

    /**
     * Supersedes the current version and publishes the given one, as a
     * reviewer's publish does.
     */
    function publishInPlaceOf(CurriculumVersion $next, ?CurriculumVersion $current, User $reviewer): CurriculumVersion
    {
        if ($current !== null) {
            $current->forceFill(['status' => CurriculumVersionStatus::Superseded, 'superseded_at' => now(), 'version' => $current->version + 1])->save();
        }

        $next->forceFill([
            'status' => CurriculumVersionStatus::Published,
            'submitted_at' => $next->submitted_at ?? now(),
            'document_sha256' => $next->document_sha256 ?? str_repeat('b', 64),
            'published_at' => now(),
            'published_by_user_id' => $reviewer->id,
            'version' => $next->version + 1,
        ])->save();

        return $next->refresh();
    }

    /**
     * A complete CurriculumDocumentInput with new rows only: chapter 4 (pages
     * 20–35) with topic 1 (26–29, exercise page 28 label ৩) and topic 2
     * (30–35); a foundation concept and two taught concepts, each introduced
     * by a topic; edges division → multiplication → times tables.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function sampleDocument(int $version = 1, array $overrides = []): array
    {
        $none = ['bn' => null, 'en' => null];

        return [
            'version' => $version,
            'textbook_edition' => '২০২৭',
            'section_term' => 'chapter',
            'page_count' => 120,
            'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত', 'en' => null],
            'chapters' => [[
                'id' => null, 'number' => 4, 'page_start' => 20, 'page_end' => 35, 'title' => ['bn' => 'পরীক্ষামূলক অধ্যায় ৪', 'en' => null],
                'topics' => [
                    [
                        'id' => null, 'page_start' => 26, 'page_end' => 29, 'title' => ['bn' => 'পরীক্ষামূলক বিষয় ১', 'en' => null],
                        'exercises' => [['id' => null, 'page_number' => 28, 'label' => '৩']],
                        'concepts' => [['key' => 'test_multiplication', 'relation' => 'introduces'], ['key' => 'test_times_tables', 'relation' => 'practises']],
                    ],
                    [
                        'id' => null, 'page_start' => 30, 'page_end' => 35, 'title' => ['bn' => 'পরীক্ষামূলক বিষয় ২', 'en' => null],
                        'exercises' => [],
                        'concepts' => [['key' => 'test_division', 'relation' => 'introduces']],
                    ],
                ],
            ]],
            'concepts' => [
                ['key' => 'test_times_tables', 'role' => 'foundation', 'level_number' => 2, 'name' => ['bn' => 'নামতা', 'en' => null], 'description' => $none],
                ['key' => 'test_multiplication', 'role' => 'taught', 'level_number' => null, 'name' => ['bn' => 'গুণ', 'en' => null], 'description' => $none],
                ['key' => 'test_division', 'role' => 'taught', 'level_number' => null, 'name' => ['bn' => 'ভাগ', 'en' => null], 'description' => $none],
            ],
            'prerequisites' => [
                ['concept' => 'test_division', 'requires' => 'test_multiplication'],
                ['concept' => 'test_multiplication', 'requires' => 'test_times_tables'],
            ],
            ...$overrides,
        ];
    }

    /**
     * The CurriculumDocumentInput that re-saves a CurriculumVersionDetail
     * unchanged (every row keeps its id).
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    function documentFrom(array $detail): array
    {
        return [
            'version' => $detail['version'],
            'textbook_edition' => $detail['textbook_edition'],
            'section_term' => $detail['section_term'],
            'page_count' => $detail['page_count'],
            'textbook_title' => $detail['textbook_title'],
            'chapters' => array_map(fn (array $chapter) => [
                'id' => $chapter['id'], 'number' => $chapter['number'], 'page_start' => $chapter['page_start'], 'page_end' => $chapter['page_end'], 'title' => $chapter['title'],
                'topics' => array_map(fn (array $topic) => [
                    'id' => $topic['id'], 'page_start' => $topic['page_start'], 'page_end' => $topic['page_end'], 'title' => $topic['title'],
                    'exercises' => array_map(fn (array $exercise) => ['id' => $exercise['id'], 'page_number' => $exercise['page_number'], 'label' => $exercise['label']], $topic['exercises']),
                    'concepts' => $topic['concepts'],
                ], $chapter['topics']),
            ], $detail['chapters']),
            'concepts' => array_map(fn (array $concept) => [
                'key' => $concept['key'], 'role' => $concept['role'], 'level_number' => $concept['level_number'], 'name' => $concept['name'], 'description' => $concept['description'],
            ], $detail['concepts']),
            'prerequisites' => $detail['prerequisites'],
        ];
    }

    /**
     * A MisconceptionInput (Phase 5, spec §5.1): complete Bangla texts
     * (title, learner title, teacher tip, guardian tip), no English.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function misconceptionInput(string $key, string $concept, array $overrides = []): array
    {
        return [
            'key' => $key,
            'concept' => $concept,
            'title' => ['bn' => 'পরীক্ষামূলক ভুল '.$key, 'en' => null],
            'learner_title' => ['bn' => 'পরীক্ষামূলক অনুশীলন '.$key, 'en' => null],
            'teacher_tip' => ['bn' => 'পরীক্ষামূলক শিক্ষক পরামর্শ', 'en' => null],
            'guardian_tip' => ['bn' => 'পরীক্ষামূলক বাড়ির কাজ', 'en' => null],
            ...$overrides,
        ];
    }

    /**
     * The MisconceptionInput list that re-saves a detail's catalogue
     * unchanged.
     *
     * @param  array<string, mixed>  $detail  a CurriculumVersionDetail
     * @return list<array<string, mixed>>
     */
    function misconceptionsFrom(array $detail): array
    {
        return array_map(fn (array $misconception): array => [
            'key' => $misconception['key'], 'concept' => $misconception['concept'], 'title' => $misconception['title'],
            'learner_title' => $misconception['learner_title'], 'teacher_tip' => $misconception['teacher_tip'], 'guardian_tip' => $misconception['guardian_tip'],
        ], $detail['misconceptions']);
    }

    /**
     * Creates the Class 3 Mathematics curriculum (if missing) and a new
     * draft through the API, as the given author.
     *
     * @return array<string, mixed> the CurriculumVersionDetail of the draft
     */
    function draftVia(TestCase $test, User $author, string $subject = 'mathematics'): array
    {
        actAs($test, $author);
        $curriculumId = Curriculum::query()->where('academic_level_id', academicLevelId())->where('subject_id', subjectId($subject))->value('id')
            ?? $test->postJson('/api/v1/admin/curricula', ['academic_level_id' => academicLevelId(), 'subject_id' => subjectId($subject)])->assertCreated()->json('data.id');

        return $test->postJson("/api/v1/admin/curricula/{$curriculumId}/versions", [
            'textbook_edition' => '২০২৭',
            'textbook_title' => ['bn' => 'পরীক্ষামূলক গণিত', 'en' => null],
        ])->assertCreated()->json('data');
    }

    /**
     * @param  array<string, mixed>  $document
     */
    function saveVia(TestCase $test, string $versionId, array $document): TestResponse
    {
        return $test->putJson("/api/v1/admin/curriculum-versions/{$versionId}/document", $document);
    }

    /**
     * A draft saved with the sample document and submitted, as the author.
     *
     * @return array<string, mixed> the CurriculumVersionDetail in review
     */
    function inReviewVia(TestCase $test, User $author, ?array $document = null): array
    {
        $draft = draftVia($test, $author);
        $saved = saveVia($test, $draft['id'], $document ?? sampleDocument($draft['version']))->assertOk()->json('data');

        return $test->postJson("/api/v1/admin/curriculum-versions/{$draft['id']}/submit", ['version' => $saved['version']])->assertOk()->json('data');
    }

    /**
     * A version published through the API: saved and submitted by the
     * author, published by the reviewer.
     *
     * @return array<string, mixed> the published CurriculumVersionDetail
     */
    function publishedVia(TestCase $test, User $author, User $reviewer, ?array $document = null): array
    {
        $inReview = inReviewVia($test, $author, $document);
        actAs($test, $reviewer);

        return $test->postJson("/api/v1/admin/curriculum-versions/{$inReview['id']}/publish", ['version' => $inReview['version']])->assertOk()->json('data');
    }
}
