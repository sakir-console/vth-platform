<?php

namespace App\Modules\Learning\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only answer to a drawn question (L5): an option, a whole number
 * or item positions, its correctness and whether it counts as mastery
 * evidence (D-155). answered_on is an Asia/Dhaka date string.
 *
 * @property string $id
 * @property string $learning_run_question_id
 * @property string $learning_run_id
 * @property string $student_user_id
 * @property int $round_number
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string $learning_concept_id
 * @property string|null $option_id
 * @property int|null $number_value
 * @property string|null $arrangement
 * @property bool $is_correct
 * @property bool $is_evidence
 * @property string $request_key
 * @property string $answered_on
 * @property CarbonImmutable $occurred_at
 */
class LearningResponse extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_responses';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'question_type' => CheckQuestionType::class,
            'number_value' => 'integer',
            'is_correct' => 'boolean',
            'is_evidence' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
