<?php

namespace App\Modules\Curriculum\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A textbook exercise of a topic: a page number and a normalised label.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $curriculum_topic_id
 * @property string $lineage_id
 * @property int $page_number
 * @property string $label
 * @property int $position
 */
class CurriculumExercise extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['page_number' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<CurriculumTopic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(CurriculumTopic::class, 'curriculum_topic_id');
    }
}
