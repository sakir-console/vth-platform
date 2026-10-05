<?php

/*
| Phase 3 content tables (T15–T22): the database refuses records that break
| scope, pinning, media kinds, lifecycle and four-eyes rules (spec §3.2,
| §3.5), whatever the Actions do. Raw inserts only.
*/

require_once __DIR__.'/../../Helpers/Content.php';

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    $this->outline = publishedOutline(curriculumFor($this->author), $this->author, $this->reviewer);
    $this->other = publishedOutline(curriculumFor($this->author, 'bangla'), $this->author, $this->reviewer, 'bangla');
});

const CONTENT_TABLES = [
    'content_block_translations', 'content_blocks', 'content_check_item_translations', 'content_check_items', 'content_check_misconception_links',
    'content_check_option_translations', 'content_check_options', 'content_check_question_concepts', 'content_check_question_translations',
    'content_check_questions', 'content_practice_targets', 'content_slide_translations', 'content_slides', 'content_version_concepts', 'content_version_events',
    'content_version_translations', 'content_versions', 'contents', 'media_assets',
];

function refusedByDatabase(callable $write): void
{
    expect($write)->toThrow(QueryException::class);
}

/**
 * A raw content_versions row.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function rawContentVersion(Content $content, string $pinId, ?string $topicId, User $author, array $overrides = []): array
{
    return [
        'id' => newUlid(),
        'content_id' => $content->id,
        'curriculum_id' => $content->curriculum_id,
        'anchor' => $content->anchor->value,
        'curriculum_version_id' => $pinId,
        'curriculum_topic_id' => $topicId,
        'version_number' => random_int(100, 60000),
        'status' => 'discarded',
        'discarded_at' => now(),
        'discarded_by_user_id' => $author->id,
        'author_user_id' => $author->id,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
        ...$overrides,
    ];
}

it('creates exactly the nineteen content tables (Phase 3, the Phase 4 checks and slides, the Phase 5 links and practice targets)', function () {
    $placeholders = implode(', ', array_fill(0, count(CONTENT_TABLES), '?'));
    $tables = collect(DB::select("select table_name as name from information_schema.tables where table_schema = database() and (table_name like 'content%' or table_name = 'media_assets')"))
        ->pluck('name')->sort()->values()->all();

    expect($tables)->toBe(CONTENT_TABLES);

    $unique = collect(DB::select(
        "select distinct index_name as name from information_schema.statistics where table_schema = database() and non_unique = 0 and index_name like '%scope_unique' and table_name in ({$placeholders})",
        CONTENT_TABLES,
    ))->pluck('name')->sort()->values()->all();

    expect($unique)->toBe([
        'content_blocks_type_scope_unique', 'content_blocks_variant_scope_unique', 'content_check_misconception_links_scope_unique', 'content_check_options_answer_scope_unique',
        'content_check_question_concepts_scope_unique', 'content_check_questions_draw_scope_unique', 'content_check_questions_type_scope_unique',
        'content_check_questions_version_scope_unique', 'content_practice_targets_run_scope_unique', 'content_slides_type_scope_unique', 'content_versions_author_scope_unique',
        'content_versions_content_scope_unique', 'content_versions_curriculum_scope_unique', 'contents_kind_scope_unique', 'contents_scope_unique', 'media_assets_kind_scope_unique',
    ]);

    $mediaChecks = collect(DB::select(
        'select constraint_name as name from information_schema.table_constraints where table_schema = database() and constraint_type = ? and table_name = ?',
        ['CHECK', 'media_assets'],
    ))->pluck('name')->sort()->values()->all();

    expect($mediaChecks)->toBe([
        'media_assets_dimensions_v2_check', 'media_assets_duration_check', 'media_assets_kind_v2_check', 'media_assets_label_check',
        'media_assets_scan_check', 'media_assets_size_check', 'media_assets_status_check', 'media_assets_type_v2_check',
    ]);

    $source = DB::selectOne(
        'select table_name, referenced_table_name from information_schema.referential_constraints where constraint_schema = database() and constraint_name = ?',
        ['content_versions_source_fk'],
    );

    expect($source)->not->toBeNull()
        ->and($source->table_name ?? $source->TABLE_NAME)->toBe('content_versions')
        ->and($source->referenced_table_name ?? $source->REFERENCED_TABLE_NAME)->toBe('content_versions');
});

it('keeps a version on its content\'s curriculum and anchor, and inside its pin', function () {
    $pin = $this->outline['version'];
    [$topic, $otherTopic] = $this->outline['topics'];
    $content = contentFor($pin->curriculum, $this->author);
    $insert = fn (array $overrides) => DB::table('content_versions')->insert(rawContentVersion($content, $pin->id, $topic->id, $this->author, $overrides));

    refusedByDatabase(fn () => $insert(['curriculum_id' => $this->other['version']->curriculum_id]));
    refusedByDatabase(fn () => $insert(['anchor' => 'concept', 'curriculum_topic_id' => null]));
    refusedByDatabase(fn () => $insert(['curriculum_version_id' => $this->other['version']->id]));
    refusedByDatabase(fn () => $insert(['curriculum_topic_id' => $this->other['topics'][0]->id]));
    refusedByDatabase(fn () => $insert(['curriculum_exercise_id' => $this->outline['exercise']->id, 'curriculum_topic_id' => $otherTopic->id]));
    refusedByDatabase(fn () => $insert(['curriculum_topic_id' => null]));

    $conceptContent = contentFor($pin->curriculum, $this->author, ContentAnchor::Concept);
    $conceptInsert = fn (array $overrides) => DB::table('content_versions')->insert(rawContentVersion($conceptContent, $pin->id, null, $this->author, $overrides));
    refusedByDatabase(fn () => $conceptInsert(['curriculum_topic_id' => $topic->id]));
    refusedByDatabase(fn () => $conceptInsert(['curriculum_exercise_id' => $this->outline['exercise']->id]));

    // A later curriculum version of the same curriculum: its topic is not the pin's.
    $next = curriculumVersionFor($pin->curriculum, $this->author);
    $nextTopics = copyOutline($pin, $next);
    refusedByDatabase(fn () => $insert(['curriculum_topic_id' => $nextTopics[$topic->lineage_id]->id]));

    $insert(['curriculum_exercise_id' => $this->outline['exercise']->id]);
    $conceptInsert([]);

    expect(ContentVersion::query()->count())->toBe(2);
});

it('refuses two open or published versions and incoherent lifecycle columns', function () {
    $pin = $this->outline['version'];
    $topic = $this->outline['topics'][0];
    $content = contentFor($pin->curriculum, $this->author);
    $insert = fn (array $overrides) => DB::table('content_versions')->insert(rawContentVersion($content, $pin->id, $topic->id, $this->author, $overrides));
    $open = ['status' => 'draft', 'discarded_at' => null, 'discarded_by_user_id' => null];
    $published = ['status' => 'published', 'discarded_at' => null, 'discarded_by_user_id' => null, 'submitted_at' => now(), 'document_sha256' => str_repeat('c', 64), 'published_at' => now(), 'published_by_user_id' => $this->reviewer->id];

    $insert($open);
    refusedByDatabase(fn () => $insert($open));
    refusedByDatabase(fn () => $insert([...$open, 'status' => 'in_review', 'submitted_at' => now(), 'document_sha256' => str_repeat('c', 64)]));

    $insert($published);
    refusedByDatabase(fn () => $insert($published));
    refusedByDatabase(fn () => $insert([...$published, 'status' => 'superseded', 'superseded_at' => now(), 'published_by_user_id' => $this->author->id]));
    refusedByDatabase(fn () => $insert([...$published, 'status' => 'withdrawn', 'withdrawn_at' => now()]));
    refusedByDatabase(fn () => $insert([...$published, 'status' => 'superseded']));

    $other = contentFor($pin->curriculum, $this->author);
    $draft = fn (array $overrides) => DB::table('content_versions')->insert(rawContentVersion($other, $pin->id, $topic->id, $this->author, [...$open, ...$overrides]));
    refusedByDatabase(fn () => $draft(['status' => 'in_review', 'submitted_at' => now()]));
    refusedByDatabase(fn () => $draft(['submitted_at' => now(), 'document_sha256' => str_repeat('c', 64)]));
    refusedByDatabase(fn () => $draft(['status' => 'retired']));
    refusedByDatabase(fn () => $draft(['page_start' => 5]));
    refusedByDatabase(fn () => $draft(['page_start' => 5, 'page_end' => 4]));
    refusedByDatabase(fn () => $draft(['estimated_minutes' => 31]));
    refusedByDatabase(fn () => $draft(['estimated_minutes' => 0]));
    refusedByDatabase(fn () => $draft(['version' => 0]));
    refusedByDatabase(fn () => DB::table('contents')->insert(['id' => newUlid(), 'curriculum_id' => $pin->curriculum_id, 'kind' => 'quiz', 'anchor' => 'topic', 'created_by_user_id' => $this->author->id]));
    refusedByDatabase(fn () => DB::table('contents')->insert(['id' => newUlid(), 'curriculum_id' => $pin->curriculum_id, 'kind' => 'lesson', 'anchor' => 'page', 'created_by_user_id' => $this->author->id]));
});

it('refuses lesson concepts outside the pin and a pin that differs from the version\'s', function () {
    $pin = $this->outline['version'];
    $version = contentVersionFor(contentFor($pin->curriculum, $this->author, ContentAnchor::Concept), $pin, $this->author);
    $outside = learningConceptFor('not_in_the_pin', $this->author);

    refusedByDatabase(fn () => contentConceptFor($version, $outside));
    refusedByDatabase(fn () => contentConceptFor($version, $this->other['concepts']['first']));

    $next = curriculumVersionFor($pin->curriculum, $this->author);
    copyOutline($pin, $next);
    refusedByDatabase(fn () => DB::table('content_version_concepts')->insert([
        'content_version_id' => $version->id, 'curriculum_version_id' => $next->id, 'learning_concept_id' => $this->outline['concepts']['first']->id,
    ]));

    contentConceptFor($version, $this->outline['concepts']['first']);
    refusedByDatabase(fn () => contentConceptFor($version, $this->outline['concepts']['first']));
});

it('keeps media in their slots and block types equal to their translations', function () {
    $pin = $this->outline['version'];
    $version = contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0]);
    $image = mediaAssetFor($this->author, MediaKind::Image);
    $audio = mediaAssetFor($this->author, MediaKind::Audio);

    refusedByDatabase(fn () => blockFor($version, BlockType::Image, Variant::Primary, 1, ['decorative' => false], ['image_media_id' => $audio->id, 'image_media_kind' => 'audio']));
    refusedByDatabase(fn () => blockFor($version, BlockType::Image, Variant::Primary, 1, ['decorative' => false], ['image_media_id' => $audio->id, 'image_media_kind' => 'image']));
    refusedByDatabase(fn () => blockFor($version, BlockType::Image, Variant::Primary, 1, ['decorative' => false]));
    refusedByDatabase(fn () => blockFor($version, BlockType::Paragraph, Variant::Primary, 1, [], ['image_media_id' => $image->id, 'image_media_kind' => 'image']));
    refusedByDatabase(fn () => blockFor($version, BlockType::Heading, Variant::Primary, 0));
    refusedByDatabase(fn () => blockFor($version, BlockType::Heading, Variant::Primary, 41));
    $rawBlock = fn (array $overrides) => DB::table('content_blocks')->insert(['id' => newUlid(), 'content_version_id' => $version->id, 'lineage_id' => newUlid(), 'variant' => 'primary', 'position' => 1, 'type' => 'heading', 'settings' => '{}', ...$overrides]);
    refusedByDatabase(fn () => $rawBlock(['variant' => 'funny']));
    refusedByDatabase(fn () => $rawBlock(['type' => 'video']));
    refusedByDatabase(fn () => blockFor($version, BlockType::Heading, Variant::Primary, 1, [], ['settings' => '[]']));
    refusedByDatabase(fn () => blockFor($version, BlockType::Heading, Variant::Primary, 1, [], ['settings' => '"text"']));

    $heading = blockFor($version, BlockType::Heading);
    $picture = blockFor($version, BlockType::Image, Variant::Drawing, 1, ['decorative' => false], ['image_media_id' => $image->id, 'image_media_kind' => 'image']);
    $sound = blockFor($version, BlockType::Audio, Variant::Primary, 2);

    refusedByDatabase(fn () => blockFor($version, BlockType::Heading, Variant::Primary, 3, [], ['lineage_id' => $heading->lineage_id]));

    $translation = fn (string $blockId, string $type, array $overrides = []) => DB::table('content_block_translations')->insert([
        'content_block_id' => $blockId, 'block_type' => $type, 'locale' => 'bn', 'body' => '{"text":"শিরোনাম"}', 'created_at' => now(), 'updated_at' => now(), ...$overrides,
    ]);

    refusedByDatabase(fn () => $translation($heading->id, 'paragraph'));
    refusedByDatabase(fn () => $translation($heading->id, 'heading', ['body' => '[]']));
    refusedByDatabase(fn () => $translation($heading->id, 'heading', ['locale' => 'fr']));
    refusedByDatabase(fn () => $translation($heading->id, 'heading', ['audio_media_id' => $audio->id, 'audio_media_kind' => 'audio']));
    refusedByDatabase(fn () => $translation($sound->id, 'audio', ['body' => '{"transcript":"শব্দ"}']));
    refusedByDatabase(fn () => $translation($sound->id, 'audio', ['body' => '{"transcript":"শব্দ"}', 'audio_media_id' => $image->id, 'audio_media_kind' => 'image']));
    refusedByDatabase(fn () => $translation($sound->id, 'audio', ['body' => '{"transcript":"শব্দ"}', 'audio_media_id' => $image->id, 'audio_media_kind' => 'audio']));

    $translation($heading->id, 'heading');
    $translation($picture->id, 'image', ['body' => '{"alt":"ছবি","caption":null}']);
    $translation($sound->id, 'audio', ['body' => '{"transcript":"শব্দ"}', 'audio_media_id' => $audio->id, 'audio_media_kind' => 'audio']);
    refusedByDatabase(fn () => $translation($heading->id, 'heading'));

    expect(DB::table('content_block_translations')->count())->toBe(3);
});

it('refuses media rows with the wrong type, dimensions, size, path, status or scan state', function () {
    $media = fn (MediaKind $kind, array $state) => mediaAssetFor($this->author, $kind, $state);

    refusedByDatabase(fn () => $media(MediaKind::Image, ['mime_type' => 'audio/mpeg']));
    refusedByDatabase(fn () => $media(MediaKind::Audio, ['mime_type' => 'image/webp', 'width' => null, 'height' => null]));
    refusedByDatabase(fn () => $media(MediaKind::Image, ['mime_type' => 'image/png']));
    refusedByDatabase(fn () => $media(MediaKind::Image, ['width' => null]));
    refusedByDatabase(fn () => $media(MediaKind::Audio, ['width' => 10, 'height' => 10]));
    refusedByDatabase(fn () => $media(MediaKind::Image, ['size_bytes' => 0]));
    $rawMedia = function (array $overrides): void {
        $id = newUlid();
        DB::table('media_assets')->insert(['id' => $id, 'kind' => 'image', 'status' => 'stored', 'disk' => 'content_media', 'storage_path' => 'image/'.$id, 'mime_type' => 'image/webp', 'size_bytes' => 10, 'sha256' => str_repeat('d', 64), 'source_sha256' => str_repeat('e', 64), 'width' => 4, 'height' => 4, 'label' => 'ছবি', 'uploaded_by_user_id' => $this->author->id, ...$overrides]);
    };
    $rawMedia([]);
    refusedByDatabase(fn () => $rawMedia(['status' => 'deleted']));
    refusedByDatabase(fn () => $media(MediaKind::Image, ['scan_status' => 'clean']));
    refusedByDatabase(fn () => $media(MediaKind::Image, ['label' => '']));
    refusedByDatabase(fn () => $rawMedia(['kind' => 'video', 'mime_type' => 'video/mp4']));

    $stored = $media(MediaKind::Image, []);
    refusedByDatabase(fn () => $media(MediaKind::Image, ['storage_path' => $stored->storage_path]));
});

it('accepts the Phase 5 content kinds and proves a content\'s kind by (id, kind) (M06)', function () {
    $checks = collect(DB::select(
        'select constraint_name as name from information_schema.table_constraints where table_schema = database() and constraint_type = ? and table_name = ?',
        ['CHECK', 'contents'],
    ))->pluck('name')->sort()->values()->all();
    $unique = collect(DB::select(
        "select column_name as c from information_schema.statistics where table_schema = database() and table_name = 'contents' and index_name = 'contents_kind_scope_unique' order by seq_in_index",
    ))->pluck('c')->all();
    $insert = fn (string $kind) => DB::table('contents')->insert(['id' => newUlid(), 'curriculum_id' => $this->outline['version']->curriculum_id, 'kind' => $kind, 'anchor' => 'topic', 'created_by_user_id' => $this->author->id]);

    expect($checks)->toBe(['contents_anchor_check', 'contents_kind_v2_check'])
        ->and($unique)->toBe(['id', 'kind']);

    foreach (['lesson', 'refresher', 'practice', 'question_set'] as $kind) {
        $insert($kind);
    }

    refusedByDatabase(fn () => $insert('quiz'));
    refusedByDatabase(fn () => $insert('question-set'));

    expect(DB::table('contents')->whereIn('kind', ['practice', 'question_set'])->count())->toBe(2);
});

it('refuses content events that break four-eyes, miss a message or name another author', function () {
    $pin = $this->outline['version'];
    $version = contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0]);
    $event = fn (string $actorId, string $event, array $overrides = []) => DB::table('content_version_events')->insert([
        'id' => newUlid(), 'content_version_id' => $version->id, 'version_author_user_id' => $version->author_user_id, 'event' => $event, 'actor_user_id' => $actorId, ...$overrides,
    ]);

    refusedByDatabase(fn () => $event($this->author->id, 'published'));
    refusedByDatabase(fn () => $event($this->author->id, 'changes_requested', ['message' => 'নিজের পাঠে পরিবর্তন চাওয়া']));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'changes_requested'));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'withdrawn'));
    refusedByDatabase(fn () => $event($this->author->id, 'withdrawn'));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'withdrawn', ['message' => '']));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'changes_requested', ['message' => '']));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'discarded', ['message' => '']));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'discarded'));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'created', ['version_author_user_id' => $this->reviewer->id]));
    refusedByDatabase(fn () => $event($this->reviewer->id, 'archived'));

    $event($this->author->id, 'created');
    $event($this->author->id, 'withdrawn', ['message' => 'An emergency takedown by the author.']);
    $event($this->author->id, 'discarded');
    $event($this->reviewer->id, 'discarded', ['message' => 'A reason from the reviewer.']);
    $event($this->reviewer->id, 'published');

    expect(DB::table('content_version_events')->count())->toBe(5);
});

it('refuses a version in review without a document hash', function () {
    $pin = $this->outline['version'];

    refusedByDatabase(fn () => contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0], ['status' => ContentVersionStatus::InReview, 'document_sha256' => null]));
    refusedByDatabase(fn () => DB::table('content_version_translations')->insert(['content_version_id' => contentVersionFor(contentFor($pin->curriculum, $this->author), $pin, $this->author, $this->outline['topics'][0])->id, 'locale' => 'bn', 'title' => 'দ্বিতীয়']));
});
