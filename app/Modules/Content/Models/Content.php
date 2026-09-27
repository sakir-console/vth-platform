<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Curriculum\Models\Curriculum;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lesson or refresher of a curriculum, anchored to a topic or to concepts.
 * Its versions carry the text, blocks and pin.
 *
 * @property string $id
 * @property string $curriculum_id
 * @property ContentKind $kind
 * @property ContentAnchor $anchor
 * @property string $created_by_user_id
 */
class Content extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['kind' => ContentKind::class, 'anchor' => ContentAnchor::class];
    }

    /** @return BelongsTo<Curriculum, $this> */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    /** @return HasMany<ContentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ContentVersion::class);
    }
}
