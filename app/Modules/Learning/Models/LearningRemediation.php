<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\RemediationAction;
use App\Modules\Learning\Enums\RemediationResolution;
use App\Modules\Learning\Enums\RemediationStatus;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A foundation walk of one student (L2), pinned to a curriculum version.
 * The current row is mutable; its history is LearningRemediationStep.
 *
 * @property string $id
 * @property string $student_user_id
 * @property string $institute_id
 * @property string $academic_session_id
 * @property string $session_class_id
 * @property string $student_enrollment_id
 * @property string $class_subject_id
 * @property string $academic_level_id
 * @property string $subject_id
 * @property string $curriculum_id
 * @property string $curriculum_version_id
 * @property string $root_learning_concept_id
 * @property string|null $origin_content_id
 * @property string|null $origin_content_anchor
 * @property RemediationStatus $status
 * @property RemediationResolution|null $resolution
 * @property string|null $current_learning_concept_id
 * @property RemediationAction|null $current_action
 * @property int|null $current_depth
 * @property int|null $current_attempt
 * @property int $probes_used
 * @property string $start_key
 * @property string|null $active_subject_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LearningRemediation extends Model
{
    use ReadOnlyModel;

    protected $table = 'learning_remediations';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'status' => RemediationStatus::class,
            'resolution' => RemediationResolution::class,
            'current_action' => RemediationAction::class,
            'current_depth' => 'integer',
            'current_attempt' => 'integer',
            'probes_used' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
