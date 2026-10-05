<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Models\Concerns\ReadModel;
use Illuminate\Database\Eloquent\Model;

/**
 * The reviewed texts of a catalogued misconception in one locale (Phase 5,
 * C3, read model): `title` and `teacher_tip` for staff and teachers,
 * `learner_title` and `guardian_tip` for children and guardians (D-228).
 *
 * @property string $curriculum_version_misconception_id
 * @property string $locale
 * @property string|null $title
 * @property string|null $learner_title
 * @property string|null $teacher_tip
 * @property string|null $guardian_tip
 */
class CurriculumMisconceptionTranslation extends Model
{
    use ReadModel;

    protected $primaryKey = 'curriculum_version_misconception_id';

    protected $keyType = 'string';
}
