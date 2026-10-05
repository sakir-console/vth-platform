<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentKind;
use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The one target misconception of a practice version (Phase 5, T11, read
 * model keyed by the content version): declared in the version's pinned
 * curriculum version under a concept the practice version declares. Every
 * version of one content keeps the same target.
 *
 * @property string $content_version_id
 * @property string $content_id
 * @property ContentKind $content_kind
 * @property string $curriculum_version_id
 * @property string $learning_misconception_id
 * @property string $learning_concept_id
 */
class ContentPracticeTarget extends Model
{
    use ReadModel;

    public const UPDATED_AT = null;

    protected $primaryKey = 'content_version_id';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['content_kind' => ContentKind::class];
    }
}
