<?php

namespace App\Modules\Learning\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A check question drawn into a round of a run (L4). Insert-only.
 *
 * @property string $id
 * @property string $learning_run_id
 * @property string $student_user_id
 * @property string $content_version_id
 * @property int $round_number
 * @property int $position
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string $learning_concept_id
 * @property CarbonImmutable $created_at
 */
class LearningRunQuestion extends Model
{
    use ReadOnlyModel;

    public const UPDATED_AT = null;

    protected $table = 'learning_run_questions';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'position' => 'integer',
            'question_type' => CheckQuestionType::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
