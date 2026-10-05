<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Enums\AssessmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A class check of one section and class subject (Phase 5, A1, D-207),
 * built by an assigned instructor from the question bank and written only
 * by the Assessment Actions. Its phase (upcoming, open, ended) is computed
 * on read from the status, the window and today (D-225).
 *
 * @property string $id
 * @property string $institute_id
 * @property string $academic_session_id
 * @property string $session_class_id
 * @property string $class_section_id
 * @property string $class_subject_id
 * @property string $academic_level_id
 * @property string $subject_id
 * @property string $instructor_assignment_id
 * @property string $created_by_membership_id
 * @property string $created_by_user_id
 * @property string $curriculum_id
 * @property string $curriculum_version_id
 * @property string $create_key
 * @property string $title
 * @property AssessmentDelivery $delivery
 * @property AssessmentStatus $status
 * @property CarbonImmutable|null $opens_on
 * @property CarbonImmutable|null $closes_on
 * @property int $item_count
 * @property Carbon|null $published_at
 * @property string|null $published_by_user_id
 * @property Carbon|null $closed_at
 * @property string|null $closed_by_user_id
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_user_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Assessment extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'delivery' => AssessmentDelivery::class,
            'status' => AssessmentStatus::class,
            'opens_on' => 'immutable_date',
            'closes_on' => 'immutable_date',
            'item_count' => 'integer',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<AssessmentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(AssessmentItem::class)->orderBy('position');
    }
}
