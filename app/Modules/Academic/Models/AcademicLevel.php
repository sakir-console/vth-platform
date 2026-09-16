<?php

namespace App\Modules\Academic\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A global academic level (NCTB class), read-only for institutes.
 *
 * @property string $id
 * @property string $key
 * @property string $board
 * @property int $level_number
 * @property string $name
 * @property string $name_en
 * @property int $sort_order
 * @property string $status
 */
class AcademicLevel extends Model
{
    use HasUlids;

    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'academic_level_subjects')
            ->withPivot(['is_compulsory', 'sort_order'])
            ->orderByPivot('sort_order');
    }
}
