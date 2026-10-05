<?php

namespace App\Modules\Curriculum\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A registry misconception as one curriculum version declares it (Phase 5,
 * C2, D-201): under one of the version's own concepts, at a position, with
 * version-scoped reviewed texts. Draft rows are rewritten by the outline
 * save; published rows are immutable.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $subject_id
 * @property string $learning_misconception_id
 * @property string $learning_concept_id
 * @property int $position
 */
class CurriculumVersionMisconception extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return BelongsTo<LearningMisconception, $this> */
    public function misconception(): BelongsTo
    {
        return $this->belongsTo(LearningMisconception::class, 'learning_misconception_id');
    }

    /** @return BelongsTo<LearningConcept, $this> */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(LearningConcept::class, 'learning_concept_id');
    }

    /** @return HasMany<CurriculumMisconceptionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CurriculumMisconceptionTranslation::class);
    }
}
