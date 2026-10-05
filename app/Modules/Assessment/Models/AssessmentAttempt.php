<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Assessment\Enums\AttemptStatus;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One child's in-app attempt at an assessment (Phase 5, A3, D-208), a
 * learner row: written with the query builder under the profile lock from
 * the transaction's single instant (D-170). Only status, last_activity_at,
 * submitted_at and updated_at ever change.
 *
 * @property string $id
 * @property string $assessment_id
 * @property AssessmentDelivery $delivery
 * @property string $institute_id
 * @property string $class_section_id
 * @property string $class_subject_id
 * @property string $subject_id
 * @property string $student_user_id
 * @property string $student_enrollment_id
 * @property AttemptStatus $status
 * @property string $start_key
 * @property CarbonImmutable $started_on
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AssessmentAttempt extends Model
{
    use ReadOnlyModel;

    protected $table = 'assessment_attempts';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'delivery' => AssessmentDelivery::class,
            'status' => AttemptStatus::class,
            'started_on' => 'immutable_date',
            'started_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
