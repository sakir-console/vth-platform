<?php

namespace App\Modules\Learning\Models;

use App\Modules\Content\Enums\Variant;
use App\Modules\Learning\Enums\RunClosedReason;
use App\Modules\Learning\Enums\RunKind;
use App\Modules\Learning\Enums\RunMode;
use App\Modules\Learning\Enums\RunOutcome;
use App\Modules\Learning\Enums\RunStatus;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One pass of a student through a lesson, a next-day refresher or a
 * foundation probe (L3), pinned to its content version at start (D-159).
 * Dates (started_on, ended_on) are Asia/Dhaka dates kept as Y-m-d strings.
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
 * @property string $content_id
 * @property string $content_anchor
 * @property string $content_version_id
 * @property RunKind $kind
 * @property RunMode $mode
 * @property string|null $focus_learning_concept_id
 * @property string|null $learning_remediation_id
 * @property string|null $focus_misconception_id (Phase 5: the target of a practice run)
 * @property RunStatus $status
 * @property RunOutcome|null $outcome
 * @property RunClosedReason|null $closed_reason
 * @property Variant|null $current_variant
 * @property int $variants_seen_mask
 * @property int $explain_again_count
 * @property int $round_number
 * @property int $max_rounds
 * @property string $start_key
 * @property string|null $open_target
 * @property string $started_on
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $ended_on
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LearningRun extends Model
{
    use ReadOnlyModel;

    protected $table = 'learning_runs';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'kind' => RunKind::class,
            'mode' => RunMode::class,
            'status' => RunStatus::class,
            'outcome' => RunOutcome::class,
            'closed_reason' => RunClosedReason::class,
            'current_variant' => Variant::class,
            'variants_seen_mask' => 'integer',
            'explain_again_count' => 'integer',
            'round_number' => 'integer',
            'max_rounds' => 'integer',
            'started_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
