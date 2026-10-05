<?php

namespace App\Modules\Assessment\Models;

use App\Modules\Assessment\Enums\AssessmentDelivery;
use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A bank question of an assessment (Phase 5, A2), pinned to an exact
 * question row of a question-set version. Draft items are replaced by the
 * draft save under the assessment lock; published items are never touched.
 *
 * @property string $id
 * @property string $assessment_id
 * @property AssessmentDelivery $delivery
 * @property string $curriculum_id
 * @property int $position
 * @property string $content_id
 * @property ContentAnchor $content_anchor
 * @property ContentKind $content_kind
 * @property string $content_version_id
 * @property string $content_check_question_id
 * @property CheckQuestionType $question_type
 * @property string $question_lineage_id
 * @property string $learning_concept_id
 * @property Carbon $created_at
 */
class AssessmentItem extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'delivery' => AssessmentDelivery::class,
            'position' => 'integer',
            'content_anchor' => ContentAnchor::class,
            'content_kind' => ContentKind::class,
            'question_type' => CheckQuestionType::class,
        ];
    }

    /** @return BelongsTo<Assessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }
}
