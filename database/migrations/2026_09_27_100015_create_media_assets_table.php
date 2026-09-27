<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 (T15): the shared private image and audio library. Files live on
 * the content_media disk at {kind}/{id}, re-encoded by the server (WebP
 * images, frame-only MP3 audio). (id, kind) is the parent key that lets a
 * block slot accept only the right kind. There is no removal lifecycle in
 * Phase 3; abandoned reservations are cleaned hourly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 8);
            $table->string('status', 16);
            $table->string('disk', 32);
            $table->string('storage_path', 120)->collation('utf8mb4_bin');
            $table->string('mime_type', 32);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->char('source_sha256', 64);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('label', 120);
            $table->string('scan_status', 16)->default('not_scanned');
            $table->foreignUlid('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique('storage_path', 'media_assets_path_unique');
            $table->unique(['id', 'kind'], 'media_assets_kind_scope_unique');
            $table->index(['kind', 'status', 'created_at'], 'media_assets_library_index');
            $table->index(['status', 'created_at'], 'media_assets_status_index');
        });

        $checks = [
            'kind' => "`kind` in ('image', 'audio')",
            'status' => "`status` in ('uploading', 'stored')",
            'type' => "(`kind` = 'image' and `mime_type` = 'image/webp') or (`kind` = 'audio' and `mime_type` = 'audio/mpeg')",
            'dimensions' => "(`kind` = 'image') = (`width` is not null and `height` is not null)",
            'size' => '`size_bytes` > 0',
            'scan' => "`scan_status` in ('not_scanned')",
            'label' => 'char_length(`label`) between 1 and 120',
        ];

        foreach ($checks as $name => $expression) {
            DB::statement("alter table `media_assets` add constraint `media_assets_{$name}_check` check ({$expression})");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
