<?php

namespace App\Modules\Institute\Models;

use App\Modules\Institute\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Metadata of a private application document. storage_path is internal and
 * never returned by the API.
 *
 * @property string $id
 * @property string $application_id
 * @property string $uploaded_by_user_id
 * @property DocumentStatus $status
 * @property string $disk
 * @property string $storage_path
 * @property string $original_name
 * @property string $extension
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string $scan_status
 * @property Carbon|null $submitted_at
 * @property Carbon|null $removed_at
 * @property string|null $removed_by_user_id
 * @property Carbon $created_at
 */
class InstituteApplicationDocument extends Model
{
    use HasUlids;

    protected $hidden = ['disk', 'storage_path'];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'size_bytes' => 'integer',
            'submitted_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InstituteApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(InstituteApplication::class, 'application_id');
    }
}
