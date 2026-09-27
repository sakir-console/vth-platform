<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The textbook title of a curriculum version in one locale (read model).
 *
 * @property string $curriculum_version_id
 * @property string $locale
 * @property string $textbook_title
 */
class CurriculumVersionTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'curriculum_version_id';

    protected $keyType = 'string';
}
