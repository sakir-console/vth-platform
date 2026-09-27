<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Enums\TopicConceptRelation;
use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A topic introducing or practising a concept of its version (read model).
 *
 * @property string $curriculum_version_id
 * @property string $curriculum_topic_id
 * @property string $learning_concept_id
 * @property TopicConceptRelation $relation
 */
class CurriculumTopicConcept extends Model
{
    use ReadModel;

    public const UPDATED_AT = null;

    protected $primaryKey = 'curriculum_topic_id';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['relation' => TopicConceptRelation::class];
    }
}
