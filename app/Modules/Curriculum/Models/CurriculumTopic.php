<?php

namespace App\Modules\Curriculum\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A topic of a chapter. Lessons anchor to a topic and follow its lineage
 * into later curriculum versions.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $curriculum_chapter_id
 * @property string $lineage_id
 * @property int $position
 * @property int|null $page_start
 * @property int|null $page_end
 */
class CurriculumTopic extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['position' => 'integer', 'page_start' => 'integer', 'page_end' => 'integer'];
    }

    /** @return BelongsTo<CurriculumChapter, $this> */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(CurriculumChapter::class, 'curriculum_chapter_id');
    }

    /** @return BelongsTo<CurriculumVersion, $this> */
    public function curriculumVersion(): BelongsTo
    {
        return $this->belongsTo(CurriculumVersion::class);
    }

    /** @return HasMany<CurriculumTopicTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CurriculumTopicTranslation::class);
    }

    /** @return HasMany<CurriculumExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(CurriculumExercise::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<CurriculumTopicConcept, $this> */
    public function conceptLinks(): HasMany
    {
        return $this->hasMany(CurriculumTopicConcept::class);
    }
}
