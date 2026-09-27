<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The name and description of a version concept in one locale (read model).
 *
 * @property string $curriculum_version_concept_id
 * @property string $locale
 * @property string $name
 * @property string|null $description
 */
class CurriculumVersionConceptTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'curriculum_version_concept_id';

    protected $keyType = 'string';
}
