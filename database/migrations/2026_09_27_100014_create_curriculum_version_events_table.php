<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T14): the append-only history of a curriculum version. The
 * composite key pins each row to the version's author, so the four-eyes
 * rule (nobody requests changes on, or publishes, their own version) holds
 * in the database. Review messages and discard reasons live here, never in
 * the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_version_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('curriculum_version_id');
            $table->ulid('version_author_user_id');
            $table->string('event', 24);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->foreignUlid('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('message', 2000)->nullable();
            $table->timestamp('occurred_at', 6)->useCurrent();

            $table->index(['curriculum_version_id', 'version_author_user_id'], 'curriculum_version_events_version_fk_index');
            $table->foreign(['curriculum_version_id', 'version_author_user_id'], 'curriculum_version_events_version_fk')
                ->references(['id', 'author_user_id'])->on('curriculum_versions')->restrictOnDelete();
            $table->index(['curriculum_version_id', 'occurred_at', 'id'], 'curriculum_version_events_timeline_index');
        });

        DB::statement("alter table `curriculum_version_events` add constraint `curriculum_version_events_event_check` check (`event` in ('created', 'submitted', 'changes_requested', 'published', 'superseded', 'discarded'))");
        DB::statement("alter table `curriculum_version_events` add constraint `curriculum_version_events_four_eyes_check` check (`event` not in ('changes_requested', 'published') or `actor_user_id` <> `version_author_user_id`)");
        DB::statement("alter table `curriculum_version_events` add constraint `curriculum_version_events_message_check` check ((`message` is null or char_length(`message`) > 0) and (`event` <> 'changes_requested' or `message` is not null) and (`event` <> 'discarded' or `actor_user_id` = `version_author_user_id` or `message` is not null))");
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_version_events');
    }
};
