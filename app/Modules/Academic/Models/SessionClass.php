<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property string $academic_session_id
 * @property string $academic_level_id
 * @property AcademicRecordStatus $status
 * @property Carbon|null $archived_at
 * @property string|null $archived_by_user_id
 * @property string $created_by_user_id
 * @property int $version
 */
class SessionClass extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => AcademicRecordStatus::class,
            'archived_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /** @return BelongsTo<AcademicLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    /** @return HasMany<ClassSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class);
    }

    /** @return HasMany<ClassSubject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class);
    }
}
