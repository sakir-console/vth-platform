<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A topic title in one locale (read model).
 *
 * @property string $curriculum_topic_id
 * @property string $locale
 * @property string $title
 */
class CurriculumTopicTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'curriculum_topic_id';

    protected $keyType = 'string';
}
