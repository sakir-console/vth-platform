<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Enums\PaperSheetStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One child's paper sheet of a paper assessment (Phase 5, A5, D-209),
 * entered by a teacher: `entered` with one mark per item, or `absent`.
 * Staff-entered data, never a learner row (D-210); saved whole with a
 * pinned version.
 *
 * @property string $id
 * @property string $assessment_id
 * @property AssessmentDelivery $delivery
 * @property string $institute_id
 * @property string $class_section_id
 * @property string $class_subject_id
 * @property string $subject_id
 * @property string $student_enrollment_id
 * @property string $student_user_id
 * @property PaperSheetStatus $status
 * @property string $entered_by_membership_id
 * @property string $entered_by_user_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class AssessmentPaperSheet extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'delivery' => AssessmentDelivery::class,
            'status' => PaperSheetStatus::class,
            'version' => 'integer',
        ];
    }

    /** @return HasMany<AssessmentPaperMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(AssessmentPaperMark::class);
    }
}
