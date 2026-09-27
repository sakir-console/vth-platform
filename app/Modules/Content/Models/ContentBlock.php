<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\Variant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A structured block of a lesson version in one variant. Settings are shared
 * across locales and stored as a JSON object.
 *
 * @property string $id
 * @property string $content_version_id
 * @property string $lineage_id
 * @property Variant $variant
 * @property int $position
 * @property BlockType $type
 * @property string $settings
 * @property string|null $image_media_id
 * @property string|null $image_media_kind
 */
class ContentBlock extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['variant' => Variant::class, 'type' => BlockType::class, 'position' => 'integer'];
    }

    /**
     * The settings map ({} when empty).
     *
     * @return array<string, mixed>
     */
    public function settingsMap(): array
    {
        $decoded = json_decode((string) ($this->getAttributes()['settings'] ?? '{}'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'image_media_id');
    }

    /** @return HasMany<ContentBlockTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentBlockTranslation::class);
    }
}
