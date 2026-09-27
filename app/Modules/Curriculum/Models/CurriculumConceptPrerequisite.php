<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A prerequisite edge of a version: the concept requires the prerequisite
 * concept (read model).
 *
 * @property string $curriculum_version_id
 * @property string $learning_concept_id
 * @property string $prerequisite_concept_id
 */
class CurriculumConceptPrerequisite extends Model
{
    use ReadModel;

    public const UPDATED_AT = null;

    protected $primaryKey = 'curriculum_version_id';

    protected $keyType = 'string';
}
