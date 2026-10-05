<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only final answer to one item of an in-app attempt (Phase 5,
 * A4, D-208), a learner row: an option, a whole number or item positions,
 * and its correctness, which is never sent to the child (D-227).
 *
 * @property string $id
 * @property string $assessment_attempt_id
 * @property string $assessment_id
 * @property string $student_user_id
 * @property string $assessment_item_id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string|null $option_id
 * @property int|null $number_value
 * @property string|null $arrangement
 * @property bool $is_correct
 * @property string $request_key
 * @property CarbonImmutable $answered_on
 * @property CarbonImmutable $occurred_at
 */
class AssessmentAnswer extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'assessment_answers';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'question_type' => CheckQuestionType::class,
            'number_value' => 'integer',
            'is_correct' => 'boolean',
            'answered_on' => 'immutable_date',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
