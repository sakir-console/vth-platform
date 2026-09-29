<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A pair of a match question or an item of an order question (Phase 4,
 * T6). position is the correct order of an order question and the
 * left-hand order of a match question.
 *
 * @property string $id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $lineage_id
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContentCheckItem extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['question_type' => CheckQuestionType::class, 'position' => 'integer'];
    }

    /** @return BelongsTo<ContentCheckQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ContentCheckQuestion::class, 'content_check_question_id');
    }

    /** @return HasMany<ContentCheckItemTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentCheckItemTranslation::class);
    }
}
