<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A chapter title in one locale (read model).
 *
 * @property string $curriculum_chapter_id
 * @property string $locale
 * @property string $title
 */
class CurriculumChapterTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'curriculum_chapter_id';

    protected $keyType = 'string';
}
