<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A slide in one language (read model): its visual, alt text, caption and
 * optional narration with its transcript.
 *
 * @property string $content_slide_id
 * @property string $slide_type
 * @property string $locale
 * @property string $visual_media_id
 * @property string $visual_media_kind
 * @property string|null $alt
 * @property string|null $caption
 * @property string|null $transcript
 * @property string|null $audio_media_id
 * @property string|null $audio_media_kind
 */
class ContentSlideTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_slide_id';

    protected $keyType = 'string';

    /** @return BelongsTo<MediaAsset, $this> */
    public function visual(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'visual_media_id');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function audio(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'audio_media_id');
    }
}
