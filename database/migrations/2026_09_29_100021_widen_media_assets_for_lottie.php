<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4 (M21, D-188): the private media library gains the kind `lottie`
 * (application/json animations stored at lottie/{id}) and the nullable
 * duration_ms, required exactly for Lottie media. One ALTER statement adds
 * the column and the wider CHECKs and drops the Phase 3 ones (D-115), so
 * the table is never unconstrained; the new CHECKs are validated against
 * every existing image and audio row. No column used by a foreign key
 * changes (`lottie` fits kind varchar(8)). Takes a metadata lock: run it
 * while the application is quiet.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'alter table `media_assets` '
            .'add column `duration_ms` int unsigned null after `height`, '
            ."add constraint `media_assets_kind_v2_check` check (`kind` in ('image', 'audio', 'lottie')), "
            ."add constraint `media_assets_type_v2_check` check ((`kind` = 'image' and `mime_type` = 'image/webp') or (`kind` = 'audio' and `mime_type` = 'audio/mpeg') or (`kind` = 'lottie' and `mime_type` = 'application/json')), "
            ."add constraint `media_assets_dimensions_v2_check` check ((`kind` in ('image', 'lottie')) = (`width` is not null and `height` is not null)), "
            ."add constraint `media_assets_duration_check` check (((`kind` = 'lottie') = (`duration_ms` is not null)) and (`duration_ms` is null or `duration_ms` between 1 and 600000)), "
            .'drop check `media_assets_kind_check`, '
            .'drop check `media_assets_type_check`, '
            .'drop check `media_assets_dimensions_check`',
        );
    }

    /**
     * Restores the Phase 3 CHECKs and drops the column. Fails while a
     * `lottie` row exists. Never run against vth_platform (fix-forward only).
     */
    public function down(): void
    {
        DB::statement(
            'alter table `media_assets` '
            ."add constraint `media_assets_kind_check` check (`kind` in ('image', 'audio')), "
            ."add constraint `media_assets_type_check` check ((`kind` = 'image' and `mime_type` = 'image/webp') or (`kind` = 'audio' and `mime_type` = 'audio/mpeg')), "
            ."add constraint `media_assets_dimensions_check` check ((`kind` = 'image') = (`width` is not null and `height` is not null)), "
            .'drop check `media_assets_kind_v2_check`, '
            .'drop check `media_assets_type_v2_check`, '
            .'drop check `media_assets_dimensions_v2_check`, '
            .'drop check `media_assets_duration_check`, '
            .'drop column `duration_ms`',
        );
    }
};
