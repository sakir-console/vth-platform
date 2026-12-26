<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision O-16 (interactive slides, docs/interactive-slides.md): a
 * third slide type, `scene`, whose language rows hold an inert scene (a
 * closed-allow-list JSON document validated by SceneValidator) in the new
 * nullable column `content_slide_translations.scene`.
 *
 * Fix-forward only (the database is migrated). One ALTER statement per
 * table adds the column and the wider CHECKs and drops the ones they
 * replace, so a table is never unconstrained (D-115, M21 precedent); the new
 * CHECKs are validated against every existing image and Lottie row, which
 * all stay valid. No column used by a foreign key changes: `scene` fits
 * `type` / `slide_type` varchar(8), and a scene row's `visual_media_kind` is
 * `image` because its visual is the poster picture. A scene's other pictures
 * live inside the JSON and are checked by the save (they are media assets of
 * kind image) and part of the version's media closure.
 *
 *  content_slides: `type` also allows `scene`; a scene has no hold time,
 *  loop or still frame.
 *
 *  content_slide_translations: the visual's kind is the slide type, or
 *  `image` for a scene; `scene` is present exactly on scene rows; a scene
 *  row has no caption, transcript or narration and an alt text of 1–250
 *  characters (the start slide's, docs/interactive-slides.md). Takes a
 *  metadata lock: run it while the application is quiet.
 *
 * Re-runnable. MySQL commits every ALTER on its own, so the two statements
 * are not one transaction: if the second fails (a lock timeout, a lost
 * connection) the first stays applied and the migration is not recorded.
 * Each statement therefore first looks in information_schema for the effect
 * it makes and is skipped when it is already there, so recovering is simply
 * running `php artisan migrate` again: it applies what is missing. The
 * same holds for down().
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->failFast();

        // The last constraint the first ALTER adds says whether all of it happened (an ALTER is atomic per table).
        if (! $this->hasConstraint('content_slides', 'content_slides_scene_check')) {
            DB::statement(
                'alter table `content_slides` '
                ."add constraint `content_slides_type_v2_check` check (`type` in ('image', 'lottie', 'scene')), "
                ."add constraint `content_slides_scene_check` check (`type` <> 'scene' or (`hold_seconds` is null and `loop_animation` = false and `still_frame` is null)), "
                .'drop check `content_slides_type_check`',
            );
        }

        if (! $this->hasColumn('content_slide_translations', 'scene')) {
            DB::statement(
                'alter table `content_slide_translations` '
                .'add column `scene` json null after `audio_media_kind`, '
                ."add constraint `content_slide_translations_visual_v2_check` check ((`slide_type` = 'scene' and `visual_media_kind` = 'image') or (`slide_type` <> 'scene' and `visual_media_kind` = `slide_type`)), "
                ."add constraint `content_slide_translations_scene_check` check ((`slide_type` = 'scene') = (`scene` is not null)), "
                ."add constraint `content_slide_translations_scene_plain_check` check (`slide_type` <> 'scene' or (`caption` is null and `transcript` is null and `audio_media_id` is null)), "
                ."add constraint `content_slide_translations_scene_alt_check` check (`slide_type` <> 'scene' or (`alt` is not null and char_length(`alt`) <= 250)), "
                .'drop check `content_slide_translations_visual_check`',
            );
        }
    }

    /**
     * Restores the Phase 4 CHECKs and drops the column. Fails while a
     * `scene` row exists. Never run against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        $this->failFast();

        if ($this->hasColumn('content_slide_translations', 'scene')) {
            DB::statement(
                'alter table `content_slide_translations` '
                .'add constraint `content_slide_translations_visual_check` check (`visual_media_kind` = `slide_type`), '
                .'drop check `content_slide_translations_visual_v2_check`, '
                .'drop check `content_slide_translations_scene_check`, '
                .'drop check `content_slide_translations_scene_plain_check`, '
                .'drop check `content_slide_translations_scene_alt_check`, '
                .'drop column `scene`',
            );
        }

        if ($this->hasConstraint('content_slides', 'content_slides_scene_check')) {
            DB::statement(
                'alter table `content_slides` '
                ."add constraint `content_slides_type_check` check (`type` in ('image', 'lottie')), "
                .'drop check `content_slides_type_v2_check`, '
                .'drop check `content_slides_scene_check`',
            );
        }
    }

    /**
     * An ALTER needs an exclusive metadata lock, and MySQL's default wait for it is a year: one forgotten open
     * transaction on these tables would make every lesson read queue behind the waiting ALTER. Give up after
     * 10 seconds instead; nothing has changed then, and the migration is safe to run again.
     */
    private function failFast(): void
    {
        DB::statement('set session lock_wait_timeout = 10');
    }

    private function hasConstraint(string $table, string $name): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('table_schema', DB::raw('database()'))
            ->where('table_name', $table)
            ->where('constraint_name', $name)
            ->where('constraint_type', 'CHECK')
            ->exists();
    }

    private function hasColumn(string $table, string $name): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', DB::raw('database()'))
            ->where('table_name', $table)
            ->where('column_name', $name)
            ->exists();
    }
};
