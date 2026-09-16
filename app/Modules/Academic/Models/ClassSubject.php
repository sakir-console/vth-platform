<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property string $academic_session_id
 * @property string $session_class_id
 * @property string $academic_level_id
 * @property string $subject_id
 * @property AcademicRecordStatus $status
 * @property Carbon|null $archived_at
 * @property string|null $archived_by_user_id
 * @property string $created_by_user_id
 * @property int $version
 */
class ClassSubject extends Model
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

    /** @return BelongsTo<SessionClass, $this> */
    public function sessionClass(): BelongsTo
    {
        return $this->belongsTo(SessionClass::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
