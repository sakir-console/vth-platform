<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Academic\Models\Subject;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The per-subject concept registry: identity only. Rows are inserted by the
 * curriculum document save and are never updated or deleted.
 *
 * @property string $id
 * @property string $subject_id
 * @property string $key
 * @property string $created_by_user_id
 */
class LearningConcept extends Model
{
    use HasUlids;

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
