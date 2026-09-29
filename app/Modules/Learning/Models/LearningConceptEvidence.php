<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\EvidenceSource;
use App\Modules\Learning\Enums\MasteryState;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only mastery evidence row (L7): one application per run, round
 * and concept, with the state before and after. The only input of
 * mastery. local_date is an Asia/Dhaka date string.
 *
 * @property string $id
 * @property string $student_user_id
 * @property string $learning_concept_id
 * @property string $subject_id
 * @property EvidenceSource $source
 * @property string|null $learning_run_id
 * @property int|null $round_number
 * @property int $answered_count
 * @property int $correct_count
 * @property bool $passed
 * @property string $local_date
 * @property MasteryState|null $from_state
 * @property MasteryState $to_state
 * @property CarbonImmutable $occurred_at
 */
class LearningConceptEvidence extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_concept_evidence';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'source' => EvidenceSource::class,
            'round_number' => 'integer',
            'answered_count' => 'integer',
            'correct_count' => 'integer',
            'passed' => 'boolean',
            'from_state' => MasteryState::class,
            'to_state' => MasteryState::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
