<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An image, audio or Lottie file of the shared private media library,
 * re-encoded or normalised by the server and stored at {kind}/{id} on the
 * content_media disk. Never served by a public URL. duration_ms is set
 * exactly for Lottie animations.
 *
 * @property string $id
 * @property MediaKind $kind
 * @property MediaStatus $status
 * @property string $disk
 * @property string $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string $source_sha256
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_ms
 * @property string $label
 * @property string $scan_status
 * @property string $uploaded_by_user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MediaAsset extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'status' => MediaStatus::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
