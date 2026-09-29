<?php

namespace App\Modules\Learning\Models;

use App\Modules\Content\Enums\Variant;
use App\Modules\Learning\Enums\ConfusionTrigger;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only "I didn't understand" tap or automatic re-explanation
 * (L6). Confusions never change mastery.
 *
 * @property string $id
 * @property string $learning_run_id
 * @property string $student_user_id
 * @property string $content_version_id
 * @property ConfusionTrigger $trigger_kind
 * @property Variant $from_variant
 * @property Variant $to_variant
 * @property string|null $block_lineage_id
 * @property string|null $request_key
 * @property CarbonImmutable $occurred_at
 */
class LearningConfusion extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_confusions';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'trigger_kind' => ConfusionTrigger::class,
            'from_variant' => Variant::class,
            'to_variant' => Variant::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
