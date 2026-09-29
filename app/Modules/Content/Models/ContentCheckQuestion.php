<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\CheckQuestionType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A check question of a content version (Phase 4, T1). Draft rows are
 * rewritten by the document save; published rows are immutable.
 *
 * @property string $id
 * @property string $content_version_id
 * @property string $lineage_id
 * @property int $position
 * @property CheckQuestionType $type
 * @property int|null $number_answer
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContentCheckQuestion extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['type' => CheckQuestionType::class, 'position' => 'integer', 'number_answer' => 'integer'];
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class);
    }

    /** @return HasMany<ContentCheckQuestionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentCheckQuestionTranslation::class);
    }

    /** @return HasOne<ContentCheckQuestionConcept, $this> */
    public function concept(): HasOne
    {
        return $this->hasOne(ContentCheckQuestionConcept::class);
    }

    /** @return HasMany<ContentCheckOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ContentCheckOption::class)->orderBy('position');
    }

    /** @return HasMany<ContentCheckItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ContentCheckItem::class)->orderBy('position');
    }
}
