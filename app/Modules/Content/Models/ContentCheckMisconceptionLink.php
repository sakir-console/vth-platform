<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A wrong answer of a check question linked to a misconception (Phase 5,
 * T10, D-202): a wrong option or word tile of a choice or blank question,
 * or an expected wrong number of a number question. Rows of a content
 * version: draft rows are rewritten by the document save, published rows
 * are immutable.
 *
 * @property string $id
 * @property string $content_version_id
 * @property string $curriculum_version_id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string|null $content_check_option_id
 * @property bool|null $option_correct
 * @property int|null $number_value
 * @property string $learning_misconception_id
 * @property Carbon $created_at
 */
class ContentCheckMisconceptionLink extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'question_type' => CheckQuestionType::class,
            'option_correct' => 'boolean',
            'number_value' => 'integer',
        ];
    }

    /** @return BelongsTo<ContentCheckQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ContentCheckQuestion::class, 'content_check_question_id');
    }

    /** @return BelongsTo<ContentCheckOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(ContentCheckOption::class, 'content_check_option_id');
    }
}
