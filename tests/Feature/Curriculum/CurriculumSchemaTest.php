<?php

/*
| Phase 3 curriculum tables (T01–T14): the database itself refuses records
| that break scope, lifecycle, four-eyes and graph rules (spec §3.2, §3.5),
| whatever the Actions do. Raw inserts only.
*/

require_once __DIR__.'/../../Helpers/Curriculum.php';

use App\Modules\Curriculum\Enums\ConceptRole;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Enums\TopicConceptRelation;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

const CURRICULUM_TABLES = [
    'curricula', 'curriculum_chapter_translations', 'curriculum_chapters', 'curriculum_concept_prerequisites', 'curriculum_exercises',
    'curriculum_topic_concepts', 'curriculum_topic_translations', 'curriculum_topics', 'curriculum_version_concept_translations',
    'curriculum_version_concepts', 'curriculum_version_events', 'curriculum_version_translations', 'curriculum_versions', 'learning_concepts',
];

function expectRefused(callable $write): void
{
    expect($write)->toThrow(QueryException::class);
}

/**
 * A raw curriculum_versions row for $curriculum.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rawCurriculumVersion(object $curriculum, string $authorId, array $overrides = []): array
{
    return [
        'id' => newUlid(),
        'curriculum_id' => $curriculum->id,
        'subject_id' => $curriculum->subject_id,
        'version_number' => random_int(100, 60000),
        'status' => 'draft',
        'textbook_edition' => '২০২৭',
        'section_term' => 'chapter',
        'author_user_id' => $authorId,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function rawEvent(CurriculumVersion $version, string $actorId, string $event, array $overrides = []): void
{
    DB::table('curriculum_version_events')->insert([
        'id' => newUlid(),
        'curriculum_version_id' => $version->id,
        'version_author_user_id' => $version->author_user_id,
        'event' => $event,
        'actor_user_id' => $actorId,
        ...$overrides,
    ]);
}

it('creates exactly the fourteen curriculum tables (the Phase 5 catalogue tables are pinned by Phase5SchemaTest)', function () {
    $tables = collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and (table_name like 'curricul%' or table_name = 'learning_concepts') and table_name not in ('curriculum_version_misconceptions', 'curriculum_misconception_translations')"))
        ->pluck('name')->sort()->values()->all();

    expect($tables)->toBe(CURRICULUM_TABLES);
});

it('declares exactly the curriculum scope keys and the self-referencing source key', function () {
    $placeholders = implode(', ', array_fill(0, count(CURRICULUM_TABLES), '?'));
    $unique = collect(DB::select(
        "select distinct index_name as name from information_schema.statistics where table_schema = database() and non_unique = 0 and index_name like '%scope_unique' and table_name in ({$placeholders})",
        CURRICULUM_TABLES,
    ))->pluck('name')->sort()->values()->all();

    expect($unique)->toBe([
        'curricula_offering_scope_unique', 'curricula_subject_scope_unique', 'curriculum_chapters_version_scope_unique', 'curriculum_exercises_topic_scope_unique', 'curriculum_topics_version_scope_unique',
        'curriculum_versions_author_scope_unique', 'curriculum_versions_curriculum_scope_unique', 'curriculum_versions_subject_scope_unique', 'learning_concepts_subject_scope_unique',
    ]);

    $source = DB::selectOne(
        'select table_name, referenced_table_name from information_schema.referential_constraints where constraint_schema = database() and constraint_name = ?',
        ['curriculum_versions_source_fk'],
    );

    expect($source)->not->toBeNull()
        ->and($source->table_name ?? $source->TABLE_NAME)->toBe('curriculum_versions')
        ->and($source->referenced_table_name ?? $source->REFERENCED_TABLE_NAME)->toBe('curriculum_versions');
});

it('accepts the content_library feature and still refuses unknown feature keys', function () {
    [$institute, $admin] = readyInstitute();
    $row = fn (string $key) => [
        'id' => newUlid(), 'institute_id' => $institute->id, 'feature_key' => $key, 'enabled' => false, 'changed_by_user_id' => $admin->id,
        'changed_at' => now(), 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
    ];

    DB::table('institute_feature_states')->insert($row('content_library'));

    expect(DB::table('institute_feature_states')->where('feature_key', 'content_library')->count())->toBe(1);
    expectRefused(fn () => DB::table('institute_feature_states')->insert($row('lesson_player')));
});

it('refuses a curriculum for an offering that does not exist and a duplicate curriculum', function () {
    $author = curriculumAuthor();
    $scienceId = newUlid();
    DB::table('subjects')->insert(['id' => $scienceId, 'key' => 'science', 'name' => 'বিজ্ঞান', 'name_en' => 'Science', 'sort_order' => 4, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $row = fn (string $subjectId) => ['id' => newUlid(), 'academic_level_id' => academicLevelId(), 'subject_id' => $subjectId, 'created_by_user_id' => $author->id, 'created_at' => now(), 'updated_at' => now()];

    expectRefused(fn () => DB::table('curricula')->insert($row($scienceId)));

    DB::table('curricula')->insert($row(subjectId('mathematics')));
    expectRefused(fn () => DB::table('curricula')->insert($row(subjectId('mathematics'))));
});

it('refuses two open versions, two current versions and incoherent lifecycle columns', function () {
    $author = curriculumAuthor();
    $reviewer = curriculumReviewer();
    $curriculum = curriculumFor($author);
    curriculumVersionFor($curriculum, $author);
    curriculumVersionFor(curriculumFor($author, 'bangla'), $author, ['status' => CurriculumVersionStatus::Published], $reviewer);
    $insert = fn (array $overrides) => DB::table('curriculum_versions')->insert(rawCurriculumVersion($curriculum, $author->id, $overrides));
    $published = ['submitted_at' => now(), 'document_sha256' => str_repeat('a', 64), 'published_at' => now(), 'published_by_user_id' => $reviewer->id];

    expectRefused(fn () => $insert([]));
    expectRefused(fn () => $insert(['status' => 'in_review', 'submitted_at' => now(), 'document_sha256' => str_repeat('a', 64)]));

    $insert(['status' => 'published', ...$published]);
    expectRefused(fn () => $insert(['status' => 'published', ...$published]));
    expectRefused(fn () => $insert(['status' => 'superseded', ...$published, 'published_by_user_id' => $author->id, 'superseded_at' => now()]));
    expectRefused(fn () => $insert(['status' => 'superseded', ...$published]));
    expectRefused(fn () => $insert(['status' => 'superseded', 'submitted_at' => null, 'document_sha256' => null, 'published_at' => now(), 'published_by_user_id' => $reviewer->id, 'superseded_at' => now()]));
    $discarded = ['status' => 'discarded', 'discarded_at' => now(), 'discarded_by_user_id' => $author->id];
    $insert($discarded);
    expectRefused(fn () => $insert(['status' => 'discarded']));
    expectRefused(fn () => $insert(['status' => 'discarded', 'discarded_at' => now()]));
    expectRefused(fn () => $insert([...$discarded, 'status' => 'withdrawn']));
    expectRefused(fn () => $insert([...$discarded, 'section_term' => 'part']));
    expectRefused(fn () => $insert([...$discarded, 'textbook_edition' => '']));
    expectRefused(fn () => $insert([...$discarded, 'page_count' => 1000]));
    expectRefused(fn () => $insert([...$discarded, 'page_count' => 0]));
    expectRefused(fn () => $insert([...$discarded, 'version_number' => 0]));

    $other = curriculumFor($author, 'english');
    $draft = fn (array $overrides) => DB::table('curriculum_versions')->insert(rawCurriculumVersion($other, $author->id, $overrides));
    expectRefused(fn () => $draft(['submitted_at' => now(), 'document_sha256' => str_repeat('a', 64)]));
    expectRefused(fn () => $draft(['status' => 'in_review', 'submitted_at' => now()]));
    expectRefused(fn () => $draft(['status' => 'in_review', 'document_sha256' => str_repeat('a', 64)]));
    expectRefused(fn () => $draft(['version' => 0]));
});

it('refuses a source version from another curriculum and a subject that is not the curriculum\'s', function () {
    $author = curriculumAuthor();
    $mathematics = curriculumFor($author);
    $bangla = curriculumFor($author, 'bangla');
    $banglaVersion = curriculumVersionFor($bangla, $author, ['status' => CurriculumVersionStatus::Discarded]);

    expectRefused(fn () => DB::table('curriculum_versions')->insert(rawCurriculumVersion($mathematics, $author->id, ['source_version_id' => $banglaVersion->id])));
    expectRefused(fn () => DB::table('curriculum_versions')->insert(rawCurriculumVersion($mathematics, $author->id, ['subject_id' => subjectId('bangla')])));

    $source = curriculumVersionFor($mathematics, $author, ['status' => CurriculumVersionStatus::Discarded]);
    DB::table('curriculum_versions')->insert(rawCurriculumVersion($mathematics, $author->id, ['source_version_id' => $source->id]));

    expect(CurriculumVersion::query()->where('source_version_id', $source->id)->count())->toBe(1);
});

it('refuses chapters with invalid numbers or pages, and duplicate lineage ids', function () {
    $author = curriculumAuthor();
    $version = curriculumVersionFor(curriculumFor($author), $author);
    $chapter = fn (array $overrides) => DB::table('curriculum_chapters')->insert([
        'id' => newUlid(), 'curriculum_version_id' => $version->id, 'lineage_id' => newUlid(), 'number' => 1, 'page_start' => 10, 'page_end' => 20, ...$overrides,
    ]);

    expectRefused(fn () => $chapter(['page_end' => 9]));
    expectRefused(fn () => $chapter(['page_end' => null]));
    expectRefused(fn () => $chapter(['page_start' => null]));
    expectRefused(fn () => $chapter(['page_start' => 0]));
    expectRefused(fn () => $chapter(['page_end' => 1000]));
    expectRefused(fn () => $chapter(['number' => 0]));
    expectRefused(fn () => $chapter(['number' => 100]));

    $chapter(['page_start' => null, 'page_end' => null]);
    $lineage = newUlid();
    $chapter(['lineage_id' => $lineage, 'number' => 2]);
    expectRefused(fn () => $chapter(['lineage_id' => $lineage, 'number' => 3]));

    $existing = chapterFor($version, 4);
    $topic = topicFor($existing, 1);
    $exercise = exerciseFor($topic, 6, '2', 2);
    expectRefused(fn () => topicFor($existing, 2, ['lineage_id' => $topic->lineage_id]));
    expectRefused(fn () => exerciseFor($topic, 5, '1', 1, ['lineage_id' => $exercise->lineage_id]));
    expectRefused(fn () => topicFor($existing, 0));
    expectRefused(fn () => topicFor($existing, 201));
    expectRefused(fn () => topicFor($existing, 3, ['page_start' => 9, 'page_end' => 8]));
});

it('refuses topics and exercises outside their parent\'s version, and invalid exercises', function () {
    $author = curriculumAuthor();
    $first = curriculumVersionFor(curriculumFor($author), $author);
    $second = curriculumVersionFor(curriculumFor($author, 'bangla'), $author);
    $chapterOfFirst = chapterFor($first);
    $topicOfSecond = topicFor(chapterFor($second));

    expectRefused(fn () => topicFor($chapterOfFirst, 1, ['curriculum_version_id' => $second->id]));
    expectRefused(fn () => exerciseFor($topicOfSecond, 5, '1', 1, ['curriculum_version_id' => $first->id]));
    expectRefused(fn () => exerciseFor($topicOfSecond, 0, '1'));
    expectRefused(fn () => exerciseFor($topicOfSecond, 1000, '1'));
    expectRefused(fn () => exerciseFor($topicOfSecond, 5, ''));
    expectRefused(fn () => exerciseFor($topicOfSecond, 5, '1', 0));
    expectRefused(fn () => exerciseFor($topicOfSecond, 5, '1', 101));
});

it('refuses bad concept keys, duplicate keys and concepts of another subject', function () {
    $author = curriculumAuthor();
    $concept = fn (string $key, string $subject = 'mathematics') => DB::table('learning_concepts')->insert([
        'id' => newUlid(), 'subject_id' => subjectId($subject), 'key' => $key, 'created_by_user_id' => $author->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    foreach (['ab', 'Abc', '1abc', 'abc-d', 'abc d', 'গণিত', str_repeat('a', 65), '_abc'] as $bad) {
        expectRefused(fn () => $concept($bad));
    }

    $concept('times_tables');
    expectRefused(fn () => $concept('times_tables'));
    $concept('times_tables', 'bangla');

    $version = curriculumVersionFor(curriculumFor($author), $author);
    $banglaConcept = learningConceptFor('letters', $author, 'bangla');

    expectRefused(fn () => versionConceptFor($version, $banglaConcept));
    expectRefused(fn () => versionConceptFor($version, learningConceptFor('taught_level', $author), ConceptRole::Taught, 2));
    expectRefused(fn () => versionConceptFor($version, learningConceptFor('foundation_level', $author), ConceptRole::Foundation, 13));
    expectRefused(fn () => versionConceptFor($version, learningConceptFor('position_zero', $author), ConceptRole::Taught, null, 0));

    $twice = learningConceptFor('twice_used', $author);
    versionConceptFor($version, $twice);
    expectRefused(fn () => versionConceptFor($version, $twice));
});

it('refuses topic links outside the version and a second introducing topic', function () {
    $author = curriculumAuthor();
    $version = curriculumVersionFor(curriculumFor($author), $author);
    $chapter = chapterFor($version);
    $first = topicFor($chapter, 1);
    $second = topicFor($chapter, 2);
    $inVersion = learningConceptFor('in_version', $author);
    $outside = learningConceptFor('outside_version', $author);
    versionConceptFor($version, $inVersion);

    expectRefused(fn () => topicConceptFor($first, $outside));

    topicConceptFor($first, $inVersion);
    expectRefused(fn () => topicConceptFor($second, $inVersion));
    topicConceptFor($second, $inVersion, TopicConceptRelation::Practises);
    $third = learningConceptFor('another_one', $author);
    versionConceptFor($version, $third);
    expectRefused(fn () => DB::table('curriculum_topic_concepts')->insert([
        'curriculum_version_id' => $version->id, 'curriculum_topic_id' => $first->id, 'learning_concept_id' => $third->id, 'relation' => 'explains',
    ]));

    $otherVersion = curriculumVersionFor(curriculumFor($author, 'english'), $author);
    expectRefused(fn () => DB::table('curriculum_topic_concepts')->insert([
        'curriculum_version_id' => $otherVersion->id, 'curriculum_topic_id' => $first->id, 'learning_concept_id' => $inVersion->id, 'relation' => 'practises',
    ]));
});

it('refuses self edges, edges outside the version and duplicate edges', function () {
    $author = curriculumAuthor();
    $version = curriculumVersionFor(curriculumFor($author), $author);
    $a = learningConceptFor('concept_a', $author);
    $b = learningConceptFor('concept_b', $author);
    $outside = learningConceptFor('concept_outside', $author);
    versionConceptFor($version, $a);
    versionConceptFor($version, $b);

    expectRefused(fn () => prerequisiteFor($version, $a, $a));
    expectRefused(fn () => prerequisiteFor($version, $a, $outside));
    expectRefused(fn () => prerequisiteFor($version, $outside, $a));

    prerequisiteFor($version, $b, $a);
    expectRefused(fn () => prerequisiteFor($version, $b, $a));
});

it('refuses events that break four-eyes, miss a message or name another author', function () {
    $author = curriculumAuthor();
    $reviewer = curriculumReviewer();
    $version = curriculumVersionFor(curriculumFor($author), $author);

    expectRefused(fn () => rawEvent($version, $author->id, 'changes_requested', ['message' => 'নিজের সংস্করণে পরিবর্তন চাওয়া']));
    expectRefused(fn () => rawEvent($version, $author->id, 'published'));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'changes_requested'));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'discarded'));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'changes_requested', ['message' => '']));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'discarded', ['message' => '']));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'created', ['version_author_user_id' => $reviewer->id]));
    expectRefused(fn () => rawEvent($version, $reviewer->id, 'withdrawn', ['message' => 'Curricula are never withdrawn.']));

    rawEvent($version, $author->id, 'created');
    rawEvent($version, $author->id, 'discarded');
    rawEvent($version, $reviewer->id, 'discarded', ['message' => 'A reason from the reviewer.']);
    rawEvent($version, $reviewer->id, 'changes_requested', ['message' => 'Please fix chapter 1.']);
    rawEvent($version, $reviewer->id, 'published');

    expect(DB::table('curriculum_version_events')->where('curriculum_version_id', $version->id)->count())->toBe(5);
});

it('refuses unknown locales, duplicate translations and empty titles', function () {
    $author = curriculumAuthor();
    $version = curriculumVersionFor(curriculumFor($author), $author);
    $chapter = chapterFor($version, 1, [], null);
    $topic = topicFor($chapter, 1, [], null);
    $concept = versionConceptFor($version, learningConceptFor('named_concept', $author), ConceptRole::Taught, null, null, null);
    $insert = fn (string $table, string $key, string $id, string $locale, array $text) => DB::table($table)->insert([$key => $id, 'locale' => $locale, ...$text, 'created_at' => now(), 'updated_at' => now()]);

    expectRefused(fn () => $insert('curriculum_version_translations', 'curriculum_version_id', $version->id, 'fr', ['textbook_title' => 'Manuel']));
    expectRefused(fn () => $insert('curriculum_version_translations', 'curriculum_version_id', $version->id, 'bn', ['textbook_title' => 'দ্বিতীয় শিরোনাম']));
    expectRefused(fn () => $insert('curriculum_version_translations', 'curriculum_version_id', $version->id, 'en', ['textbook_title' => '']));
    expectRefused(fn () => $insert('curriculum_chapter_translations', 'curriculum_chapter_id', $chapter->id, 'fr', ['title' => 'Chapitre']));
    expectRefused(fn () => $insert('curriculum_topic_translations', 'curriculum_topic_id', $topic->id, 'fr', ['title' => 'Sujet']));
    expectRefused(fn () => $insert('curriculum_version_concept_translations', 'curriculum_version_concept_id', $concept->id, 'fr', ['name' => 'Idée']));
    expectRefused(fn () => $insert('curriculum_version_concept_translations', 'curriculum_version_concept_id', $concept->id, 'bn', ['name' => '']));

    $insert('curriculum_chapter_translations', 'curriculum_chapter_id', $chapter->id, 'en', ['title' => 'Test chapter 4']);
    expectRefused(fn () => $insert('curriculum_chapter_translations', 'curriculum_chapter_id', $chapter->id, 'en', ['title' => 'Test chapter 5']));
});
