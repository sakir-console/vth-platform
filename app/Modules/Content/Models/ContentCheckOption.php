<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An option of a choice question or a word tile of a blank question
 * (Phase 4, T4). At most one option per question is correct.
 *
 * @property string $id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $lineage_id
 * @property int $position
 * @property bool $is_correct
 * @property string|null $correct_question_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContentCheckOption extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['question_type' => CheckQuestionType::class, 'position' => 'integer', 'is_correct' => 'boolean'];
    }

    /** @return BelongsTo<ContentCheckQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ContentCheckQuestion::class, 'content_check_question_id');
    }

    /** @return HasMany<ContentCheckOptionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentCheckOptionTranslation::class);
    }
}
