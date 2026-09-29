<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\MasteryState;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The mastery projection of one student and concept (L8), a pure fold of
 * the evidence rows. Global to the child; never read by staff or guardian
 * views (D-165). Its dates are Asia/Dhaka date strings.
 *
 * @property string $student_user_id
 * @property string $learning_concept_id
 * @property string $subject_id
 * @property MasteryState $state
 * @property int $consecutive_failed
 * @property int $rounds_passed
 * @property int $rounds_failed
 * @property string|null $provisional_on
 * @property string|null $mastered_on
 * @property string|null $review_due_on
 * @property string $last_evidence_id
 * @property CarbonImmutable $last_evidence_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class LearningConceptMastery extends Model
{
    use ReadOnlyModel;

    protected $table = 'learning_concept_mastery';

    protected $primaryKey = 'student_user_id';

    protected function casts(): array
    {
        return [
            'state' => MasteryState::class,
            'consecutive_failed' => 'integer',
            'rounds_passed' => 'integer',
            'rounds_failed' => 'integer',
            'last_evidence_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
