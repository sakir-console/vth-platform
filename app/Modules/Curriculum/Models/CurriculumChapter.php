<?php

namespace App\Modules\Curriculum\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chapter of a curriculum version, with a lineage that survives into
 * later versions.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $lineage_id
 * @property int $number
 * @property int|null $page_start
 * @property int|null $page_end
 */
class CurriculumChapter extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['number' => 'integer', 'page_start' => 'integer', 'page_end' => 'integer'];
    }

    /** @return BelongsTo<CurriculumVersion, $this> */
    public function curriculumVersion(): BelongsTo
    {
        return $this->belongsTo(CurriculumVersion::class);
    }

    /** @return HasMany<CurriculumChapterTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CurriculumChapterTranslation::class);
    }

    /** @return HasMany<CurriculumTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(CurriculumTopic::class)->orderBy('position')->orderBy('id');
    }
}
