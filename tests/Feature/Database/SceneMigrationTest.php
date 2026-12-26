<?php

/*
| The scene migration (owner decision O-16, 2026_11_03_100001): two ALTER
| statements that MySQL commits one by one, so it must be safe to run again
| after it stopped between them. Each statement looks for its own effect in
| information_schema and is skipped when it is already there.
*/

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const SCENE_MIGRATION = '/migrations/2026_11_03_100001_add_scene_to_content_slides.php';

/**
 * A fresh instance of the migration.
 */
function sceneMigration(): object
{
    return require database_path().SCENE_MIGRATION;
}

/**
 * What the migration changes: the CHECKs of both tables and the scene column.
 *
 * @return array<string, mixed>
 */
function sceneSchema(): array
{
    $checks = fn (string $table): array => array_map(
        fn (object $row): string => (string) $row->name,
        DB::select('select constraint_name as name from information_schema.table_constraints where table_schema = database() and table_name = ? and constraint_type = ? order by constraint_name', [$table, 'CHECK']),
    );
    $column = DB::selectOne('select column_type as type, is_nullable as nullable from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', ['content_slide_translations', 'scene']);

    return [
        'slides' => $checks('content_slides'),
        'translations' => $checks('content_slide_translations'),
        'scene' => $column === null ? null : [(string) $column->type, (string) $column->nullable],
    ];
}

/**
 * The first ALTER undone (content_slides back to image and Lottie only), as if the migration had stopped
 * before it, or died during the second.
 */
function undoSceneSlides(): void
{
    DB::statement(
        "alter table `content_slides` add constraint `content_slides_type_check` check (`type` in ('image', 'lottie')), drop check `content_slides_type_v2_check`, drop check `content_slides_scene_check`",
    );
}

/**
 * The second ALTER undone (content_slide_translations without its scene column and checks).
 */
function undoSceneTranslations(): void
{
    DB::statement(
        'alter table `content_slide_translations` add constraint `content_slide_translations_visual_check` check (`visual_media_kind` = `slide_type`), '
        .'drop check `content_slide_translations_visual_v2_check`, drop check `content_slide_translations_scene_check`, '
        .'drop check `content_slide_translations_scene_plain_check`, drop check `content_slide_translations_scene_alt_check`, drop column `scene`',
    );
}

it('does nothing when it runs again on a migrated database', function () {
    $migrated = sceneSchema();

    expect($migrated['scene'])->toBe(['json', 'YES'])
        ->and($migrated['slides'])->toContain('content_slides_scene_check', 'content_slides_type_v2_check')
        ->and($migrated['slides'])->not->toContain('content_slides_type_check');

    // Unguarded, the first ALTER fails on the constraint names it adds a second time.
    sceneMigration()->up();

    expect(sceneSchema())->toBe($migrated);
});

it('finishes what it left undone when it stopped between its two statements', function () {
    $migrated = sceneSchema();

    try {
        undoSceneTranslations();
        expect(sceneSchema()['scene'])->toBeNull();

        // The first statement is applied, the second is not: running it again applies the second only.
        sceneMigration()->up();

        expect(sceneSchema())->toBe($migrated);
    } finally {
        sceneMigration()->up();
    }
});

it('applies both statements when neither was applied, and the first alone when only it is missing', function () {
    $migrated = sceneSchema();

    try {
        undoSceneSlides();
        undoSceneTranslations();

        expect(sceneSchema()['slides'])->toContain('content_slides_type_check')->not->toContain('content_slides_scene_check');

        sceneMigration()->up();

        expect(sceneSchema())->toBe($migrated);

        undoSceneSlides();
        sceneMigration()->up();

        expect(sceneSchema())->toBe($migrated);
    } finally {
        sceneMigration()->up();
    }
});

it('can be taken back and forth, and a second take-back does nothing', function () {
    $migrated = sceneSchema();

    try {
        sceneMigration()->down();
        $back = sceneSchema();

        expect($back['scene'])->toBeNull()
            ->and($back['slides'])->toContain('content_slides_type_check')->not->toContain('content_slides_scene_check');

        sceneMigration()->down();

        expect(sceneSchema())->toBe($back);
    } finally {
        sceneMigration()->up();
    }

    expect(sceneSchema())->toBe($migrated);
});
