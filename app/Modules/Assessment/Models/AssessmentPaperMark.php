<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What one child wrote for one item of a paper assessment (Phase 5, A6):
 * a letter (the option), a whole number, or nothing (`no_answer`). Replaced
 * whole by each sheet save.
 *
 * @property string $id
 * @property string $assessment_paper_sheet_id
 * @property string $sheet_status
 * @property string $assessment_id
 * @property string $assessment_item_id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string|null $option_id
 * @property int|null $number_value
 * @property bool $no_answer
 * @property bool $is_correct
 * @property Carbon $created_at
 */
class AssessmentPaperMark extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'question_type' => CheckQuestionType::class,
            'number_value' => 'integer',
            'no_answer' => 'boolean',
            'is_correct' => 'boolean',
        ];
    }
}
