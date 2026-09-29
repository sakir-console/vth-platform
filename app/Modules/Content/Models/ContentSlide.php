<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\SlideType;
use App\Modules\Content\Enums\Variant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A pre-made slide of one explanation variant of a content version
 * (Phase 4, T8). Draft rows are rewritten by the save; published rows are
 * immutable.
 *
 * @property string $id
 * @property string $content_version_id
 * @property string $lineage_id
 * @property Variant $variant
 * @property int $position
 * @property SlideType $type
 * @property int|null $hold_seconds
 * @property bool $loop_animation
 * @property string|null $still_frame
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ContentSlide extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'variant' => Variant::class,
            'type' => SlideType::class,
            'position' => 'integer',
            'hold_seconds' => 'integer',
            'loop_animation' => 'boolean',
        ];
    }

    /** @return BelongsTo<ContentVersion, $this> */
    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class);
    }

    /** @return HasMany<ContentSlideTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentSlideTranslation::class);
    }
}
