<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\BadgeKey;
use App\Modules\Learning\Models\Concerns\ReadOnlyModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An append-only badge (L11, D-194): each key once, a topic badge once per
 * topic lineage.
 *
 * @property string $id
 * @property string $student_user_id
 * @property string $learning_run_id
 * @property string $subject_id
 * @property BadgeKey $badge_key
 * @property string|null $instance_key
 * @property string $instance_scope
 * @property string|null $curriculum_version_id
 * @property string $local_date
 * @property CarbonImmutable $occurred_at
 */
class LearningBadgeAward extends Model
{
    use ReadOnlyModel;

    public $timestamps = false;

    protected $table = 'learning_badge_awards';

    protected $primaryKey = 'id';

    protected function casts(): array
    {
        return [
            'badge_key' => BadgeKey::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
