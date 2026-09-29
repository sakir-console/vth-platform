<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\RemediationStepOutcome;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only step of a foundation walk (L9). The walk's pointer is a
 * pure replay of its steps.
 *
 * @property string $id
 * @property string $learning_remediation_id
 * @property string $student_user_id
 * @property string $subject_id
 * @property string $curriculum_version_id
 * @property int $seq
 * @property string $learning_concept_id
 * @property int $depth
 * @property RemediationStepOutcome $outcome
 * @property string|null $learning_run_id
 * @property CarbonImmutable $occurred_at
 */
class LearningRemediationStep extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_remediation_steps';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'depth' => 'integer',
            'outcome' => RemediationStepOutcome::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
