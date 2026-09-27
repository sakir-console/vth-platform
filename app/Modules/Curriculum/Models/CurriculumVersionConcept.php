<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Enums\ConceptRole;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A registry concept as one curriculum version uses it: its role, level and
 * position, with version-scoped names.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $subject_id
 * @property string $learning_concept_id
 * @property ConceptRole $role
 * @property int|null $level_number
 * @property int $position
 */
class CurriculumVersionConcept extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['role' => ConceptRole::class, 'level_number' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<LearningConcept, $this> */
    public function concept(): BelongsTo
    {
        return $this->belongsTo(LearningConcept::class, 'learning_concept_id');
    }

    /** @return HasMany<CurriculumVersionConceptTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CurriculumVersionConceptTranslation::class);
    }
}
