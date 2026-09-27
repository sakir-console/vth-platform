<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The body of a block in one locale (read model). An audio body is stored as
 * {transcript} only; the audio id lives in its column alone.
 *
 * @property string $content_block_id
 * @property string $block_type
 * @property string $locale
 * @property string $body
 * @property string|null $audio_media_id
 * @property string|null $audio_media_kind
 */
class ContentBlockTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'content_block_id';

    protected $keyType = 'string';

    /**
     * The stored body map.
     *
     * @return array<string, mixed>
     */
    public function bodyMap(): array
    {
        $decoded = json_decode((string) ($this->getAttributes()['body'] ?? '{}'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function audio(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'audio_media_id');
    }
}
