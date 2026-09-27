<?php

namespace App\Modules\Curriculum\Models;

use App\Modules\Curriculum\Enums\CurriculumVersionEventType;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An append-only history entry of a curriculum version. Review messages and
 * discard reasons live here, visible to all content staff.
 *
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $version_author_user_id
 * @property CurriculumVersionEventType $event
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string $actor_user_id
 * @property string|null $message
 * @property Carbon $occurred_at
 */
class CurriculumVersionEvent extends Model
{
    use HasUlids;

    public $timestamps = false;

    /** Keeps the microseconds of occurred_at (timestamp(6)), so the history orders by time. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['event' => CurriculumVersionEventType::class, 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
