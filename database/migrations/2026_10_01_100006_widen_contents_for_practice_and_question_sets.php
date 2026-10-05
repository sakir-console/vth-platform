<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 (M06, D-203): allows the content kinds `practice` and
 * `question_set`, and adds the unique (id, kind) key that lets practice
 * targets and assessment items prove a content's kind. One ALTER statement:
 * the wider CHECK is added before the narrower one is dropped (D-115), so
 * the column is never unconstrained; the unique is a superset of the
 * primary key, so every existing row stays valid. Takes a metadata lock:
 * run it while the application is quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'alter table `contents` '
            ."add constraint `contents_kind_v2_check` check (`kind` in ('lesson', 'refresher', 'practice', 'question_set')), "
            .'drop check `contents_kind_check`, '
            .'add unique `contents_kind_scope_unique` (`id`, `kind`)',
        );
    }

    /**
     * Fails while a Phase 5 foreign key uses the key or a practice or
     * question-set content exists. Never run against vth_platform
     * (fix-forward only).
     */
    public function down(): void
    {
        DB::statement(
            'alter table `contents` '
            .'drop index `contents_kind_scope_unique`, '
            ."add constraint `contents_kind_check` check (`kind` in ('lesson', 'refresher')), "
            .'drop check `contents_kind_v2_check`',
        );
    }
};
