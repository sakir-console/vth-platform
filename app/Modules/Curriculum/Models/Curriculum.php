<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Academic\Models\Subject;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One curriculum per catalog offering (level × subject). Platform data,
 * written only by content staff.
 *
 * @property string $id
 * @property string $academic_level_id
 * @property string $subject_id
 * @property string $created_by_user_id
 */
class Curriculum extends Model
{
    use HasUlids;

    protected $table = 'curricula';

    /** @return BelongsTo<AcademicLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return HasMany<CurriculumVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CurriculumVersion::class);
    }

    /** @return HasOne<CurriculumVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(CurriculumVersion::class)->where('status', CurriculumVersionStatus::Published->value);
    }

    /** @return HasOne<CurriculumVersion, $this> */
    public function openVersion(): HasOne
    {
        return $this->hasOne(CurriculumVersion::class)->whereIn('status', [CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value]);
    }
}
