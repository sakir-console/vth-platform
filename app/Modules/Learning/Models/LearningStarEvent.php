<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\StarReason;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only star award (L10, D-193): one per student, reason and
 * reference, ever. The total is a sum, never stored.
 *
 * @property string $id
 * @property string $student_user_id
 * @property string $learning_run_id
 * @property string $subject_id
 * @property StarReason $reason
 * @property string $award_ref
 * @property int $amount
 * @property string|null $learning_response_id
 * @property bool|null $response_correct
 * @property bool|null $response_evidence
 * @property string|null $response_lineage_id
 * @property string|null $learning_concept_evidence_id
 * @property string|null $learning_concept_id
 * @property bool|null $evidence_passed
 * @property string|null $learning_remediation_id
 * @property string $local_date
 * @property CarbonImmutable $occurred_at
 */
class LearningStarEvent extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_star_events';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'reason' => StarReason::class,
            'amount' => 'integer',
            'response_correct' => 'boolean',
            'response_evidence' => 'boolean',
            'evidence_passed' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
