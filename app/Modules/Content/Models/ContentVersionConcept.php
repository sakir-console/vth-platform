<?php

namespace App\Modules\Content\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A concept a lesson version teaches, inside its pinned curriculum version
 * (read model).
 *
 * @property string $content_version_id
 * @property string $curriculum_version_id
 * @property string $learning_concept_id
 */
class ContentVersionConcept extends Model
{
    use ReadModel;

    public const UPDATED_AT = null;

    protected $primaryKey = 'content_version_id';

    protected $keyType = 'string';
}
